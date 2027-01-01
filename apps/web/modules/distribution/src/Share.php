<?php

namespace Modules\Distribution;

/**
 * Fair shares when there is not enough.
 *
 * Who asked for little gets everything. All others get the same number. Nobody gets more than he asked for, and who
 * asks for more does not take it from the others. So it never helps to write down too much.
 */
class Share
{
    /**
     * @param  array<array-key, int>  $asked  The first one asked first
     * @param  int  $step  Plants go by tens, bags one by one
     * @return array{shares: array<array-key, int>, most: int|null} "most" is the number that the others get, or null when there is enough
     */
    public static function fair(array $asked, int $there, int $step = 10): array
    {
        if (array_sum($asked) <= $there) {
            return ['shares' => $asked, 'most' => null];
        }
        // The highest number that fits, in steps.
        [$low, $high] = [0, intdiv(max([0, ...$asked]), $step) + 1];
        $sum = fn (int $most): int => array_sum(array_map(fn (int $one): int => min($one, $most * $step), $asked));
        while ($high - $low > 1) {
            $middle = intdiv($low + $high, 2);
            $sum($middle) <= $there ? $low = $middle : $high = $middle;
        }
        $most = $low * $step;
        $shares = array_map(fn (int $one): int => min($one, $most), $asked);
        // What is left over is one step more for who asked first.
        $left = $there - array_sum($shares);
        foreach ($asked as $key => $one) {
            $more = min($step, $one - $shares[$key]);
            if ($more > 0 && $more <= $left) {
                $shares[$key] += $more;
                $left -= $more;
            }
        }

        return ['shares' => $shares, 'most' => $most];
    }
}
