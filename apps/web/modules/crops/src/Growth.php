<?php

namespace Modules\Crops;

use Illuminate\Support\Carbon;

/** When a planting gives its harvest, and how much. Only arithmetic, so that the phone can do the same. */
class Growth
{
    /**
     * The harvest time that is now or comes next. Null when the crop does not say.
     *
     * @return array{Carbon, Carbon}|null first and last day
     */
    public static function window(Crop $crop, Carbon $planted, Carbon $today): ?array
    {
        if (! $crop->isTree()) {
            if ($crop->days === null) {
                return null;
            }
            $first = $planted->copy()->addDays($crop->days);

            return [$first, $first->copy()->addWeeks(max(1, (int) $crop->weeks))->subDay()];
        }
        $months = $crop->harvest_months;
        if ($months === []) {
            return null;
        }
        // The months may go over the new year: 11, 12, 1. The first is the one whose neighbour before is missing.
        $start = collect($months)->first(fn (int $month) => ! in_array($month === 1 ? 12 : $month - 1, $months, true)) ?? 1;
        foreach ([-1, 0, 1] as $year) {
            $first = Carbon::create($today->year + $year, $start, 1);
            $last = $first->copy()->addMonthsNoOverflow(count($months))->subDay();
            if ($last->gte($today)) {
                return [$first, $last];
            }
        }

        return null;
    }

    /** What the whole harvest time gives, in kg. Null when we do not know how many plants there are. */
    public static function expected(Crop $crop, ?int $plants, int $lost, Carbon $planted, Carbon $first): ?float
    {
        if ($plants === null || $crop->kg_per_plant === null) {
            return null;
        }

        return round($plants * (float) $crop->kg_per_plant * (100 - $lost) / 100 * self::part($crop, $planted, $first), 1);
    }

    /** How much of a full harvest it gives at this age: from 0 to 1. */
    public static function part(Crop $crop, Carbon $planted, Carbon $first): float
    {
        if (! $crop->isTree()) {
            return 1.0;
        }
        // A young tree gives nothing for two years, and then a little more each year.
        $age = (int) $planted->diffInYears($first);
        $full = max(3, (int) $crop->full_after_years);

        return $age < 2 ? 0.0 : min(1.0, ($age - 1) / ($full - 1));
    }

    /**
     * What is still to come, spread over the weeks that are left. Each week is named by its Monday.
     *
     * @return array<string, float>
     */
    public static function weeks(float $left, Carbon $first, Carbon $last, Carbon $today): array
    {
        $from = $first->max($today)->copy()->startOfWeek(Carbon::MONDAY);
        $amount = (int) $from->diffInWeeks($last->copy()->startOfWeek(Carbon::MONDAY)) + 1;
        if ($left <= 0 || $last->lt($today)) {
            return [];
        }
        $weeks = [];
        for ($n = 0; $n < $amount; $n++) {
            $weeks[$from->copy()->addWeeks($n)->toDateString()] = $left / $amount;
        }

        return $weeks;
    }
}
