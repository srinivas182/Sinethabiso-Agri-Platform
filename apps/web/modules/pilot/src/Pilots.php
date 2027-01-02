<?php

namespace Modules\Pilot;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Plan it, start it, hear each week how it was, and decide. */
class Pilots
{
    /** What must be there in each ward on the first day. "auto": the program sees it by itself. key => [name, text, picture, auto] */
    public const STEPS = [
        'people' => ['Everybody can sign in', 'Each person who works in the ward signed in one time', 'pin', true],
        'farmers' => ['The farmers are in', 'From a list, or one by one', 'house', true],
        'phones' => ['Phones were tried', 'One whole day in the field, without network', 'no-net', false],
        'scale' => ['The scale is right', 'Checked with a weight that you know', 'scale', false],
        'trained' => ['The team had its first day', 'Each person went through the own guide', 'star', false],
        'paper' => ['Paper lies ready', 'Empty slips and a pen, for a day when nothing works', 'slip', false],
        'call' => ['Everybody knows whom to call', 'One name and one number, on the wall', 'call', false],
    ];

    /** What was not easy. key => [name, picture] */
    public const TROUBLES = ['phone' => ['The phone or app', 'new-phone'], 'net' => ['No network', 'no-net'], 'words' => ['I did not understand it', 'unsure'], 'scale' => ['The weighing', 'scale'], 'money' => ['The money', 'money'], 'help' => ['Nobody helped', 'call']];

    public const DECISIONS = ['go' => 'Go on, and bring in more wards', 'repair' => 'Repair first, and look again', 'stop' => 'Stop'];

    private const RUNS = 'pilot.runs';

    public function __construct(private readonly History $history, private readonly Count $count) {}

    public function open(): ?Pilot
    {
        return Pilot::query()->where('state', '<>', 'over')->first();
    }

    public function last(): ?Pilot
    {
        return Pilot::query()->orderByDesc('decided_at')->first();
    }

