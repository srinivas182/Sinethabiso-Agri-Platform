<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\History\History;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Weighing\Weighing;

/** Food that nobody buys goes to people who need it, with a car and a signature. */
class Gifts
{
    public function __construct(private readonly Stock $stock, private readonly History $history) {}

    /** Only to somebody in the public register, and a person of the market looked there. */
    public function check(User $by, Buyer $buyer, string $number): void
    {
        DB::transaction(function () use ($by, $buyer, $number): void {
            $buyer->update(['charity' => $number, 'charity_by' => $by->name]);
            $this->history->record('buyer.charity', 'buyer', $buyer->id, $buyer->name, after: ['register' => $number], actor: $by);
        });
    }

    public function give(User $by, Offer $offer, Buyer $charity, Carbon $day): Order
    {
        return DB::transaction(function () use ($by, $offer, $charity, $day): Order {
            if ($charity->charity_by === null || $charity->state !== 'open') {
                throw new Wrong('First look in the public register, and write the number of this charity down.');
            }
            $this->stock->queue($offer->product, $offer->grade);
            $offer = Offer::query()->whereKey($offer->number)->lockForUpdate()->firstOrFail();
            if ($offer->state !== 'open' || $offer->left === 0) {
                throw new Wrong('Nothing of this is left.');
            }
            if ($day->gt($offer->good_until)) {
                throw new Wrong('On that day it is too old to eat. Choose an earlier day.');
            }
            $amount = $offer->left;
            $order = Order::create(['number' => 'B'.Weighing::newNumber($day), 'buyer_id' => $charity->id, 'area_path' => $charity->area_path, 'day' => $day, 'cents' => 0, 'gift' => true, 'by_id' => $by->id, 'by_name' => $by->name]);
            $line = Line::create(['order_id' => $order->id, 'product' => $offer->product, 'name' => $offer->name['en'], 'picture' => $offer->picture, 'unit' => $offer->unit, 'grade' => $offer->grade, 'off' => $offer->off, 'price' => 0, 'asked' => $amount, 'amount' => $amount]);
            Pick::create(['line_id' => $line->id, 'order_id' => $order->id, 'offer' => $offer->number, 'amount' => $amount]);
            $offer->update(['left' => 0]);
            $this->history->record('offer.gift', 'lot', $offer->number, "{$amount} {$offer->unit} {$offer->name['en']}", after: ['to' => $charity->name], actor: $by);
            event(new Moved($order, 'booked'));

            return $order;
        });
    }
}
