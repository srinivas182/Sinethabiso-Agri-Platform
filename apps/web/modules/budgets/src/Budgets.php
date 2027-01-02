<?php

namespace Modules\Budgets;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What an area may spend, what it spent, and what is left. */
class Budgets
{
    /** From so many of a hundred on somebody hears it. */
    public const SOON = 80;

    public function __construct(private readonly History $history, private readonly Access $access) {}

    /**
     * Half years, because summer and winter crops cost differently, and a whole year.
     *
     * @return list<array{key: string, name: string, from: string, to: string}>
     */
    public static function seasons(): array
    {
        $start = today()->month >= 4 && today()->month <= 9 ? Carbon::create(today()->year, 4, 1) : Carbon::create(today()->month >= 10 ? today()->year : today()->year - 1, 10, 1);
        $year = Carbon::create(today()->month >= 4 ? today()->year : today()->year - 1, 4, 1);
        $name = fn (Carbon $from): string => $from->month === 4 ? "Winter {$from->year}" : "Summer {$from->year} to ".($from->year + 1);
        $all = [];
        foreach ([$start, $start->copy()->addMonths(6)] as $from) {
            $all[] = ['key' => $from->toDateString().'/6', 'name' => $name($from), 'from' => $from->toDateString(), 'to' => $from->copy()->addMonths(6)->subDay()->toDateString()];
        }
        $all[] = ['key' => $year->toDateString().'/12', 'name' => "The year from April {$year->year}", 'from' => $year->toDateString(), 'to' => $year->copy()->addYear()->subDay()->toDateString()];

        return $all;
    }

    /** What was spent under a budget. The sums are kept, so a nation is as fast as a ward. */
    private const USED = "(SELECT coalesce(sum(s.cents), 0) FROM book_sums s WHERE s.area_path ~>=~ b.area_path AND s.area_path ~<~ (rtrim(b.area_path, '/') || '0') AND s.month BETWEEN b.from_on AND b.to_on AND s.account IN ('costs.spent', 'farmers.food') AND (b.kind = '' OR s.kind = b.kind))::bigint";

    /**
     * The budget with the least left that this cost falls under, here or in an area above.
     *
     * @return array{left: int, area: string, kind: string}|null Null when there is no budget
     */
    public function left(string $path, string $kind, Carbon $day): ?array
    {
        return $this->leftFor([[$path, $kind, $day->toDateString()]])[0] ?? null;
    }

