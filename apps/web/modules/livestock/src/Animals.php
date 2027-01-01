<?php

namespace Modules\Livestock;

use App\Models\User;
use App\Platform\History\History;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Farmers\Farmer;

/** Everything that changes the animals of a farm. */
class Animals
{
    /** So many farms in one ward with many deaths in one week make an alarm. */
    public const FARMS_FOR_ALARM = 3;

    /** So many days of eggs are shown. */
    public const DAYS = 14;

    public function __construct(private readonly History $history) {}

    /** @param array{id?: string, name?: string|null, number: int, weeks?: int|null, day: Carbon} $data */
    public function add(User $by, Farmer $farmer, Kind $kind, array $data): Group
    {
        return DB::transaction(function () use ($by, $farmer, $kind, $data): Group {
            $group = Group::create([
                ...(isset($data['id']) ? ['id' => $data['id']] : []), 'farmer_id' => $farmer->id, 'kind_id' => $kind->id, 'area_path' => $farmer->area_path, 'name' => $data['name'] ?? null,
                'came' => $data['number'], 'number' => $data['number'], 'came_on' => $data['day'], 'born_on' => $data['day']->copy()->subWeeks((int) ($data['weeks'] ?? 0)),
            ]);
            $this->note('animals.added', $by, $farmer, ['animals' => $kind->name['en'], 'number' => $group->number]);

            return $group;
        });
    }

    /** Somebody counted again. */
    public function recount(User $by, Group $group, int $number): void
    {
        if ($number === $group->number) {
            return;
        }
        DB::transaction(function () use ($by, $group, $number): void {
            $before = $group->number;
            $group->update(['number' => $number]);
            $this->note('animals.counted', $by, $group->farmer, ['animals' => $group->kind->name['en'], 'before' => $before, 'number' => $number]);
        });
    }

    /**
     * Eggs, feed, water, deaths, sales and the look of a pond.
     *
     * @param  array{count?: int|null, broken?: int|null, kg?: float|null, temperature?: float|null, colour?: string|null}  $data
     * @return string|null what the person must know: "throw-away", "too-early" or "deaths"
     */
    public function day(User $by, Group $group, string $kind, Carbon $day, array $data): ?string
    {
        return DB::transaction(function () use ($by, $group, $kind, $day, $data): ?string {
            $group = Group::with(['kind', 'farmer'])->whereKey($group->id)->lockForUpdate()->firstOrFail();
            $count = (int) ($data['count'] ?? 0);
            $kg = isset($data['kg']) ? (float) $data['kg'] : null;
            $safe = match ($kind) {
                'eggs' => $group->eggs_safe_on, 'sold' => $group->meat_safe_on, default => null
            };
            $early = $safe !== null && $day->lt($safe);
            $this->write($by, $group, $kind, $day, [
                'count' => in_array($kind, ['eggs', 'dead', 'sold'], true) ? $count : null, 'broken' => $kind === 'eggs' ? $data['broken'] ?? null : null,
                'kg' => in_array($kind, ['feed', 'sold'], true) ? $kg : null, 'temperature' => $kind === 'pond' ? $data['temperature'] ?? null : null, 'colour' => $kind === 'pond' ? $data['colour'] ?? null : null, 'too_early' => $early,
            ]);
            match ($kind) {
                // Eggs during a waiting time are thrown away. They are written down, but they are no harvest.
                'eggs' => $early ? null : $group->increment('eggs', $count),
                'feed' => $kg === null ? null : $group->increment('feed_kg', $kg),
                'dead' => $group->update(['dead' => $group->dead + $count, 'number' => max(0, $group->number - $count)]),
                'sold' => $group->update(['sold' => $group->sold + $count, 'sold_kg' => (float) $group->sold_kg + (float) $kg, 'number' => max(0, $group->number - $count)]),
                default => null,
            };
            $many = $kind === 'dead' && $this->lookAtDeaths($by, $group);
            if ($kind === 'sold' && $early) {
                $this->problem($by, $group, Problem::TOO_EARLY, null);
            }
            $this->note('animals.'.$kind, $by, $group->farmer, array_filter(['animals' => $group->kind->name['en'], 'number' => $count, 'kg' => $kg, 'too early' => $early]));

            return match (true) {
                $many => 'deaths', $early => $kind === 'eggs' ? 'throw-away' : 'too-early', default => null
            };
        });
    }

