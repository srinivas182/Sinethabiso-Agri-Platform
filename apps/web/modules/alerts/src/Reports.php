<?php

namespace Modules\Alerts;

use App\Models\User;
use App\Platform\Field\Produce;
use App\Platform\Field\WardParts;
use App\Platform\History\History;
use App\Platform\People\Area;
use App\Platform\Settings\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Dashboards\CountWard;
use Modules\Dashboards\Level;
use Modules\Dashboards\Measures;

/** The week of each ward with a name under it, and months and quarters that are kept as they were. */
class Reports
{
    public function __construct(private readonly WardParts $parts, private readonly History $history, private readonly Level $level, private readonly Settings $settings) {}

    public static function now(): Carbon
    {
        return Carbon::now((string) config('tshala.zone'));
    }

    /** The Monday of the week that is over. */
    public static function week(): Carbon
    {
        return Carbon::parse(self::now()->startOfWeek(Carbon::MONDAY)->subWeek()->toDateString());
    }

    /** The numbers are counted by the platform. A person only adds words, and cannot change a number. */
    public function send(User $by, Area $ward, ?string $good, ?string $need): WardReport
    {
        $week = self::week();

        return DB::transaction(function () use ($by, $ward, $good, $need, $week): WardReport {
            // The last count of that week. A ward that is new has only the count of today.
            $saved = DB::table('ward_weeks')->where('area_id', $ward->id)->where('week', $week->toDateString())->value('numbers');
            $numbers = $saved === null ? CountWard::count($ward, $this->parts) : json_decode($saved, true);
            if (WardReport::where('area_id', $ward->id)->where('week', $week->toDateString())->lockForUpdate()->exists()) {
                throw new Wrong('The week was sent already.');
            }
            $report = WardReport::create([
                'area_id' => $ward->id, 'area_path' => $ward->path, 'week' => $week->toDateString(), 'numbers' => $numbers, 'state' => Measures::judge($numbers)[0], 'good' => $good, 'need' => $need,
                'made_by_id' => $by->id, 'made_by' => $by->name, 'made_at' => now(),
            ]);
            $this->history->record('report.sent', 'area', $ward->id, $ward->name, after: ['week' => $week->toDateString()], actor: $by);
            Alert::query()->where('key', "report:{$ward->id}:{$week->toDateString()}")->whereNull('gone_at')->update(['gone_at' => now()]);

            return $report;
        });
    }

    public function read(User $by, WardReport $report, ?string $answer): void
    {
        DB::transaction(function () use ($by, $report, $answer): void {
            $report = WardReport::whereKey($report->id)->lockForUpdate()->with('area')->firstOrFail();
            if ($report->read_at !== null) {
                throw new Wrong("{$report->read_by} read it already.");
            }
            $report->update(['read_by' => $by->name, 'read_at' => now(), 'answer' => $answer]);
            $this->history->record('report.read', 'area', $report->area_id, $report->area->name, after: ['week' => $report->week->toDateString()], actor: $by);
        });
    }

    /**
     * From which day on a ward is asked for its week: the customer switches it on by using it once, so nobody starts with a list of old debts.
     */
    public function since(): string
    {
        $since = $this->settings->get('reports.since');
        if ($since === null) {
            $this->settings->put('reports.since', $since = self::week()->toDateString());
        }

        return $since;
    }

    /** A month or a quarter as it is at its end, with what was brought in that time. */
    public function keep(Area $area, string $every, Carbon $from, Carbon $to): void
    {
        if (DB::table('kept_reports')->where('area_id', $area->id)->where('every', $every)->where('from_on', $from->toDateString())->exists()) {
            return;
        }
        $known = collect(app(Produce::class)->all())->keyBy('key');
        $came = [];
        foreach ($this->parts->cameTo($area->path, $from, $to) as $key => $amount) {
            if (isset($known[$key]) && $amount >= 1) {
                $came[] = ['name' => $known[$key]['name']['en'], 'picture' => $known[$key]['picture'], 'unit' => $known[$key]['unit'], 'amount' => round($amount)];
            }
        }
        usort($came, fn (array $one, array $other): int => $other['amount'] <=> $one['amount']);
        DB::table('kept_reports')->insertOrIgnore([
            'id' => (string) str()->uuid7(), 'area_id' => $area->id, 'area_path' => $area->path, 'every' => $every, 'from_on' => $from->toDateString(), 'to_on' => $to->toDateString(), 'created_at' => now(),
            'page' => json_encode(['area' => ['id' => $area->id, 'name' => $area->name, 'level' => $area->level], ...$this->level->of($area), 'came' => array_slice($came, 0, 12)]),
        ]);
    }

    /** @return array{Carbon, Carbon} The last whole month or quarter */
    public static function period(string $every): array
    {
        $first = Carbon::parse(self::now()->startOfMonth()->toDateString());
        $from = $every === 'quarter' ? $first->copy()->startOfQuarter()->subQuarterNoOverflow() : $first->copy()->subMonthNoOverflow();

        return [$from, ($every === 'quarter' ? $from->copy()->endOfQuarter() : $from->copy()->endOfMonth())->startOfDay()];
    }
}