    /**
     * The same for a whole list, in one query. Each budget is added up once, also when a hundred costs fall under it.
     *
     * @param  list<array{string, string, string}>  $costs  Path, kind and day
     * @return array<int, array{left: int, area: string, kind: string}>
     */
    public function leftFor(array $costs): array
    {
        if ($costs === []) {
            return [];
        }
        $column = fn (int $n): string => '{'.implode(',', array_map(fn (array $one): string => '"'.$one[$n].'"', $costs)).'}';
        $rows = DB::select("WITH q AS (SELECT * FROM unnest(?::text[], ?::text[], ?::date[]) WITH ORDINALITY AS q(path, kind, day, n)),
            m AS MATERIALIZED (SELECT q.n, b.id FROM q JOIN budgets b ON b.state = 'agreed' AND q.day BETWEEN b.from_on AND b.to_on AND b.kind IN ('', q.kind) AND q.path LIKE b.area_path || '%'),
            u AS MATERIALIZED (SELECT b.id, b.area_id, b.kind, b.cents - ".self::USED.' AS "left" FROM budgets b WHERE b.id IN (SELECT id FROM m))
            SELECT DISTINCT ON (m.n) m.n, u."left", a.name AS area, u.kind FROM m JOIN u ON u.id = m.id JOIN areas a ON a.id = u.area_id ORDER BY m.n, u."left"', [$column(0), $column(1), $column(2)]);
        $all = [];
        foreach ($rows as $one) {
            $all[$one->n - 1] = ['left' => (int) $one->left, 'area' => $one->area, 'kind' => $one->kind];
        }

        return $all;
    }

    /**
     * The budgets of one area with what is used.
     *
     * @return Collection<int, object>
     */
    public function of(Area $area, string $from, string $to): Collection
    {
        return collect(DB::select('SELECT b.id, b.kind, b.from_on, b.to_on, b.cents, b.by_name, b.agreed_by, '.self::USED." AS used FROM budgets b WHERE b.area_id = ? AND b.state = 'agreed' AND b.from_on = ? AND b.to_on = ? ORDER BY b.kind", [$area->id, $from, $to]));
    }

    /**
     * The whole budget of each area below, for one look.
     *
     * @return list<object>
     */
    public function below(Area $area, string $from, string $to): array
    {
        return DB::select("SELECT c.id, c.name, b.cents, (SELECT coalesce(sum(s.cents), 0) FROM book_sums s WHERE s.area_path ~>=~ c.path AND s.area_path ~<~ (rtrim(c.path, '/') || '0') AND s.month BETWEEN ? AND ? AND s.account IN ('costs.spent', 'farmers.food'))::bigint AS used
            FROM areas c LEFT JOIN budgets b ON b.area_id = c.id AND b.kind = '' AND b.state = 'agreed' AND b.from_on = ? AND b.to_on = ? WHERE c.parent_id = ? AND c.closed_at IS NULL ORDER BY CASE WHEN b.cents > 0 THEN 1 ELSE 0 END DESC, used DESC, length(c.name), c.name LIMIT 500", [$from, $to, $from, $to, $area->id]);
    }

    /** @return list<object> Budgets of today that are nearly used up, or more than that */
    public function full(): array
    {
        return DB::select('SELECT * FROM (SELECT b.id, b.area_id, a.name AS area, b.kind, b.cents, '.self::USED." AS used FROM budgets b JOIN areas a ON a.id = b.area_id WHERE b.state = 'agreed' AND ? BETWEEN b.from_on AND b.to_on) x WHERE used * 100 >= cents * ? ORDER BY used::numeric / cents DESC LIMIT 1000", [today()->toDateString(), self::SOON]);
    }

    public function ask(User $by, Area $area, string $kind, string $season, int $cents): Budget
    {
        $chosen = collect(self::seasons())->firstWhere('key', $season) ?? throw new Wrong('Choose a season.');

        return DB::transaction(function () use ($by, $area, $kind, $chosen, $cents): Budget {
            Budget::query()->where('area_id', $area->id)->where('kind', $kind)->where('from_on', $chosen['from'])->where('state', 'asks')->update(['state' => 'old']);
            $budget = Budget::create(['area_id' => $area->id, 'area_path' => $area->path, 'kind' => $kind, 'from_on' => $chosen['from'], 'to_on' => $chosen['to'], 'cents' => $cents, 'by_id' => $by->id, 'by_name' => $by->name]);
            $this->history->record('budget.asked', 'budget', $budget->id, $area->name, after: ['for' => $kind === '' ? 'everything' : Pots::KINDS[$kind][0] ?? 'Food from farmers', 'rand' => round($cents / 100, 2), 'season' => $chosen['name']], actor: $by);

            return $budget;
        });
    }

    public function decide(User $by, Budget $budget, bool $yes, ?string $why): void
    {
        DB::transaction(function () use ($by, $budget, $yes, $why): void {
            $budget = Budget::with('area')->whereKey($budget->id)->lockForUpdate()->firstOrFail();
            match (true) {
                $budget->state !== 'asks' => throw new Wrong('Somebody decided already.'),
                $this->access->sameSide($by, $budget->by_id, 'payments.approve') => throw new Wrong('You wrote this budget. Another person agrees to it.'),
                default => null,
            };
            if ($yes) {
                // The old one stays to be seen.
                Budget::query()->where('area_id', $budget->area_id)->where('kind', $budget->kind)->where('from_on', $budget->from_on)->where('state', 'agreed')->update(['state' => 'old']);
            }
            $budget->update(['state' => $yes ? 'agreed' : 'refused', 'agreed_by' => $this->access->signature($by, 'payments.approve'), 'why' => $why]);
            $this->history->record($yes ? 'budget.agreed' : 'budget.refused', 'budget', $budget->id, $budget->area->name, after: ['rand' => round($budget->cents / 100, 2)], reason: $why, actor: $by);
        });
    }
}
