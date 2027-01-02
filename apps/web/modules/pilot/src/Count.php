<?php

namespace Modules\Pilot;

use App\Platform\Modules\ModuleManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Five plain questions, answered from what people did and not from what we hope.
 * Each has the number that is good, the number of all, and is not said at all when there are too few to be fair.
 */
class Count
{
    /** key => [what it says, goal in parts of a hundred, fewer than this say nothing] */
    public const GOALS = [
        'used' => ['People who work here used it this week', 80, 3],
        'slips' => ['Slips without a complaint', 98, 20],
        'phones' => ['Phones that sent their work in the last two days', 90, 3],
        'trained' => ['Farmers who were at a lesson', 60, 10],
        'easy' => ['People who say that it was easy, or not too hard', 80, 5],
    ];

    public function __construct(private readonly ModuleManager $modules) {}

    /** @return array<string, array{good: int, all: int}> */
    public function now(Pilot $pilot): array
    {
        $wards = DB::table('pilot_wards')->where('pilot_id', $pilot->id)->pluck('area_id')->all();
        $week = today()->startOfWeek();
        $numbers = ['used' => $this->used($wards, $week), 'easy' => $this->easy($pilot, $week)];
        if ($this->modules->isOn('weighing')) {
            $numbers['slips'] = $this->slips($wards, $week);
        }
        if ($this->modules->isOn('field-app')) {
            $numbers['phones'] = $this->phones($wards);
        }
        if ($this->modules->isOn('training')) {
            $numbers['trained'] = $this->trained($wards);
        }

        return $numbers;
    }

    /** Keeps the numbers of this week. The last look on Sunday night is the one that stays. */
    public function keep(Pilot $pilot): void
    {
        if ($pilot->state !== 'runs' || $pilot->week() < 1 || $pilot->example) {
            return;
        }
        DB::table('pilot_weeks')->upsert([['pilot_id' => $pilot->id, 'week' => today()->startOfWeek()->toDateString(), 'numbers' => json_encode($this->now($pilot)), 'counted_at' => now()]], ['pilot_id', 'week'], ['numbers', 'counted_at']);
    }

    /** @return list<array{week: string, numbers: array<string, array{good: int, all: int}>, counted: string}> The newest first */
    public function weeks(Pilot $pilot): array
    {
        return array_values(DB::table('pilot_weeks')->where('pilot_id', $pilot->id)->orderByDesc('week')->limit(30)->get()
            ->map(fn (object $one): array => ['week' => $one->week, 'numbers' => json_decode($one->numbers, true), 'counted' => Carbon::parse($one->counted_at)->toIso8601String()])->all());
    }

    /**
     * What most people say went wrong, without who said it.
     *
     * @return array{people: int, wrong: list<array{key: string, n: int}>, words: list<string>}
     */
    public function said(Pilot $pilot, string $week): array
    {
        $people = DB::table('pilot_answers')->where('pilot_id', $pilot->id)->where('week', $week)->count();
        if ($people < self::GOALS['easy'][2]) {
            return ['people' => $people, 'wrong' => [], 'words' => []];
        }
        $wrong = DB::select('SELECT one AS key, count(*) AS n FROM pilot_answers, jsonb_array_elements_text(wrong) AS one WHERE pilot_id = ? AND week = ? GROUP BY one ORDER BY n DESC, one', [$pilot->id, $week]);

        return [
            'people' => $people, 'wrong' => array_map(fn (object $one): array => ['key' => $one->key, 'n' => (int) $one->n], $wrong),
            // In another order than they came, so that the time does not say who it was.
            'words' => array_map(fn (object $one): string => $one->words, DB::select('SELECT words FROM pilot_answers WHERE pilot_id = ? AND week = ? AND words IS NOT NULL ORDER BY md5(id::text) LIMIT 20', [$pilot->id, $week])),
        ];
    }

    /**
     * @param  list<string>  $wards
     * @return array{good: int, all: int}
     */
    private function used(array $wards, Carbon $week): array
    {
        $row = DB::selectOne('SELECT count(*) AS all, count(*) FILTER (WHERE u.last_sign_in_at >= ? OR EXISTS (SELECT 1 FROM devices d WHERE d.user_id = u.id AND d.seen_at >= ?)) AS good
            FROM users u WHERE u.blocked_at IS NULL AND EXISTS (SELECT 1 FROM assignments a WHERE a.user_id = u.id AND a.role <> \'farmer\' AND a.area_id = ANY (?::uuid[]) AND (a.ends_on IS NULL OR a.ends_on >= ?))', [$week, $week, $this->list($wards), today()->toDateString()]);

        return ['good' => (int) $row->good, 'all' => (int) $row->all];
    }

    /**
     * @param  list<string>  $wards
     * @return array{good: int, all: int}
     */
    private function slips(array $wards, Carbon $week): array
    {
        $row = DB::selectOne("SELECT count(*) AS all, count(*) FILTER (WHERE NOT EXISTS (SELECT 1 FROM weighing_changes c WHERE c.number = w.number AND c.kind = 'question')) AS good
            FROM weighings w WHERE w.weighed_on >= ? AND w.area_id = ANY (?::uuid[]) AND w.cancelled_at IS NULL", [$week->toDateString(), $this->list($wards)]);

        return ['good' => (int) $row->good, 'all' => (int) $row->all];
    }

    /**
     * @param  list<string>  $wards
     * @return array{good: int, all: int}
     */
    private function phones(array $wards): array
    {
        $row = DB::selectOne('SELECT count(*) AS all, count(*) FILTER (WHERE d.seen_at >= ?) AS good FROM devices d
            WHERE d.erased_at IS NULL AND d.erase_at IS NULL AND EXISTS (SELECT 1 FROM assignments a WHERE a.user_id = d.user_id AND a.area_id = ANY (?::uuid[]) AND (a.ends_on IS NULL OR a.ends_on >= ?))', [now()->subDays(2), $this->list($wards), today()->toDateString()]);

        return ['good' => (int) $row->good, 'all' => (int) $row->all];
    }

    /**
     * @param  list<string>  $wards
     * @return array{good: int, all: int}
     */
    private function trained(array $wards): array
    {
        $row = DB::selectOne('SELECT count(*) AS all, count(*) FILTER (WHERE EXISTS (SELECT 1 FROM farmer_lessons l WHERE l.farmer_id = f.id AND (l.came_at IS NOT NULL OR l.passed_at IS NOT NULL))) AS good
            FROM farmers f WHERE f.area_id = ANY (?::uuid[]) AND f.left_at IS NULL AND f.merged_into IS NULL', [$this->list($wards)]);

        return ['good' => (int) $row->good, 'all' => (int) $row->all];
    }

    /** @return array{good: int, all: int} */
    private function easy(Pilot $pilot, Carbon $week): array
    {
        $row = DB::table('pilot_answers')->where('pilot_id', $pilot->id)->where('week', $week->toDateString())->selectRaw("count(*) AS all, count(*) FILTER (WHERE easy <> 'hard') AS good")->first();

        return ['good' => (int) $row?->good, 'all' => (int) $row?->all];
    }

    /** @param list<string> $ids */
    private function list(array $ids): string
    {
        return '{'.implode(',', $ids).'}';
    }
}
