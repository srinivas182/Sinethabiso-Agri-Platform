<?php

namespace Modules\Nursery;

use Illuminate\Support\Carbon;

/**
 * What must be done today. Worked out from the batches, so nobody has to plan it, and nothing is forgotten.
 * The phone has the same rules in core/nursery.ts, for a day without network. Both are tested with the same numbers.
 */
class Jobs
{
    /**
     * @param  iterable<array<string, mixed>>  $batches  As in Batch::toPage
     * @param  iterable<array<string, mixed>>  $places  As in Place::toPage
     * @return list<array{kind: string, place: string|null, batch: string|null, step: string|null, late: int}>
     */
    public static function of(iterable $batches, iterable $places, Carbon $day): array
    {
        $today = $day->toDateString();
        $days = fn (string $from): int => (int) Carbon::parse($from)->diffInDays(Carbon::parse($today), false);
        $jobs = $full = [];
        $kinds = [];
        foreach ($places as $one) {
            $kinds[$one['id']] = $one['kind'];
        }
        foreach ($batches as $one) {
            if ($one['state'] === 'planned') {
                if ($one['sow'] <= $today) {
                    $jobs[] = self::job('sow', $one, $days($one['sow']));
                }

                continue;
            }
            if ($one['place'] !== null) {
                $full[$one['place']] = true;
            }
            if ($one['state'] !== 'growing') {
                continue;
            }
            $age = $days($one['sown']);
            $way = $one['way'];
            if ($one['counted'] === null && $age >= $way['sprout_days']) {
                $jobs[] = self::job('count', $one, $age - $way['sprout_days']);
            }
            foreach ($way['steps'] ?? [] as $step) {
                if ($age >= $step['day'] && ! in_array($step['key'], $one['done'], true)) {
                    $jobs[] = self::job('step', $one, $age - $step['day'], $step['key']);
                    // One after the other: nobody looks at a graft that was not made.
                    break;
                }
            }
            $strong = $days($one['ready']) + $way['harden_days'];
            if ($way['harden_days'] > 0 && $strong >= 0 && ! in_array($kinds[$one['place']] ?? 'open', Place::OUTSIDE, true)) {
                $jobs[] = self::job('harden', $one, $strong);
            }
            if (($way['feed_every'] ?? null) !== null && $age >= $way['sprout_days']) {
                $due = $one['fed'] === null ? $age - $way['sprout_days'] : $days($one['fed']) - $way['feed_every'];
                if ($due >= 0) {
                    $jobs[] = self::job('feed', $one, $due);
                }
            }
        }
        $water = [];
        foreach ($places as $one) {
            if (isset($full[$one['id']]) && $one['watered'] !== $today) {
                $water[] = ['kind' => 'water', 'place' => $one['id'], 'batch' => null, 'step' => null, 'late' => $one['watered'] === null ? 0 : max(0, $days($one['watered']) - 1)];
            }
        }
        $order = ['sow' => 0, 'step' => 1, 'count' => 2, 'harden' => 3, 'feed' => 4];
        usort($jobs, fn (array $one, array $other): int => [$order[$one['kind']], -$one['late']] <=> [$order[$other['kind']], -$other['late']]);

        // Water comes first: everything else can wait an hour.
        return [...$water, ...$jobs];
    }

    /**
     * @param  array<string, mixed>  $batch
     * @return array{kind: string, place: string|null, batch: string|null, step: string|null, late: int}
     */
    private static function job(string $kind, array $batch, int $late, ?string $step = null): array
    {
        return ['kind' => $kind, 'place' => $batch['place'], 'batch' => $batch['id'], 'step' => $step, 'late' => $late];
    }
}
