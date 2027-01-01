<?php

namespace Modules\Training;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Rows;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Farmers\Farmer;

/** Everything that changes a lesson, a training day or what a farmer learned. */
class Training
{
    public function __construct(private readonly History $history) {}

    /** @param array<string, mixed> $data */
    public function save(?Lesson $lesson, array $data): Lesson
    {
        $gone = [];
        $lesson = DB::transaction(function () use ($lesson, $data, &$gone): Lesson {
            $new = $lesson === null;
            $before = $lesson?->texts() ?? [];
            $lesson ??= new Lesson;
            $lesson->fill($data)->save();
            $now = $lesson->texts();
            // A recording that says something else than the text on the screen is worse than none.
            foreach ($lesson->files()->where('kind', 'sound')->get() as $file) {
                if (($before[$file->part][$file->language] ?? null) !== ($now[$file->part][$file->language] ?? null)) {
                    $gone[] = $file->path;
                    $file->delete();
                }
            }
            $this->history->record($new ? 'lesson.added' : 'lesson.changed', 'lesson', $lesson->id, $lesson->name());

            return $lesson;
        });
        Storage::delete($gone);
        CountNeeds::dispatch();

        return $lesson->refresh();
    }

    public function open(Lesson $lesson, bool $open, ?string $checkedBy): void
    {
        DB::transaction(function () use ($lesson, $open, $checkedBy): void {
            $lesson->update(['published_at' => $open ? now() : null, 'checked_by' => $open ? $checkedBy : $lesson->checked_by]);
            $this->history->record($open ? 'lesson.opened' : 'lesson.closed', 'lesson', $lesson->id, $lesson->name(), after: $open ? ['checked by' => $checkedBy] : null);
        });
        CountNeeds::dispatch();
    }

    /** @param array{path: string, type: string, size: int}|null $file Null erases */
    public function keepFile(Lesson $lesson, string $kind, string $language, string $part, ?array $file): void
    {
        $old = null;
        DB::transaction(function () use ($lesson, $kind, $language, $part, $file, &$old): void {
            $before = $lesson->files()->where(compact('kind', 'language', 'part'))->first();
            $old = $before?->path;
            // A new file gets a new id, so that a phone never keeps the old one under the same name.
            $before?->delete();
            if ($file !== null) {
                $lesson->files()->create([...compact('kind', 'language', 'part'), ...$file]);
            }
            $lesson->touch();
            $this->history->record($file === null ? 'lesson.file-erased' : 'lesson.file-added', 'lesson', $lesson->id, $lesson->name(), after: compact('kind', 'language', 'part'));
        });
        if ($old !== null) {
            Storage::delete($old);
        }
    }

    /** @param array{id?: string, place: string, on_day: string, at_time?: string|null} $data */
    public function plan(User $by, Lesson $lesson, Area $ward, array $data): TrainingDay
    {
        return DB::transaction(function () use ($by, $lesson, $ward, $data): TrainingDay {
            $day = TrainingDay::create([...$data, 'lesson_id' => $lesson->id, 'area_id' => $ward->id, 'area_path' => $ward->path, 'trainer_id' => $by->id, 'trainer_name' => $by->name]);
            $this->history->record('training.planned', 'training', $day->id, $lesson->name(), after: ['ward' => $ward->name, 'day' => $day->on_day->toDateString()], actor: $by);

            return $day;
        });
    }

    public function finish(User $by, TrainingDay $day, bool $done): void
    {
        if (($day->done_at !== null) === $done) {
            return;
        }
        DB::transaction(function () use ($by, $day, $done): void {
            $day->update(['done_at' => $done ? now() : null]);
            $this->history->record($done ? 'training.done' : 'training.reopened', 'training', $day->id, $day->lesson->name(), after: ['came' => $day->came], actor: $by);
        });
    }

    public function cancel(User $by, TrainingDay $day, string $reason): void
    {
        DB::transaction(function () use ($by, $day, $reason): void {
            $day->update(['cancelled_at' => now()]);
            $this->history->record('training.cancelled', 'training', $day->id, $day->lesson->name(), reason: $reason, actor: $by);
        });
    }