    /** @param array{medicine: string, waitEggs?: int|null, waitMeat?: int|null} $data */
    public function medicine(User $by, Group $group, string $kind, Carbon $day, array $data): void
    {
        DB::transaction(function () use ($by, $group, $kind, $day, $data): void {
            $group = Group::with(['kind', 'farmer'])->whereKey($group->id)->lockForUpdate()->firstOrFail();
            $name = trim($data['medicine']);
            $this->write($by, $group, $kind, $day, ['medicine' => $name]);
            $until = function (?Carbon $now, ?int $wait) use ($day): ?Carbon {
                // A short wait never ends a longer one.
                $new = $wait === null || $wait === 0 ? null : $day->copy()->addDays($wait);

                return $now === null || ($new !== null && $new->gt($now)) ? $new : $now;
            };
            $group->update([
                'eggs_safe_on' => $until($group->eggs_safe_on, $data['waitEggs'] ?? null), 'meat_safe_on' => $until($group->meat_safe_on, $data['waitMeat'] ?? null),
                ...($kind === 'vaccine' ? ['given' => array_values(array_unique([...$group->given, $name]))] : []),
            ]);
            $this->note('animals.'.$kind, $by, $group->farmer, ['animals' => $group->kind->name['en'], 'name' => $name]);
        });
    }

    public function problem(User $by, Group $group, string $kind, ?string $note, ?string $id = null, ?string $photo = null): Problem
    {
        return DB::transaction(function () use ($by, $group, $kind, $note, $id, $photo): Problem {
            $problem = Problem::create([
                ...($id === null ? [] : ['id' => $id]), 'farmer_id' => $group->farmer_id, 'group_id' => $group->id, 'area_path' => $group->area_path, 'kind' => $kind, 'note' => $note, 'photo_path' => $photo,
            ]);
            $this->note('animals.problem', $by, $group->farmer, ['animals' => $group->kind->name['en'], 'problem' => $kind]);

            return $problem;
        });
    }

    public function keepPhoto(Problem $problem, string $path): void
    {
        $old = $problem->photo_path;
        $problem->update(['photo_path' => $path]);
        $this->heard($problem->farmer_id);
        if ($old !== null) {
            Storage::delete($old);
        }
    }

    public function answer(User $by, Problem $problem, string $answer, bool $solved): void
    {
        DB::transaction(function () use ($by, $problem, $answer, $solved): void {
            $problem->update(['answer' => $answer, 'answered_by' => $by->name, 'answered_at' => now(), 'closed_at' => $solved ? now() : null]);
            $this->note('animals.answered', $by, $problem->farmer, ['problem' => $problem->kind, 'solved' => $solved]);
        });
    }

    public function end(User $by, Group $group, string $reason): void
    {
        DB::transaction(function () use ($by, $group, $reason): void {
            $group->update(['ended_on' => today(), 'end_reason' => $reason]);
            Problem::where('group_id', $group->id)->whereNull('closed_at')->update(['closed_at' => now()]);
            $this->note('animals.ended', $by, $group->farmer, ['animals' => $group->kind->name['en'], 'why' => $reason]);
        });
    }

    public function closeAlarm(User $by, Alarm $alarm, string $done): void
    {
        DB::transaction(function () use ($by, $alarm, $done): void {
            $alarm->update(['done' => $done, 'closed_by' => $by->name, 'closed_at' => now()]);
            $this->history->record('alarm.closed', 'area', $alarm->area_id, $alarm->area->name, after: ['about' => $alarm->about, 'done' => $done], actor: $by);
        });
    }

