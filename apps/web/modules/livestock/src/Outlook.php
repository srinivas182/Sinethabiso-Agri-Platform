<?php

namespace Modules\Livestock;

use Illuminate\Support\Carbon;

/** What a flock or a pond gives in the weeks to come, in plain arithmetic. */
class Outlook
{
    /** So many days must be written down before we trust her own hens more than the book. */
    public const ENOUGH_DAYS = 5;

    /** Eggs on a day. Her own hens count more than the book: what they lay now, moved along the curve. */
    public static function eggs(int $number, float $then, float $now, ?float $own = null): float
    {
        return match (true) {
            $own === null => $number * $then,
            $now > 0 => $own * $then / $now,
            default => max($own, $number * $then),
        };
    }

    /** The day when birds for meat or fish are big enough. */
    public static function ready(Kind $kind, Carbon $born): ?Carbon
    {
        return $kind->ready_weeks === null ? null : $born->copy()->addWeeks($kind->ready_weeks);
    }

    /**
     * Each week is named by its Monday. Eggs that nobody may eat because of a medicine are left out.
     *
     * @return array<string, array{float, float}> week => [eggs, birds or fish; kg]
     */
    public static function weeks(Kind $kind, int $number, Carbon $born, Carbon $today, int $ahead, ?float $own = null, ?Carbon $eggsSafe = null, ?Carbon $meatSafe = null): array
    {
        if (! $kind->laysEggs()) {
            $monday = $today->copy()->startOfWeek(Carbon::MONDAY);
            $ready = self::ready($kind, $born)?->max($today);
            if ($ready === null || $number < 1) {
                return [];
            }
            $week = ($meatSafe !== null ? $ready->max($meatSafe) : $ready)->copy()->startOfWeek(Carbon::MONDAY);

            return $monday->diffInWeeks($week) < $ahead ? [$week->toDateString() => [(float) $number, $number * (float) $kind->kg_each]] : [];
        }

        return self::scale(
            self::laying($kind, (int) $born->diffInDays($today), self::mondays($today, $ahead), $today->dayOfWeekIso - 1, $eggsSafe === null ? null : (int) $today->diffInDays($eggsSafe)),
            $number, $kind->lays($born->diffInDays($today) / 7), $own,
        );
    }

    /**
     * The curve of one hen: days that count in each week, and eggs on such a day. In whole days and not in
     * dates, because a ward with a thousand flocks asks this a thousand times.
     *
     * @param  list<string>  $mondays  from this week on
     * @param  int  $age  days old today
     * @param  int|null  $safeIn  days until the eggs are safe
     * @return array<string, array{int, float}>
     */
    public static function laying(Kind $kind, int $age, array $mondays, int $weekday, ?int $safeIn = null): array
    {
        $weeks = [];
        foreach ($mondays as $n => $monday) {
            // Days from today until this Monday. In this week it is behind us.
            $start = $n * 7 - $weekday;
            $days = 7 - (max($start, 0, $safeIn ?? 0) - $start);
            if ($days > 0) {
                $weeks[$monday] = [$days, $kind->lays(($age + $start + 3) / 7)];
            }
        }

        return $weeks;
    }

    /** @return list<string> */
    public static function mondays(Carbon $today, int $ahead): array
    {
        $monday = $today->copy()->startOfWeek(Carbon::MONDAY);

        return array_map(fn (int $n): string => $monday->copy()->addWeeks($n)->toDateString(), range(0, $ahead - 1));
    }

    /**
     * From one hen to the whole flock.
     *
     * @param  array<string, array{int, float}>  $curve
     * @return array<string, array{float, float}>
     */
    public static function scale(array $curve, int $number, float $now, ?float $own): array
    {
        $weeks = [];
        foreach ($curve as $week => [$days, $then]) {
            $eggs = $days * self::eggs($number, $then, $now, $own);
            if ($eggs >= 0.5) {
                $weeks[$week] = [$eggs, 0.0];
            }
        }

        return $weeks;
    }

    /** Many deaths in one week. One dead bird is never an alarm. */
    public static function tooMany(Kind $kind, int $dead, int $alive): bool
    {
        return $dead >= 2 && $dead * 100 > (float) $kind->deaths_limit * ($alive + $dead);
    }
}
