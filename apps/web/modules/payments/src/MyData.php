<?php

namespace Modules\Payments;

use App\Platform\Privacy\PersonData;
use Illuminate\Support\Facades\DB;

/** What this module knows about a farmer, in plain words, and what goes when the farmer wants to be forgotten. */
class MyData
{
    public static function add(PersonData $data): void
    {
        $data->add('payments', 'Your money', 'money', ['payments', 'pay_ways', 'pay_backs'], [
            ["SELECT 'R ' || to_char(net / 100.0, 'FM999999990.00') AS money, state, number, to_char(made_on, 'FMDD FMMonth YYYY') AS day FROM payments WHERE farmer_id = ? ORDER BY made_on DESC", '{money}, {state}, from {day}. Payment {number}.'],
            ["SELECT kind, last, state, to_char(created_at, 'FMDD FMMonth YYYY') AS day FROM pay_ways WHERE farmer_id = ? ORDER BY created_at DESC", 'Where your money goes: {kind}, ends with {last}, {state}, from {day}.'],
            ["SELECT what, 'R ' || to_char(cents / 100.0, 'FM999999990.00') AS money, 'R ' || to_char(\"left\" / 100.0, 'FM999999990.00') AS rest FROM pay_backs WHERE farmer_id = ? ORDER BY created_at DESC", 'You pay back for {what}: {money}. Still open: {rest}.'],
        ], function (string $id): void {
            foreach (PayWay::query()->where('farmer_id', $id)->get() as $way) {
                $way->update(['details' => ['number' => '', 'holder' => ''], 'last' => '0000', 'hash' => str_repeat('0', 64), 'state' => 'old']);
            }
            DB::table('pay_backs')->where('farmer_id', $id)->update(['sign' => null]);
            DB::table('payments')->where('farmer_id', $id)->update(['asked' => null, 'answer' => null]);
        }, 'Your bank details and your signature', 'What was paid and when', 'The law on accounts asks for it', 7);
        $data->waits('payments', function (string $id): ?string {
            $money = app(Money::class)->of([$id])[$id] ?? null;

            return match (true) {
                ($money['owed'] ?? 0) > 0, DB::table('payments')->where('farmer_id', $id)->whereNotIn('state', ['paid', 'failed', 'stopped'])->exists() => 'We still owe this farmer money. Pay it first.',
                DB::table('pay_backs')->where('farmer_id', $id)->where('state', 'agreed')->where('left', '>', 0)->exists() => 'The farmer still pays something back. Settle it first.',
                default => null,
            };
        });
    }
}
