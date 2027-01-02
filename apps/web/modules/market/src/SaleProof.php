<?php

namespace Modules\Market;

use App\Platform\Field\PicksByChance;
use App\Platform\Field\Proof;
use Illuminate\Support\Facades\DB;

/** The way of one sale: from the farms to the bank. */
class SaleProof implements Proof
{
    use PicksByChance;

    public function pick(string $path, string $from, string $to, int $n, string $seed): array
    {
        $query = DB::table('market_orders')->whereBetween('day', [$from, $to])->where('area_path', 'like', $path.'%')->where('state', 'done');
        [$total, $ids] = $this->chance($query, 'number', $n, $seed);
        $rows = Order::query()->with('buyer')->whereIn('number', $ids)->get()->keyBy('number');

        return ['total' => $total, 'rows' => array_map(fn (string $id): array => ['id' => $id, 'label' => "{$id}, {$rows[$id]->buyer->name}", 'cents' => $rows[$id]->due], $ids)];
    }

    public function trail(string $id): ?array
    {
        $order = Order::query()->with(['buyer', 'lines.picks.from.area', 'drive.driver', 'income'])->where('number', $id)->first();
        if ($order === null) {
            return null;
        }
        $picks = $order->lines->flatMap(fn (Line $one) => $one->picks);
        $sum = (int) $order->lines->sum(fn (Line $one): int => (int) $one->got * $one->price);
        $less = (int) Claim::query()->where('order_id', $order->id)->where('state', 'agreed')->sum('cents');
        $steps = [];
        foreach ($picks->unique('offer')->take(4) as $one) {
            $steps[] = ['words' => "{$one->from->name['en']} from {$one->from->farms} ".($one->from->farms === 1 ? 'farm' : 'farms')." in {$one->from->area->name}, load {$one->offer}", 'who' => $one->from->by_name, 'at' => $one->from->created_at->toIso8601String(), 'ok' => true];
        }
        $steps[] = ['words' => "Booked by {$order->buyer->name}", 'who' => $order->by_name, 'at' => $order->created_at->toIso8601String(), 'ok' => true];
        $steps[] = ['words' => $order->drive === null ? 'No car yet' : 'Brought by car', 'who' => $order->drive?->driver->name, 'at' => $order->drive?->day->toDateString(), 'ok' => $order->drive !== null];
        $steps[] = ['words' => $order->done_at === null ? 'Not handed over yet' : ($order->proof === 'sign' ? 'Handed over, with a signature' : 'Handed over'), 'who' => $order->taken_by, 'at' => $order->done_at?->toIso8601String(), 'ok' => $order->done_at !== null];
        $paid = $order->income?->state === 'paid';
        $steps[] = ['words' => $order->income === null ? 'No bill' : ($paid ? "The bill {$order->income->number} is paid" : "The bill {$order->income->number} is open"), 'who' => null, 'at' => $order->income?->banked_on?->toDateString(), 'ok' => $paid];
        $same = $order->lines->every(fn (Line $one): bool => (int) $one->got === (int) $one->picks->sum('got'));
        $booked = $order->income_id === null ? 0 : (int) DB::table('bookings')->where('about', 'income')->where('about_id', $order->income_id)->where('debit', 'income.due')->where('credit', 'income.sales')->sum('cents');

        return [
            'title' => "Order {$order->number}", 'text' => "{$order->buyer->name}, {$order->day->isoFormat('D MMMM')}", 'cents' => $order->due, 'href' => "/hq/market/orders/{$order->id}", 'steps' => $steps,
            'checks' => [
                ['ok' => $same, 'words' => $same ? 'Each kilo comes from a known load.' : 'Some kilos come from nowhere.'],
                ['ok' => $sum === $booked, 'words' => $sum === $booked ? 'What was handed over stands in the book.' : 'The book says something else than the hand-over.'],
                ['ok' => $order->done_at !== null && $order->taken_by !== null, 'words' => $order->taken_by !== null ? 'We know who took it.' : 'Nobody wrote down who took it.'],
                ['ok' => $paid, 'words' => $paid ? 'The bank shows the money.' : 'The money did not come yet.'],
                ...($less > 0 ? [['ok' => true, 'words' => 'The buyer paid '.Orders::rand($less).' less, because something was not good.']] : []),
            ],
        ];
    }
}
