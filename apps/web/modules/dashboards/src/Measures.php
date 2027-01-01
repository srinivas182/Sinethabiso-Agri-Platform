<?php

namespace Modules\Dashboards;

use App\Platform\Settings\Settings;

/**
 * How a ward does, in six parts of a hundred. Never in totals: a large ward would always win, and a small one always lose.
 */
class Measures
{
    /** With fewer farmers one person changes everything, so nobody is judged. */
    public const ENOUGH_FARMERS = 5;

    /** One late job is not a bad province: with fewer cases there is no percentage. */
    public const ENOUGH_CASES = 5;

    /** key => [name, how many, of how many, our goal until the customer sets one, picture, what to do about it] */
    public const ALL = [
        'visits' => ['Visited in 30 days', 'visited', 'farmers', 80, 'house', 'Give the farms that wait longest to somebody.'],
        'help' => ['Helped in two days', 'helped', 'asked_help', 90, 'call', 'Answer the oldest photo first.'],
        'training' => ['Heard a lesson', 'trained', 'farmers', 60, 'star', 'Plan a training day for the lesson that most people need.'],
        'quality' => ['Good food at the scale', 'kg_good', 'kg_all', 90, 'scale', 'Look why food was refused, and choose the lesson for it.'],
        'consent' => ['Asked all four questions', 'asked', 'farmers', 95, 'mic', 'Ask at the next visit.'],
        'jobs' => ['Jobs done in time', 'jobs_in_time', 'jobs_due', 80, 'slip', 'Talk with the team, and give fewer jobs at once.'],
    ];

    /** @return array<string, int> */
    public static function goals(): array
    {
        $own = app(Settings::class)->get('goals', []);

        return array_combine(array_keys(self::ALL), array_map(fn (array $one, string $key): int => (int) ($own[$key] ?? $one[3]), self::ALL, array_keys(self::ALL)));
    }

    /** @return list<array<string, mixed>> */
    public static function forPage(): array
    {
        $goals = self::goals();

        return array_map(fn (array $one, string $key): array => ['key' => $key, 'name' => $one[0], 'goal' => $goals[$key], 'picture' => $one[4], 'tip' => $one[5]], self::ALL, array_keys(self::ALL));
    }

    /**
     * @param  array<string, int|float>  $numbers
     * @return array<string, array{value: int|null, of: int|float, state: string}> Null: there is nothing to measure yet
     */
    public static function of(array $numbers): array
    {
        $all = [];
        $goals = self::goals();
        foreach (self::ALL as $key => [, $part, $whole]) {
            $goal = $goals[$key];
            $of = $numbers[$whole] ?? 0;
            // A module that is off gives no number, and then there is no measure.
            $value = $of >= self::ENOUGH_CASES && isset($numbers[$part]) ? (int) floor(min($numbers[$part], $of) / $of * 100) : null;
            $all[$key] = ['value' => $value, 'of' => $of, 'state' => match (true) {
                $value === null => 'none',
                $value >= $goal => 'good',
                $value >= $goal * 0.75 => 'watch',
                default => 'bad',
            }];
        }

        return $all;
    }

    /**
     * @param  array<string, int|float>  $numbers
     * @return array{string, float} The state, and how near the ward is to all goals, from 0 to 100
     */
    public static function judge(array $numbers): array
    {
        $measures = array_filter(self::of($numbers), fn (array $one): bool => $one['value'] !== null);
        $goals = self::goals();
        $near = array_map(fn (array $one, string $key): float => min(1.0, $one['value'] / $goals[$key]), $measures, array_keys($measures));
        $score = $near === [] ? 0.0 : round(array_sum($near) / count($near) * 100, 1);
        if (($numbers['farmers'] ?? 0) < self::ENOUGH_FARMERS || $near === []) {
            return ['none', $score];
        }
        $bad = count(array_filter($measures, fn (array $one): bool => $one['state'] === 'bad'));

        return [match (true) {
            ($numbers['alarms'] ?? 0) > 0 || $bad >= 2 => 'bad',
            $bad === 1 || $score < 90 => 'watch',
            default => 'good',
        }, $score];
    }

    /**
     * Why a ward has its state: the measures that are furthest from their goal.
     *
     * @param  array<string, int|float>  $numbers
     * @return list<string>
     */
    public static function why(array $numbers): array
    {
        $low = array_filter(self::of($numbers), fn (array $one): bool => in_array($one['state'], ['bad', 'watch'], true));
        $goals = self::goals();
        uksort($low, fn (string $one, string $other): int => $low[$one]['value'] / $goals[$one] <=> $low[$other]['value'] / $goals[$other]);

        return array_keys($low);
    }
}
