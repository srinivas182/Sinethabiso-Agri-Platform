<?php

namespace Modules\Partners;

/** Each call in words, with an example. The page and the file for programs come from here, so they never say different things. */
final class Words
{
    /** @return list<array{string, string, string, string, string, array<string, mixed>|null, array<string, mixed>}> */
    public static function calls(): array
    {
        $line = ['product' => 'crop:01a2...', 'name' => 'Spinach', 'grade' => 'A', 'cheaper' => 0, 'unit' => 'kg', 'price_cents' => 2200, 'asked' => 40, 'booked' => 40, 'taken' => null];
        $order = ['number' => 'B270306-K7QM4-XZPRT', 'your_number' => 'PO-1001', 'day' => '2027-03-08', 'state' => 'booked', 'to' => '12 Market Street', 'note' => null, 'total_cents' => 88000, 'currency' => 'ZAR', 'bill' => null, 'bill_state' => null, 'pay_until' => null, 'taken_by' => null, 'taken_at' => null, 'lines' => [$line]];

        return [
            ['GET', '/me', 'Who am I?', 'Tries the key. Shows what it can do, and your places.', '', null, ['name' => 'Fresh Corner till', 'buyer' => 'Fresh Corner', 'may' => ['stock', 'book'], 'calls_a_minute' => 60, 'places' => []]],
            ['GET', '/stock', 'What is there?', 'All food for one day, with the price. Without a day it is the next possible one. Ask again each minute, not each second.', 'stock', null, ['day' => '2027-03-08', 'currency' => 'ZAR', 'food' => [['product' => 'crop:01a2...', 'name' => 'Spinach', 'grade' => 'A', 'cheaper' => 0, 'unit' => 'kg', 'there' => 162, 'price_cents' => 2200, 'good_until' => '2027-03-10', 'farms' => 3]]]],
            ['GET', '/coming', 'What comes?', 'What grows now, for twelve weeks. It is no promise.', 'stock', null, ['note' => 'What grows now. The weather can change it.', 'food' => [['product' => 'crop:01a2...', 'name' => 'Spinach', 'unit' => 'kg', 'weeks' => [['week' => '2027-03-08', 'about' => 420]]]]]],
            ['POST', '/orders', 'Order', 'Books at once, or says why not. Send a new Idempotency-Key for each order. When the network breaks, send the same again: you never get two orders. With price_cents we say no when the price changed.', 'book', ['day' => '2027-03-08', 'your_number' => 'PO-1001', 'lines' => [['product' => 'crop:01a2...', 'grade' => 'A', 'amount' => 40, 'price_cents' => 2200]]], $order],
            ['GET', '/orders', 'My orders', 'The newest first, 50 at a time. With next you get the following ones: ?cursor=...', 'orders', null, ['orders' => [$order], 'next' => null]],
            ['GET', '/orders/{number}', 'One order', 'Where it is, what was taken and the bill.', 'orders', null, $order],
            ['POST', '/orders/{number}/cancel', 'Cancel', 'Possible until the car leaves.', 'book', null, [...$order, 'state' => 'cancelled']],
            ['GET', '/loads/{number}', 'Where does it come from?', 'The number stands on each crate. Wards, number of farms, sprays and waiting days. Never a name.', 'trace', null, ['load' => 'L270306-G3S4Z-YQDAV', 'food' => 'Spinach', 'grade' => 'A', 'unit' => 'kg', 'ward' => 'Ward 12', 'place' => 'Behind the school', 'farms' => 3, 'weighed' => '2027-03-06', 'good_until' => '2027-03-10', 'sprays' => ['No spray was written down. In the 90 days before the harvest'], 'waiting_days_kept' => true, 'stopped' => null, 'temperature' => 'not measured']],
        ];
    }
}