    /**
     * What can come to the scale, and what must wait because of a medicine.
     *
     * @param  list<string>  $farmers
     * @return array<string, array<string, array{until: string, why: string}|null>>
     */
    public function toSell(array $farmers, Carbon $day): array
    {
        $all = [];
        $today = $day->toDateString();
        $rows = DB::table('animal_groups')->join('animal_kinds', 'animal_kinds.id', '=', 'animal_groups.kind_id')->whereIn('farmer_id', $farmers)
            ->where(fn ($query) => $query->whereNull('ended_on')->orWhere('eggs_safe_on', '>', $today)->orWhere('meat_safe_on', '>', $today))
            ->groupBy('farmer_id', 'kind_id', 'type')->selectRaw('farmer_id, kind_id, type, max(eggs_safe_on) AS eggs, max(meat_safe_on) AS meat')->get();
        $wait = fn (?string $until): ?array => $until !== null && $until > $today ? ['until' => $until, 'why' => 'medicine'] : null;
        foreach ($rows as $one) {
            if ($one->type === 'eggs') {
                $all[$one->farmer_id]["eggs:{$one->kind_id}"] = $wait($one->eggs);
            }
            $all[$one->farmer_id]["meat:{$one->kind_id}"] = $wait($one->meat);
        }

        return $all;
    }

    /** The animals of the double belong to the same person. */
    public function move(Farmer $from, Farmer $to): void
    {
        foreach (['animal_groups', 'animal_diary', 'animal_problems'] as $table) {
            DB::table($table)->where('farmer_id', $from->id)->update(['farmer_id' => $to->id, ...($table === 'animal_diary' ? [] : ['area_path' => $to->area_path])]);
        }
    }

    /**
     * All animals of each farmer, in six queries for any number of farmers.
     *
     * @param  list<string>  $farmers
     * @return array<string, list<array<string, mixed>>>
     */
    public function of(array $farmers, int $diary = 5): array
    {
        $groups = Group::with('kind')->whereIn('farmer_id', $farmers)->whereNull('ended_on')->orderBy('came_on')->orderBy('id')->get();
        if ($groups->isEmpty()) {
            return [];
        }
        $ids = '{'.implode(',', $groups->modelKeys()).'}';
        $entries = collect(DB::select(
            'SELECT * FROM (SELECT group_id, kind, on_day, count, broken, kg, medicine, temperature, colour, too_early, by_name, row_number() OVER (PARTITION BY group_id ORDER BY on_day DESC, created_at DESC) AS n FROM animal_diary WHERE group_id = ANY(?::uuid[])) last_ones WHERE n <= ?',
            [$ids, $diary],
        ))->groupBy('group_id');
        $from = today()->subDays(self::DAYS - 1);
        $recent = collect(DB::select(
            "SELECT group_id, kind, on_day, sum(count) AS count FROM animal_diary WHERE group_id = ANY(?::uuid[]) AND on_day >= ? AND kind IN ('eggs', 'dead') GROUP BY 1, 2, 3",
            [$ids, $from->toDateString()],
        ))->groupBy('group_id');
        $problems = Problem::whereIn('group_id', $groups->modelKeys())->where(fn ($query) => $query->whereNull('closed_at')->orWhere('closed_at', '>', now()->subDays(14)))->orderByDesc('created_at')->get()->groupBy('group_id');

        $all = [];
        foreach ($groups as $one) {
            $rows = $recent[$one->id] ?? collect();
            $eggs = [];
            foreach ($rows->where('kind', 'eggs') as $row) {
                $eggs[$row->on_day] = (int) $row->count;
            }
            $all[$one->farmer_id][] = [
                ...$this->small($one, $eggs),
                'deadWeek' => (int) $rows->where('kind', 'dead')->where('on_day', '>', today()->subDays(7)->toDateString())->sum('count'),
                'diary' => array_map($this->row(...), array_values(($entries[$one->id] ?? collect())->all())),
                'problems' => ($problems[$one->id] ?? collect())->map(fn (Problem $row) => ['id' => $row->id, 'kind' => $row->kind, 'note' => $row->note, 'photo' => $row->photo_path !== null, 'answer' => $row->answer, 'by' => $row->answered_by, 'open' => $row->closed_at === null])->values()->all(),
            ];
        }

        return $all;
    }

