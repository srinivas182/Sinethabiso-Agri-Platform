<?php

namespace Modules\Messages;

use Illuminate\Support\Carbon;

/**
 * When a phone may ring. South Africa: weekdays from 8 to 20, Saturday from 9 to 13, never on a Sunday or a public holiday.
 * These are the hours of the law for advertising. Advice is no advertising, and we keep them all the same: a phone at night helps nobody.
 */
class Hours
{
    public function open(Carbon $at): bool
    {
        $there = $at->copy()->setTimezone((string) config('tshala.zone'));
        if ($there->isSunday() || $this->holiday($there)) {
            return false;
        }
        [$from, $to] = $there->isSaturday() ? [9, 13] : [8, 20];

        return $there->hour >= $from && $there->hour < $to;
    }

    /** This moment when it is open, or else the next time that it opens. */
    public function next(Carbon $at): Carbon
    {
        $there = $at->copy()->setTimezone((string) config('tshala.zone'));
        // More than two weeks of closed days in a row do not exist.
        for ($n = 0; $n < 16 && ! $this->open($there); $n++) {
            $opens = $there->copy()->setTime($there->isSaturday() ? 9 : 8, 0);
            $there = $opens->greaterThan($there) && $this->open($opens) ? $opens : $there->copy()->addDay()->startOfDay();
        }

        return $there->setTimezone('UTC');
    }

    public function holiday(Carbon $day): bool
    {
        $same = fn (Carbon $one): bool => $one->format('m-d') === $day->format('m-d');
        $easter = $this->easter($day->year);
        if ($same($easter->copy()->subDays(2)) || $same($easter->copy()->addDay())) {
            return true;
        }
        $fixed = ['01-01', '03-21', '04-27', '05-01', '06-16', '08-09', '09-24', '12-16', '12-25', '12-26'];

        return in_array($day->format('m-d'), $fixed, true)
            // When it falls on a Sunday, the Monday after it is free.
            || ($day->isMonday() && in_array($day->copy()->subDay()->format('m-d'), $fixed, true));
    }

    private function easter(int $year): Carbon
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $e = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $d - $c % 4) % 7;
        $f = $d + $e - 7 * intdiv($a + 11 * $d + 22 * $e, 451) + 114;

        return Carbon::createStrict($year, intdiv($f, 31), $f % 31 + 1);
    }
}
