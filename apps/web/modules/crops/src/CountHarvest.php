<?php

namespace Modules\Crops;

use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Counts the harvest that comes in one ward, by crop and week, or sends every ward its own small job. */
class CountHarvest implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    private const WEEKS_AHEAD = 26;

    public int $uniqueFor = 600;

    public function __construct(private readonly ?string $ward = null) {}

    public function uniqueId(): string
    {
        return $this->ward ?? 'all';
    }

    public function handle(ModuleManager $modules): void
    {
        if (! $modules->isOn('crops')) {
            return;
        }
        if ($this->ward === null) {
            Area::query()->where('level', 'ward')->whereNull('closed_at')->select('id')->lazyById(500)->each(fn (Area $one) => self::dispatch($one->id));

            return;
        }
        $ward = Area::find($this->ward);
        if ($ward !== null) {
            $this->count($ward);
        }
    }

    public function count(Area $ward): void
    {
        $crops = Crop::query()->open()->get()->keyBy('id');
        $today = today();
        $end = $today->copy()->addWeeks(self::WEEKS_AHEAD)->toDateString();
        $sum = [];
        // What was planted on the same day comes in the same weeks, so the dates are worked out once.
        $known = [];
        Planting::query()->where('area_path', 'like', $ward->path.'%')->whereNull('ended_on')->whereIn('crop_id', $crops->keys())->whereNotNull('plants')
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('farmers')->whereColumn('farmers.id', 'plantings.farmer_id')->whereNull('left_at'))
            ->select(['id', 'farmer_id', 'crop_id', 'planted_on', 'plants', 'lost', 'season_kg', 'season_from'])->toBase()->cursor()
            ->each(function (object $one) use ($crops, $today, $end, &$sum, &$known): void {
                $crop = $crops[$one->crop_id];
                $same = $known[$one->crop_id.$one->planted_on] ??= $this->dates($crop, Carbon::parse($one->planted_on), $today);
                if ($same === null || $crop->kg_per_plant === null) {
                    return;
                }
                [$from, $part, $weeks] = $same;
                $whole = round($one->plants * (float) $crop->kg_per_plant * (100 - $one->lost) / 100 * $part, 1);
                $left = $whole - (! $crop->isTree() || $one->season_from === $from ? (float) $one->season_kg : 0.0);
                if ($left <= 0) {
                    return;
                }
                foreach ($weeks as $week => $share) {
                    if ($week <= $end) {
                        $sum[$one->crop_id][$week]['kg'] = ($sum[$one->crop_id][$week]['kg'] ?? 0) + $left * $share;
                        $sum[$one->crop_id][$week]['farmers'][$one->farmer_id] = true;
                    }
                }
            });
        $rows = [];
        foreach ($sum as $crop => $weeks) {
            foreach ($weeks as $week => $one) {
                $rows[] = ['area_id' => $ward->id, 'area_path' => $ward->path, 'crop_id' => $crop, 'week' => $week, 'kg' => round($one['kg'], 1), 'farmers' => count($one['farmers'])];
            }
        }
        DB::transaction(function () use ($ward, $rows): void {
            DB::table('ward_harvest')->where('area_id', $ward->id)->delete();
            DB::table('ward_harvest')->insertOrIgnore($rows);
        });
    }

    /** @return array{string, float, array<string, float>}|null First day, part of a full harvest, and the share of each week */
    private function dates(Crop $crop, Carbon $planted, Carbon $today): ?array
    {
        $window = Growth::window($crop, $planted, $today);

        return $window === null ? null : [$window[0]->toDateString(), Growth::part($crop, $planted, $window[0]), Growth::weeks(1.0, $window[0], $window[1], $today)];
    }
}
