<?php

namespace Modules\Partners;

use Modules\Market\Line;
use Modules\Market\Order;

/** How things look for a computer. These names never change inside one version of the address. */
class Shapes
{
    /**
     * @param  Order  $order  With lines, income, buyer.area and place.area
     * @return array<string, mixed>
     */
    public function order(Order $order): array
    {
        return [
            'number' => $order->number, 'your_number' => $order->buyer_ref, 'day' => $order->day->toDateString(), 'state' => ['booked' => 'booked', 'driving' => 'on the way', 'done' => 'delivered', 'gone' => 'cancelled'][$order->state],
            'to' => $order->door()['address'], 'note' => $order->note, 'total_cents' => $order->state === 'done' ? $order->due : $order->cents, 'currency' => 'ZAR', 'bill' => $order->income?->number, 'bill_state' => $order->bill(), 'pay_until' => $order->pay_until?->toDateString(),
            'taken_by' => $order->taken_by, 'taken_at' => $order->done_at?->toIso8601String(),
            'lines' => array_values($order->lines->map(fn (Line $one): array => ['product' => $one->product, 'name' => $one->name, 'grade' => $one->grade, 'cheaper' => $one->off, 'unit' => $one->unit, 'price_cents' => $one->price, 'asked' => $one->asked, 'booked' => $one->amount, 'taken' => $one->got])->all()),
        ];
    }
}
