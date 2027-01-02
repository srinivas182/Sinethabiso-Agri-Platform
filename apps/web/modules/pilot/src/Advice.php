<?php

namespace Modules\Pilot;

/**
 * Go on, repair or stop? The program only says what the numbers say, and a person decides and writes why.
 * It never says "go on" when something was not measured.
 */
final class Advice
{
    /** Before this nobody can know. New things are always hard, and always interesting. */
    public const LEAST = 4;

    /**
     * @param  array<string, int>  $goals
     * @param  list<array{week: string, numbers: array<string, array{good: int, all: int}>}>  $weeks  The newest first
     * @return array{say: 'early'|'go'|'repair'|'stop', missing: list<string>, unknown: list<string>}
     */
    public static function of(array $goals, array $weeks): array
    {
        $last = array_slice($weeks, 0, 2);
        $missing = $unknown = $far = [];
        foreach ($goals as $key => $goal) {
            $parts = array_map(fn (array $week): ?int => self::part($key, $week['numbers'][$key] ?? null), $last);
            $known = array_values(array_filter($parts, fn (?int $one): bool => $one !== null));
            if (count($known) < 2) {
                $unknown[] = $key;
            } elseif (min($known) < $goal) {
                $missing[] = $key;
            }
            // Two weeks far below, for what people feel and do.
            if (count($known) === 2 && in_array($key, ['used', 'easy'], true) && max($known) < 50) {
                $far[] = $key;
            }
        }
        $say = match (true) {
            count($weeks) < self::LEAST => 'early',
            $far !== [] => 'stop',
            $missing !== [] => 'repair',
            $unknown !== [] => 'early',
            default => 'go',
        };

        return ['say' => $say, 'missing' => $missing, 'unknown' => $unknown];
    }

    /** @param array{good: int, all: int}|null $one Null: too few to be fair */
    public static function part(string $key, ?array $one): ?int
    {
        return $one === null || $one['all'] < (Count::GOALS[$key][2] ?? 1) ? null : (int) floor($one['good'] * 100 / $one['all']);
    }
}