    /** @return array<string, mixed> */
    private function row(object $row): array
    {
        $row = (array) $row;
        $number = fn (string $key): ?float => $row[$key] === null ? null : (float) $row[$key];

        return [
            'kind' => $row['kind'], 'day' => $row['on_day'], 'count' => $row['count'], 'broken' => $row['broken'], 'kg' => $number('kg'), 'medicine' => $row['medicine'],
            'temperature' => $number('temperature'), 'colour' => $row['colour'], 'early' => $row['too_early'], 'by' => $row['by_name'],
        ];
    }

    /**
     * @param  array<string, int>  $eggs  day => eggs
     * @return array<string, mixed>
     */
    private function small(Group $one, array $eggs): array
    {
        $later = fn (?Carbon $day) => $day !== null && $day->gt(today()) ? $day->toDateString() : null;

        return [
            'id' => $one->id, 'animals' => $one->kind_id, 'name' => $one->name, 'number' => $one->number, 'came' => $one->came, 'cameOn' => $one->came_on->toDateString(), 'born' => $one->born_on->toDateString(),
            'dead' => $one->dead, 'eggs' => $one->eggs, 'feedKg' => (float) $one->feed_kg, 'sold' => $one->sold, 'soldKg' => (float) $one->sold_kg,
            'eggsSafe' => $later($one->eggs_safe_on), 'meatSafe' => $later($one->meat_safe_on), 'given' => $one->given, 'due' => $one->due(), 'eggDays' => (object) $eggs,
        ];
    }

    /** Too many dead: the office hears it once, and with several farms in the ward it is an alarm. */
    private function lookAtDeaths(User $by, Group $group): bool
    {
        $dead = (int) DB::table('animal_diary')->where('group_id', $group->id)->where('kind', 'dead')->where('on_day', '>', today()->subDays(7)->toDateString())->sum('count');
        if (! Outlook::tooMany($group->kind, $dead, $group->number)) {
            return false;
        }
        if (! Problem::where('group_id', $group->id)->where('kind', Problem::DEATHS)->whereNull('closed_at')->exists()) {
            $this->problem($by, $group, Problem::DEATHS, null);
        }
        $about = $group->kind->about();
        $farms = DB::table('animal_problems')->join('animal_groups', 'animal_groups.id', '=', 'animal_problems.group_id')->join('animal_kinds', 'animal_kinds.id', '=', 'animal_groups.kind_id')
            ->where('animal_problems.area_path', $group->area_path)->where('animal_problems.kind', Problem::DEATHS)->where('animal_problems.created_at', '>', now()->subDays(7))
            ->where('animal_kinds.type', $about === 'fish' ? '=' : '!=', 'fish')->distinct()->count('animal_problems.farmer_id');
        if ($farms >= self::FARMS_FOR_ALARM) {
            $ward = $group->farmer->area_id;
            DB::statement(
                'INSERT INTO animal_alarms (id, area_id, area_path, about, farms, created_at, updated_at) VALUES (?, ?, ?, ?, ?, now(), now()) ON CONFLICT (area_id, about) WHERE closed_at IS NULL DO UPDATE SET farms = EXCLUDED.farms, updated_at = now()',
                [(string) Str::uuid7(), $ward, $group->area_path, $about, $farms],
            );
        }

        return true;
    }

    /** @param array<string, mixed> $more */
    private function write(User $by, Group $group, string $kind, Carbon $day, array $more): void
    {
        DB::table('animal_diary')->insert(['id' => (string) Str::uuid7(), 'group_id' => $group->id, 'farmer_id' => $group->farmer_id, 'kind' => $kind, 'on_day' => $day->toDateString(), 'by_id' => $by->id, 'by_name' => $by->name, ...$more]);
    }

    /** @param array<string, mixed> $after */
    private function note(string $action, User $by, Farmer $farmer, array $after): void
    {
        $this->history->record($action, 'farmer', $farmer->id, $farmer->number, after: $after, actor: $by);
        $this->heard($farmer->id);
        CountAnimals::dispatch($farmer->area_id)->delay(20)->afterCommit();
    }

    /** The phones of this ward hear about it with the farmer. Quietly: the farmer herself did not change. */
    private function heard(string $farmer): void
    {
        DB::table('farmers')->where('id', $farmer)->update(['updated_at' => now()]);
    }
}
