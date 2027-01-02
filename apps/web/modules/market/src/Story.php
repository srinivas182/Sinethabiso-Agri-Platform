<?php

namespace Modules\Market;

use App\Platform\Field\LotFacts;
use Illuminate\Support\Facades\DB;

/** Where food comes from, for buyers and for who looks after food safety. Wards and numbers of farms, never a name. */
class Story
{
    public function __construct(private readonly LotFacts $facts) {}

    /**
     * @param  list<string>  $numbers
     * @return array<string, array<string, mixed>>
     */
    public function of(array $numbers): array
    {
        if ($numbers === []) {
            return [];
        }
        $slips = [];
        foreach (DB::table('weighings')->whereIn('lot', $numbers)->get(['lot', 'farmer_id', 'weighed_on']) as $one) {
            $slips[$one->lot][] = ['farmer' => $one->farmer_id, 'day' => $one->weighed_on];
        }
        $all = [];
        foreach (Offer::query()->with('area')->whereIn('number', $numbers)->get() as $one) {
            $facts = $this->facts->of(['number' => $one->number, 'product' => $one->product, 'slips' => $slips[$one->number] ?? []]);
            $all[$one->number] = [
                'load' => $one->number, 'food' => $one->name['en'], 'grade' => $one->grade, 'unit' => $one->unit, 'ward' => $one->area->name, 'place' => $one->place, 'farms' => $one->farms, 'weighed' => $one->picked_on->toDateString(), 'good until' => $one->good_until->toDateString(),
                'sprays' => array_values(array_map(fn (array $fact): string => $fact['title'].'. '.$fact['text'], array_filter($facts, fn (array $fact): bool => in_array($fact['key'], ['spray', 'sprays'], true)))),
                'waiting days kept' => ! in_array(false, array_map(fn (array $fact): bool => $fact['key'] !== 'spray' || $fact['ok'], $facts), true), 'stopped' => $one->state === 'stopped' ? (string) $one->why : null,
                // No thermometer is connected. We say so, and do not guess.
                'temperature' => 'not measured',
            ];
        }

        return $all;
    }

    /**
     * One line for each load in each order, for a file.
     *
     * @param  iterable<Order>  $orders  With lines.picks
     * @return \Generator<int, list<string>>
     */
    public function lines(iterable $orders): \Generator
    {
        yield ['Order', 'Your number', 'Brought on', 'Taken by', 'Food', 'Grade', 'Amount', 'Unit', 'Load', 'Ward', 'Farms', 'Weighed on', 'Good until', 'Sprays', 'Waiting days kept', 'Stopped', 'Temperature'];
        foreach ($orders as $order) {
            $story = $this->of(array_values($order->lines->flatMap(fn (Line $one) => $one->picks->pluck('offer'))->unique()->all()));
            foreach ($order->lines as $line) {
                foreach ($line->picks as $pick) {
                    $one = $story[$pick->offer] ?? [];
                    yield array_map(fn (mixed $cell): string => self::cell((string) $cell), [$order->number, $order->buyer_ref, $order->done_at?->toDateString(), $order->taken_by, $line->name, $line->grade, $pick->got ?? $pick->amount, $line->unit, $pick->offer, $one['ward'] ?? '', $one['farms'] ?? '', $one['weighed'] ?? '', $one['good until'] ?? '', implode('; ', $one['sprays'] ?? []), ($one['waiting days kept'] ?? false) ? 'yes' : 'no', $one['stopped'] ?? '', $one['temperature'] ?? '']);
                }
            }
        }
    }

    /** A cell that starts like a formula would run in a spreadsheet. */
    public static function cell(string $text): string
    {
        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'{$text}" : $text;
    }
}