    /** @param list<string> $wards */
    public function plan(User $by, string $name, array $wards, int $weeks): Pilot
    {
        return DB::transaction(function () use ($by, $name, $wards, $weeks): Pilot {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('pilot'))");
            if ($this->open() !== null) {
                throw new Wrong('There is a pilot already. Finish it first.');
            }
            $areas = Area::query()->whereIn('id', $wards)->where('level', 'ward')->whereNull('closed_at')->get();
            if ($areas->isEmpty()) {
                throw new Wrong('Choose at least one ward.');
            }
            $pilot = Pilot::create(['name' => $name, 'weeks' => $weeks, 'goals' => array_map(fn (array $one): int => $one[1], Count::GOALS)]);
            DB::table('pilot_wards')->insert($areas->map(fn (Area $one): array => ['pilot_id' => $pilot->id, 'area_id' => $one->id, 'area_path' => $one->path, 'steps' => '{}'])->all());
            $this->history->record('pilot.planned', 'pilot', $pilot->id, $name, after: ['wards' => $areas->pluck('name')->all(), 'weeks' => $weeks], actor: $by);

            return $pilot;
        });
    }

    /** @param array<string, int> $goals */
    public function goals(User $by, Pilot $pilot, array $goals, string $why): void
    {
        $this->living($pilot);
        $new = [...$pilot->goals, ...array_intersect_key($goals, Count::GOALS)];
        DB::transaction(function () use ($by, $pilot, $new, $why): void {
            $this->history->record('pilot.goals', 'pilot', $pilot->id, $pilot->name, $pilot->goals, $new, $why, $by);
            $pilot->update(['goals' => $new]);
        });
    }

    public function tick(User $by, Pilot $pilot, Area $ward, string $step, bool $done): void
    {
        $this->living($pilot);
        if (! isset(self::STEPS[$step]) || self::STEPS[$step][3]) {
            throw new Wrong('The program sees this by itself.');
        }
        DB::transaction(function () use ($by, $pilot, $ward, $step, $done): void {
            $row = DB::table('pilot_wards')->where(['pilot_id' => $pilot->id, 'area_id' => $ward->id])->lockForUpdate()->first();
            abort_if($row === null, 404);
            $steps = (array) json_decode($row->steps, true);
            if ($done === isset($steps[$step])) {
                return;
            }
            $done ? $steps[$step] = ['by' => $by->name, 'on' => today()->toDateString()] : array_splice($steps, (int) array_search($step, array_keys($steps), true), 1);
            DB::table('pilot_wards')->where(['pilot_id' => $pilot->id, 'area_id' => $ward->id])->update(['steps' => json_encode((object) $steps)]);
            $this->history->record('pilot.step', 'area', $ward->id, $ward->name, after: ['step' => self::STEPS[$step][0], 'done' => $done], actor: $by);
        });
    }

    /**
     * The start list of each ward.
     *
     * @param  list<string>|null  $paths  Only wards below these, or all
     * @return list<array{id: string, name: string, done: int, steps: array<string, array{by?: string, on?: string, text?: string}|null>}>
     */
    public function wards(Pilot $pilot, ?array $paths = null): array
    {
        $rows = DB::table('pilot_wards')->join('areas', 'areas.id', '=', 'area_id')->where('pilot_id', $pilot->id)->when($paths !== null, fn ($query) => $query->whereIn('area_id', Area::query()->where(fn ($some) => Area::below($some, $paths ?? []))->select('id')))->orderBy('areas.name')->get(['areas.id', 'areas.name', 'pilot_wards.steps']);
        if ($rows->isEmpty()) {
            return [];
        }
        $list = '{'.$rows->pluck('id')->implode(',').'}';
        $farmers = DB::table('farmers')->whereIn('area_id', $rows->pluck('id'))->whereNull('left_at')->whereNull('merged_into')->groupBy('area_id')->selectRaw('area_id, count(*) AS n')->pluck('n', 'area_id');
        $people = collect(DB::select("SELECT a.area_id, count(DISTINCT u.id) AS n, count(DISTINCT u.id) FILTER (WHERE u.last_sign_in_at IS NOT NULL) AS was FROM assignments a JOIN users u ON u.id = a.user_id
            WHERE a.role <> 'farmer' AND a.area_id = ANY (?::uuid[]) AND u.blocked_at IS NULL AND (a.ends_on IS NULL OR a.ends_on >= ?) GROUP BY a.area_id", [$list, today()->toDateString()]))->keyBy('area_id');

        return array_values($rows->map(function (object $one) use ($farmers, $people): array {
            $kept = (array) json_decode($one->steps, true);
            $n = (int) ($farmers[$one->id] ?? 0);
            $who = $people[$one->id] ?? null;
            $steps = [];
            foreach (self::STEPS as $key => $step) {
                $steps[$key] = match ($key) {
                    'farmers' => $n === 0 ? null : ['text' => $n === 1 ? '1 farmer' : "{$n} farmers"],
                    'people' => $who === null || (int) $who->was < (int) $who->n ? null : ['text' => "All {$who->n}"],
                    default => $kept[$key] ?? null,
                };
            }

            return ['id' => $one->id, 'name' => $one->name, 'done' => count(array_filter($steps)), 'steps' => $steps, 'note' => $who === null ? 'Nobody works here yet' : "{$who->was} of {$who->n} people signed in"];
        })->all());
    }

    /** Somebody may start although something is missing. Then the reason stands on the page until the end. */
    public function start(User $by, Pilot $pilot, ?string $anyway, int $missing): void
    {
        if ($pilot->state !== 'plan') {
            throw new Wrong('It started already.');
        }
        if ($missing > 0 && blank($anyway)) {
            throw new Wrong('Something is still missing. Finish it, or write why you start anyway.');
        }
        DB::transaction(function () use ($by, $pilot, $anyway, $missing): void {
            $pilot->update(['state' => 'runs', 'from_on' => today(), 'started_by' => $by->name, 'why_anyway' => $missing > 0 ? $anyway : null]);
            $this->history->record('pilot.started', 'pilot', $pilot->id, $pilot->name, after: ['missing' => $missing], reason: $missing > 0 ? $anyway : null, actor: $by);
            $this->count->keep($pilot);
        });
        Cache::forget(self::RUNS);
    }

    public function decide(User $by, Pilot $pilot, string $decision, string $why): void
    {
        if ($pilot->state !== 'runs') {
            throw new Wrong('Only a pilot that runs can be decided.');
        }
        DB::transaction(function () use ($by, $pilot, $decision, $why): void {
            $this->count->keep($pilot);
            // Repair keeps it running. The other two end it.
            $pilot->update(['state' => $decision === 'repair' ? 'runs' : 'over', 'decision' => $decision, 'why' => $why, 'decided_by' => $by->name, 'decided_at' => now()]);
            $this->history->record('pilot.decided', 'pilot', $pilot->id, $pilot->name, after: ['decision' => $decision], reason: $why, actor: $by);
        });
        Cache::forget(self::RUNS);
    }

    /**
     * Is this person asked this week?
     *
     * @return array{Pilot, Area, bool, bool}|null The pilot, the ward, if this is a farmer, and if the answer is there already
     */
    public function asks(User $person): ?array
    {
        // Asked on every page of everybody, and nearly always the answer is no.
        $id = Cache::remember(self::RUNS, 300, fn (): string => (string) Pilot::query()->where('state', 'runs')->value('id'));
        $pilot = $id === '' ? null : Pilot::query()->where('state', 'runs')->find($id);
        if ($pilot === null) {
            return null;
        }
        $one = Assignment::query()->now()->with('area')->where('user_id', $person->id)->whereIn('area_id', DB::table('pilot_wards')->where('pilot_id', $pilot->id)->select('area_id'))->orderByRaw("role = 'farmer'")->first();
        if ($one === null) {
            return null;
        }

        return [$pilot, $one->area, $one->role === 'farmer', DB::table('pilot_answers')->where(['pilot_id' => $pilot->id, 'person_id' => $person->id, 'week' => today()->startOfWeek()->toDateString()])->exists()];
    }

    /** @param list<string> $wrong */
    public function answer(User $person, string $easy, array $wrong, ?string $words): void
    {
        [$pilot, $ward, $farmer] = $this->asks($person) ?? throw new Wrong('Nobody asks you this week.');
        DB::table('pilot_answers')->upsert([[
            'id' => (string) str()->uuid7(), 'pilot_id' => $pilot->id, 'area_id' => $ward->id, 'week' => today()->startOfWeek()->toDateString(), 'person_id' => $person->id, 'farmer' => $farmer,
            'easy' => $easy, 'wrong' => json_encode($easy === 'easy' ? [] : $wrong), 'words' => $farmer ? null : $words, 'created_at' => now(),
        ]], ['pilot_id', 'week', 'person_id'], ['easy', 'wrong', 'words', 'created_at']);
    }

    private function living(Pilot $pilot): void
    {
        if ($pilot->state === 'over') {
            throw new Wrong('This pilot is over.');
        }
    }
}
