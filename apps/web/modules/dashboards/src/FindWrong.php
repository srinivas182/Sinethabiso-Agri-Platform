<?php

namespace Modules\Dashboards;

use App\Platform\People\Area;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What is wrong in the wards and above them, read from the kept counts. Nothing here reads a farmer. */
class FindWrong
{
    /** So many days without a word from a ward. */
    public const QUIET = 7;

    /** So many points worse than four weeks ago. */
    public const DROP = 15;

    public function __construct(private readonly Level $level) {}

    /** @return iterable<array<string, mixed>> */
    public function all(): iterable
    {
        $before = DB::table('ward_weeks')->where('week', today()->startOfWeek(Carbon::MONDAY)->subWeeks(4)->toDateString())->pluck('score', 'area_id');
        foreach (DB::table('ward_state')->join('areas', 'areas.id', '=', 'ward_state.area_id')->whereNull('areas.closed_at')->orderBy('areas.id')->select(['areas.id', 'areas.name', 'state', 'score', 'numbers'])->lazy(500) as $one) {
            $numbers = json_decode($one->numbers, true);
            $base = ['area' => $one->id, 'href' => "/hq/wards/{$one->id}"];
            if (($numbers['alarms'] ?? 0) > 0) {
                yield [...$base, 'key' => "animals:{$one->id}", 'kind' => 'animals', 'tone' => 'bad', 'picture' => 'gone', 'title' => "Many animals die in {$one->name}.", 'text' => 'Ask if a vet is there'];
            }
            if (($numbers['farmers'] ?? 0) < Measures::ENOUGH_FARMERS) {
                continue;
            }
            if (($numbers['quiet'] ?? 0) >= self::QUIET) {
                yield [...$base, 'key' => "quiet:{$one->id}", 'kind' => 'quiet', 'tone' => 'bad', 'picture' => 'mic', 'title' => "Nobody wrote anything down in {$one->name} for {$numbers['quiet']} days.", 'text' => 'Call the ward. Maybe a phone is broken'];
            } elseif (isset($before[$one->id]) && $before[$one->id] - $one->score >= self::DROP) {
                yield [...$base, 'key' => "drop:{$one->id}", 'kind' => 'goals', 'tone' => 'wait', 'picture' => 'unsure', 'title' => "{$one->name} does worse than 4 weeks ago.", 'text' => self::why($numbers)];
            } elseif (Measures::judge([...$numbers, 'alarms' => 0])[0] === 'bad') {
                yield [...$base, 'key' => "goals:{$one->id}", 'kind' => 'goals', 'tone' => 'wait', 'picture' => 'unsure', 'title' => "{$one->name} misses its goals.", 'text' => self::why($numbers)];
            }
        }
        foreach ([1, 2] as $depth) {
            $bad = array_filter($this->level->everywhere($depth), fn (array $one): bool => $this->level->judge($one) === 'bad');
            foreach (DB::table('areas')->whereIn('id', array_keys($bad))->whereNull('closed_at')->get(['id', 'name']) as $one) {
                yield ['key' => "goals:{$one->id}", 'kind' => 'goals', 'area' => $one->id, 'tone' => 'wait', 'picture' => 'unsure', 'title' => "{$one->name} misses its goals.", 'text' => self::why($bad[$one->id]), 'href' => "/hq/today/{$one->id}"];
            }
        }
        foreach (Area::query()->whereIn('id', Plan::query()->where('from_on', '<=', today())->where('to_on', '>=', today())->select('area_id'))->whereNull('closed_at')->limit(2000)->get() as $area) {
            foreach ($this->level->latePlans($area) as $plan) {
                yield ['key' => "plan:{$plan['id']}", 'kind' => 'plan', 'area' => $area->id, 'tone' => 'bad', 'picture' => $plan['picture'], 'title' => "{$plan['name']} in {$area->name} will reach {$plan['part']}% of the plan.", 'text' => 'Plant more, or move food in time', 'href' => $area->level === 'ward' ? "/hq/wards/{$area->id}" : "/hq/today/{$area->id}"];
            }
        }
    }

    /** @param array<string, int|float> $numbers */
    private static function why(array $numbers): string
    {
        $first = Measures::why($numbers)[0] ?? null;

        return $first === null ? 'Look what changed' : Measures::ALL[$first][0].': '.Measures::of($numbers)[$first]['value'].'%, the goal is '.Measures::goals()[$first].'%';
    }
}