    /** Two people may mark the same list on two phones. For each farmer the newest mark counts. */
    public function came(User $by, TrainingDay $day, Farmer $farmer, bool $came, ?Carbon $at = null): void
    {
        $at ??= now();
        DB::transaction(function () use ($by, $day, $farmer, $came, $at): void {
            $day = TrainingDay::whereKey($day->id)->lockForUpdate()->firstOrFail();
            $row = fn (): Rows => DB::table('training_guests')->where('training_day_id', $day->id)->where('farmer_id', $farmer->id);
            $before = $row()->first();
            if ($before !== null && ($before->came === $came || Carbon::parse($before->marked_at)->gt($at))) {
                return;
            }
            if ($before === null && ! $came) {
                return;
            }
            DB::table('training_guests')->upsert([['training_day_id' => $day->id, 'farmer_id' => $farmer->id, 'came' => $came, 'marked_at' => $at]], ['training_day_id', 'farmer_id'], ['came', 'marked_at']);
            $day->increment('came', $came ? 1 : -1);
            $last = DB::table('training_guests')->join('training_days', 'training_days.id', '=', 'training_guests.training_day_id')
                ->where('farmer_id', $farmer->id)->where('lesson_id', $day->lesson_id)->where('training_guests.came', true)->max('on_day');
            $this->know($farmer, $day->lesson_id, ['came_at' => $last]);
            $this->history->record($came ? 'training.came' : 'training.not-came', 'farmer', $farmer->id, $farmer->number, after: ['lesson' => $day->lesson->name()], actor: $by);
        });
    }

    /**
     * The answers to the picture questions. A pass stays a pass, also when somebody plays the questions again.
     *
     * @param  list<int>  $answers
     * @return array{right: int, of: int, passed: bool, certificate: string|null}
     */
    public function learn(User $by, Farmer $farmer, Lesson $lesson, array $answers, ?Carbon $at = null): array
    {
        $of = count($lesson->questions);
        $right = count(array_filter($lesson->questions, fn (array $one, int $n) => ($answers[$n] ?? null) === $one['right'], ARRAY_FILTER_USE_BOTH));
        $passed = Lesson::enough($right, $of);

        return DB::transaction(function () use ($by, $farmer, $lesson, $at, $right, $of, $passed): array {
            Farmer::whereKey($farmer->id)->lockForUpdate()->first();
            $before = $this->row($farmer->id, $lesson->id)->first();
            if ($before?->passed_at !== null) {
                if ($right > $before->right) {
                    $this->know($farmer, $lesson->id, ['right' => $right, 'of' => $of]);
                }

                return ['right' => $right, 'of' => $of, 'passed' => $passed, 'certificate' => $before->certificate];
            }
            $certificate = $passed ? $this->newNumber() : null;
            $this->know($farmer, $lesson->id, ['right' => $right, 'of' => $of, ...($passed ? ['passed_at' => $at ?? now(), 'certificate' => $certificate] : [])]);
            if ($passed) {
                $this->history->record('farmer.learned', 'farmer', $farmer->id, $farmer->number, after: ['lesson' => $lesson->name()], actor: $by);
            }

            return compact('right', 'of', 'passed', 'certificate');
        });
    }

    /**
     * Farmers here who farm this and never heard the lesson.
     *
     * @param  Builder<Farmer>  $farmers
     * @return Builder<Farmer>
     */
    public function stillNeed(Builder $farmers, Lesson $lesson): Builder
    {
        return $farmers->here()
            ->when($lesson->farms !== [], fn (Builder $query) => $query->whereRaw('jsonb_exists_any(farmers.farms, ?::text[])', ['{'.implode(',', $lesson->farms).'}']))
            ->whereNotExists(fn (Rows $query) => $query->selectRaw('1')->from('farmer_lessons')->whereColumn('farmer_lessons.farmer_id', 'farmers.id')
                ->where('lesson_id', $lesson->id)->whereRaw('(came_at IS NOT NULL OR passed_at IS NOT NULL)'));
    }

    /** What the double learned belongs to the same person. */
    public function move(Farmer $from, Farmer $to): void
    {
        foreach (['training_guests' => 'training_day_id', 'farmer_lessons' => 'lesson_id'] as $table => $other) {
            DB::table($table)->where('farmer_id', $from->id)
                ->whereNotIn($other, DB::table($table)->where('farmer_id', $to->id)->select($other))->update(['farmer_id' => $to->id]);
        }
    }

    /** @param array<string, mixed> $facts */
    private function know(Farmer $farmer, string $lesson, array $facts): void
    {
        DB::table('farmer_lessons')->insertOrIgnore(['farmer_id' => $farmer->id, 'lesson_id' => $lesson, 'created_at' => now()]);
        $this->row($farmer->id, $lesson)->update([...$facts, 'updated_at' => now()]);
        // The other phones of this ward hear about it with the farmer.
        $farmer->touch();
    }

    private function row(string $farmer, string $lesson): Rows
    {
        return DB::table('farmer_lessons')->where('farmer_id', $farmer)->where('lesson_id', $lesson);
    }

    private function newNumber(): string
    {
        $letters = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        do {
            $number = 'C';
            foreach (range(1, 8) as $place) {
                $number .= ($place % 4 === 1 ? '-' : '').$letters[random_int(0, strlen($letters) - 1)];
            }
        } while (DB::table('farmer_lessons')->where('certificate', $number)->exists());

        return $number;
    }
}
