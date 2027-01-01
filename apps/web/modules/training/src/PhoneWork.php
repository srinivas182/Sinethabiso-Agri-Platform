<?php

namespace Modules\Training;

use App\Models\User;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Farmers\Farmer;

/** What the field app sends and gets about training. */
class PhoneWork
{
    public function __construct(private readonly Training $training, private readonly Access $access) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function plan(User $me, array $data, Carbon $at): array
    {
        $check = Validator::make($data, ['id' => 'required|uuid', 'lesson' => 'required|uuid', 'area' => 'required|uuid', 'place' => 'required|string|max:120', 'day' => 'required|date_format:Y-m-d', 'time' => 'nullable|date_format:H:i']);
        if ($check->fails()) {
            return $this->refused($check->errors()->first());
        }
        $ward = Area::find($data['area']);
        $lesson = Lesson::query()->open()->find($data['lesson']);
        if ($ward === null || $ward->level !== 'ward' || ! $this->access->may($me, 'training.write', $ward)) {
            return $this->refused('You do not give training in this ward any more.');
        }
        if ($lesson === null) {
            return $this->refused('This lesson is not used any more.');
        }
        if (TrainingDay::whereKey($data['id'])->exists()) {
            return $this->refused('This training day was sent before.');
        }
        $this->training->plan($me, $lesson, $ward, ['id' => $data['id'], 'place' => $data['place'], 'on_day' => $data['day'], 'at_time' => $data['time'] ?? null]);

        return ['status' => 'done'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function came(User $me, array $data, Carbon $at): array
    {
        $check = Validator::make($data, ['training' => 'required|uuid', 'farmer' => 'required|uuid', 'came' => 'required|boolean']);
        $day = $check->fails() ? null : $this->day($me, $data['training']);
        $farmer = $day === null ? null : $this->farmer($data['farmer'], $day->area_path);
        if ($day === null || $farmer === null) {
            return $this->refused($day === null ? 'This training day is not there any more.' : 'This farmer is not in the ward of this training.');
        }
        $this->training->came($me, $day, $farmer, (bool) $data['came'], $at);

        return ['status' => 'done'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function finish(User $me, array $data, Carbon $at): array
    {
        $day = Validator::make($data, ['training' => 'required|uuid', 'done' => 'required|boolean'])->fails() ? null : $this->day($me, $data['training']);
        if ($day === null) {
            return $this->refused('This training day is not there any more.');
        }
        $this->training->finish($me, $day, (bool) $data['done']);

        return ['status' => 'done'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function learn(User $me, array $data, Carbon $at): array
    {
        $check = Validator::make($data, ['farmer' => 'required|uuid', 'lesson' => 'required|uuid', 'answers' => 'required|array|max:6', 'answers.*' => 'integer|min:0|max:9']);
        $farmer = $check->fails() ? null : $this->farmer($data['farmer']);
        $lesson = $farmer === null ? null : Lesson::find($data['lesson']);
        if ($farmer === null || ! $this->access->may($me, 'training.write', $farmer->area)) {
            return $this->refused('This farmer is not in your ward any more.');
        }
        if ($lesson === null) {
            return $this->refused('This lesson is not used any more.');
        }
        // The phone may hold an older text of the lesson, so the server counts by itself.
        $result = $this->training->learn($me, $farmer, $lesson, array_values(array_map('intval', $data['answers'])), $at);

        return ['status' => 'done', 'certificate' => $result['certificate']];
    }

    /** @return array{string, Closure(): mixed} */
    public function lessons(User $me): array
    {
        $mark = DB::table('lessons')->whereNotNull('published_at')->selectRaw('count(*) AS n, max(updated_at) AS last')->first();

        return [md5($mark->n.$mark->last), fn () => Lesson::query()->open()->with('files')->orderBy('created_at')->limit(200)->get()->map(fn (Lesson $one) => $one->toPage())];
    }

    /** @return array{string, Closure(): mixed} */
    public function advice(User $me): array
    {
        $paths = $this->paths($me);
        $all = Advice::query()->whereNotNull('published_at')->where(function ($query) use ($paths): void {
            $query->whereRaw('false');
            foreach ($paths as $path) {
                // From the nation down to this area, and everything inside it.
                $query->orWhereRaw("? LIKE area_path || '%'", [$path])->orWhere('area_path', 'like', $path.'%');
            }
        })->orderBy('created_at')->limit(300);
        $mark = md5((string) (clone $all)->pluck('updated_at', 'id')->toJson());

        return [$mark, function () use ($all, $paths) {
            $wards = Area::query()->where('level', 'ward')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $paths, 'areas.path'))->limit(500)->pluck('path', 'id');

            // The phone knows wards and no paths, so each piece of advice names its wards. Null is every ward of this person.
            return $all->with('area')->get()->map(function (Advice $one) use ($wards): array {
                $in = $wards->filter(fn (string $path) => str_starts_with($path, $one->area_path))->keys();

                return [...$one->toPage(), 'wards' => $in->count() === $wards->count() ? null : $in];
            });
        }];
    }

    /** @return array{string, Closure(): mixed} The days of the last month and the next three */
    public function days(User $me): array
    {
        $days = TrainingDay::query()->in($this->access->where($me, 'training.write'))->whereNull('cancelled_at')->whereBetween('on_day', [today()->subMonth(), today()->addMonths(3)])
            ->with(['lesson', 'area'])->orderBy('on_day')->orderBy('id')->limit(150)->get();
        $mark = md5((string) $days->pluck('updated_at', 'id')->toJson().$days->pluck('came')->implode(','));

        return [$mark, function () use ($days) {
            $guests = DB::table('training_guests')->whereIn('training_day_id', $days->modelKeys())->where('came', true)->get(['training_day_id', 'farmer_id'])->groupBy('training_day_id');

            return $days->map(fn (TrainingDay $one) => [
                'id' => $one->id, 'lesson' => $one->lesson_id, 'area' => $one->area_id, 'place' => $one->place, 'day' => $one->on_day->toDateString(), 'time' => $one->at_time,
                'trainer' => $one->trainer_name, 'done' => $one->done_at !== null, 'guests' => ($guests[$one->id] ?? collect())->pluck('farmer_id'),
            ]);
        }];
    }

    /**
     * @param  list<string>  $farmers
     * @return array<string, array<string, mixed>> farmer => lesson => what she knows
     */
    public function facts(array $farmers): array
    {
        $known = [];
        foreach (DB::table('farmer_lessons')->whereIn('farmer_id', $farmers)->get(['farmer_id', 'lesson_id', 'came_at', 'passed_at']) as $row) {
            if ($row->came_at !== null || $row->passed_at !== null) {
                $known[$row->farmer_id][$row->lesson_id] = $row->passed_at !== null ? 'passed' : 'came';
            }
        }

        return $known;
    }

    /** @return list<array<string, mixed>> For the page of a farmer in the office */
    public function card(string $farmer): array
    {
        return DB::table('farmer_lessons')->join('lessons', 'lessons.id', '=', 'farmer_lessons.lesson_id')->where('farmer_id', $farmer)->whereRaw('(came_at IS NOT NULL OR passed_at IS NOT NULL)')
            ->orderByDesc('farmer_lessons.updated_at')->limit(60)->get(['lessons.id', 'lessons.title', 'lessons.picture', 'passed_at'])
            ->map(fn (object $row) => ['id' => $row->id, 'name' => json_decode($row->title, true)['en'], 'picture' => $row->picture, 'passed' => $row->passed_at !== null])->all();
    }

    private function day(User $me, string $id): ?TrainingDay
    {
        $day = TrainingDay::with(['area', 'lesson'])->whereNull('cancelled_at')->find($id);

        return $day !== null && $this->access->may($me, 'training.write', $day->area) ? $day : null;
    }

    private function farmer(string $id, string $in = ''): ?Farmer
    {
        $farmer = Farmer::with('area')->find($id);
        if ($farmer?->merged_into !== null) {
            $farmer = Farmer::with('area')->find($farmer->merged_into);
        }

        return $farmer !== null && str_starts_with($farmer->area_path, $in) ? $farmer : null;
    }

    /** @return list<string> */
    private function paths(User $me): array
    {
        return array_values(array_unique([...$this->access->where($me, 'training.write'), ...$this->access->where($me, 'farmers.write')]));
    }

    /** @return array{status: string, message: string} */
    private function refused(string $message): array
    {
        return ['status' => 'refused', 'message' => $message];
    }
}
