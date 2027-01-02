<?php

namespace Modules\Dashboards;

use App\Platform\Field\Numbers;
use App\Platform\People\Area;

/** The numbers of the wards, for somebody who asks in plain words. Each is a kept count, so a nation is as quick as a ward. */
class AskedNumbers
{
    /** key => [name, words that ask for it, part of the counts, sentence, picture] */
    private const COUNTS = [
        'farmers' => ['Farmers', 'farmers farmer registered people', 'farmers', '{n} farmers are in {area}.', 'plot'],
        'new' => ['New farmers this week', 'new joined added', 'new_week', '{n} farmers joined in {area} in the last seven days.', 'seed'],
        'officers' => ['Field officers', 'officers officer staff', 'officers', '{n} field officers work in {area}.', 'boots'],
        'kg' => ['Kilos this week', 'kilos kilo kg weight weighed harvest brought food', 'kg_week', '{n} kg were weighed in {area} in the last seven days.', 'scale'],
        'eggs' => ['Eggs this week', 'eggs egg laid', 'eggs_week', 'About {n} eggs come from {area} this week.', 'egg'],
        'ready' => ['Ready to harvest', 'ready ripe soon', 'harvest_week', 'About {n} kg are ready to pick in {area} this week.', 'crate'],
        'alarms' => ['Alarms', 'alarm alarms outbreak sick animals', 'alarm_wards', '{n} wards in {area} have an alarm about animals.', 'call'],
    ];

    /** The measures of a hundred: key => words that ask for it */
    private const PARTS = ['visits' => 'visits visited visit', 'help' => 'help helped answered photos', 'training' => 'training trained lesson lessons', 'quality' => 'quality good grade', 'consent' => 'consent asked permission', 'jobs' => 'jobs job tasks task'];

    public static function add(Numbers $numbers): void
    {
        $level = fn (): Level => app(Level::class);
        $href = fn (Area $area): string => $area->level === 'ward' ? "/hq/wards/{$area->id}" : "/hq/today/{$area->id}";
        foreach (self::COUNTS as $key => [$name, $words, $part, $sentence, $picture]) {
            $numbers->add('dashboards', $key, $name, $words, 'reports.see', $picture, function (Area $area) use ($level, $href, $part, $sentence): ?array {
                $n = $level()->numbers($area)[$part] ?? null;
                $shown = $n === null ? '' : number_format((float) $n, 0, '.', ' ');

                return $n === null ? null : ['value' => $shown, 'text' => strtr($sentence, ['{n}' => $shown, '{area}' => $area->name]), 'href' => $href($area)];
            });
        }
        foreach (self::PARTS as $key => $words) {
            [$name, , , , $picture] = Measures::ALL[$key];
            $numbers->add('dashboards', $key, $name, $words, 'reports.see', $picture, function (Area $area) use ($level, $href, $key, $name): ?array {
                $one = Measures::of($level()->numbers($area))[$key];
                $goal = Measures::goals()[$key];

                return $one['value'] === null ? null : ['value' => "{$one['value']}%", 'text' => "{$name}: {$one['value']} of 100 in {$area->name}. The goal is {$goal}.", 'href' => $href($area), 'tone' => $one['state']];
            });
        }
        $numbers->add('dashboards', 'worst', 'Who needs help first', 'worst behind problem trouble need help first attention red', 'reports.see', 'call', function (Area $area) use ($level, $href): array {
            $bad = $level()->needHelp($area);
            $names = implode(', ', array_slice(array_column($bad, 'name'), 0, 3));

            return match (true) {
                $area->level === 'ward' => ['value' => '', 'text' => "Look at the page of {$area->name}.", 'href' => $href($area)],
                $bad === [] => ['value' => '0', 'text' => "No area in {$area->name} is red.", 'href' => $href($area), 'tone' => 'good'],
                default => ['value' => (string) count($bad), 'text' => count($bad) === 1 ? "{$names} needs help first." : "These need help first: {$names}.", 'href' => $href($area), 'tone' => 'bad'],
            };
        });
    }
}
