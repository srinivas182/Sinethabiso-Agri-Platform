<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\History\History;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Payments\Prices;
use Modules\Weighing\Lot;
use Modules\Weighing\Weighing;

/** What is there. Every kilo belongs to one load, and is promised only once. */
class Stock
{
    /** Alone a market manager makes food cheaper by at most so much. */
    public const OFF = 50;

    public function __construct(private readonly History $history, private readonly Keeps $keeps, private readonly Prices $prices) {}

    /** A load from the scale comes to the market. Part of a kilo is lost on the way, so only whole ones are sold. */
    public function offer(Lot $lot, ?string $place): ?Offer
    {
        $total = (int) floor((float) $lot->net);
        if ($total < 1) {
            return null;
        }
        $picked = Carbon::parse((string) (Weighing::query()->where('lot', $lot->number)->min('weighed_on') ?? today()->toDateString()));
        $offer = Offer::create([
            'number' => $lot->number, 'area_id' => $lot->area_id, 'area_path' => $lot->area_path, 'place' => $place ?? 'At the farm', 'product' => $lot->product, 'name' => $lot->name, 'picture' => $lot->picture, 'unit' => $lot->unit, 'grade' => $lot->grade,
            'total' => $total, 'left' => $total, 'farms' => $lot->farms, 'cost' => $this->prices->on($lot->product, $lot->grade, $picked->toDateString()) ?? 0, 'picked_on' => $picked, 'good_until' => $picked->copy()->addDays($this->keeps->days($lot->product, $lot->picture)), 'by_name' => $lot->by_name,
        ]);
        Sums::add($offer->area_id, $offer->area_path, $offer->product, ['offered' => $total]);

        return $offer;
    }

    public function keepPhoto(Offer $offer, string $path): void
    {
        $old = $offer->photo_path;
        $offer->update(['photo_path' => $path]);
        $old !== null && Storage::delete($old);
    }

    /**
     * Two people who want the last crate come one after the other. Always ask in the same order of products, so that nobody waits for the other.
     *
     * @return list<array{offer: string, amount: int}> What was taken, the oldest food first. It can be less than asked.
     */
    public function take(string $product, string $grade, int $off, int $amount, Carbon $day, string $near): array
    {
        $this->queue($product, $grade);
        $taken = [];
        // First what grows near the buyer. It is fresher, and the car drives less.
        foreach (Offer::query()->where('state', 'open')->where('left', '>', 0)->where('product', $product)->where('grade', $grade)->where('off', $off)->where('good_until', '>=', $day->toDateString())
            ->orderByRaw('area_path LIKE ? DESC, area_path LIKE ? DESC, good_until, number', array_map(fn (string $one): string => $one.'%', $this->around($near)))->cursor() as $one) {
            $some = min($amount, $one->left);
            // The same question again in the change itself. The check in the table is the third guard.
            if (DB::update('UPDATE market_offers SET "left" = "left" - ?, updated_at = now() WHERE number = ? AND "left" >= ?', [$some, $one->number, $some]) === 1) {
                $taken[] = ['offer' => $one->number, 'amount' => $some];
                $amount -= $some;
            }
            if ($amount === 0) {
                break;
            }
        }

        return $taken;
    }

    /** @return array{string, string} The region and the province of a place */
    private function around(string $path): array
    {
        $ids = array_values(array_filter(explode('/', $path)));
        $to = fn (int $n): string => '/'.implode('/', array_slice($ids, 0, $n)).'/';

        return [$to(3), $to(2)];
    }

    /** @param iterable<Pick> $picks */
    public function back(iterable $picks): void
    {
        $sums = [];
        foreach ($picks as $one) {
            $sums[$one->offer] = ($sums[$one->offer] ?? 0) + $one->amount;
        }
        ksort($sums);
        foreach (Offer::query()->whereIn('number', array_keys($sums))->orderBy('product')->orderBy('grade')->get()->unique(fn (Offer $one): string => $one->product.$one->grade) as $one) {
            $this->queue($one->product, $one->grade);
        }
        foreach ($sums as $number => $amount) {
            DB::update('UPDATE market_offers SET "left" = "left" + ?, updated_at = now() WHERE number = ?', [$amount, $number]);
        }
    }

    public function queue(string $product, string $grade): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["market:{$product}:{$grade}"]);
    }

    /**
     * What a buyer can book for a day.
     *
     * @return Collection<int, \stdClass>
     */
    public function there(Carbon $day, ?string $path = null): Collection
    {
        return DB::table('market_offers')->where('state', 'open')->where('left', '>', 0)->where('good_until', '>=', $day->toDateString())->when($path, fn ($query, string $path) => $query->where('area_path', 'like', $path.'%'))
            ->groupBy('product', 'grade', 'off', 'picture', 'unit')
            ->selectRaw("product, grade, off, picture, unit, max(name->>'en') AS called, sum(\"left\") AS amount, sum(farms) AS farms, max(picked_on) AS newest, min(good_until) AS until, (array_agg(number ORDER BY created_at DESC) FILTER (WHERE photo_path IS NOT NULL))[1] AS photo")->orderByRaw("off DESC, max(name->>'en'), grade")->limit(300)->get();
    }

    /** It must be eaten soon: better cheap than thrown away. */
    public function cheaper(User $by, Offer $offer, int $off): void
    {
        DB::transaction(function () use ($by, $offer, $off): void {
            $this->queue($offer->product, $offer->grade);
            $offer = $this->lock($offer);
            $before = $offer->off;
            $offer->update(['off' => $off]);
            $this->history->record('offer.cheaper', 'lot', $offer->number, "{$offer->name['en']}, {$offer->number}", ['off' => $before], ['off' => $off], actor: $by);
        });
    }

    /** What is left is given to people who need it, or thrown away. Both are written down. */
    public function close(?User $by, Offer $offer, string $how, ?string $why): void
    {
        DB::transaction(function () use ($by, $offer, $how, $why): void {
            $this->queue($offer->product, $offer->grade);
            $offer = $this->lock($offer);
            $left = $offer->left;
            $offer->update(['state' => $how, 'left' => 0, 'why' => $why]);
            Sums::add($offer->area_id, $offer->area_path, $offer->product, [$how => $left]);
            $this->history->record("offer.{$how}", 'lot', $offer->number, "{$left} {$offer->unit} {$offer->name['en']}", after: ['left' => $left], reason: $why, actor: $by);
        });
    }

    /** Each night: what is sold out is closed, and what is too old is not sold any more. */
    public function night(): void
    {
        DB::update("UPDATE market_offers SET state = 'sold', updated_at = now() WHERE state = 'open' AND \"left\" = 0 AND good_until < ?", [today()->toDateString()]);
        foreach (Offer::query()->where('state', 'open')->where('left', '>', 0)->where('good_until', '<', today()->toDateString())->lazyById(200, 'number') as $one) {
            $this->close(null, $one, 'thrown', 'Nobody bought it in time');
        }
    }

    /**
     * Something is wrong with this food. Nothing more of it goes out, and we know who has it.
     *
     * @return array{booked: int, had: int} How many orders lose it, and how many buyers have it already
     */
    public function stop(User $by, Offer $offer, string $why): array
    {
        return DB::transaction(function () use ($by, $offer, $why): array {
            $open = Order::query()->whereIn('id', Pick::query()->where('offer', $offer->number)->select('order_id'))->whereIn('state', ['booked', 'driving'])->orderBy('id')->lockForUpdate()->get();
            $this->queue($offer->product, $offer->grade);
            $offer = $this->lock($offer);
            $left = $offer->left;
            $offer->update(['state' => 'stopped', 'left' => 0, 'why' => $why]);
            $lost = 0;
            foreach (Pick::query()->where('offer', $offer->number)->whereIn('order_id', $open->modelKeys())->whereNull('got')->get() as $one) {
                $line = Line::findOrFail($one->line_id);
                $line->update(['amount' => $line->amount - $one->amount, 'why' => 'stopped']);
                $lost += $one->amount;
                $one->delete();
                Order::whereKey($one->order_id)->decrement('cents', $one->amount * $line->price);
            }
            $had = Order::query()->whereIn('id', Pick::query()->where('offer', $offer->number)->select('order_id'))->where('state', 'done')->distinct()->count('buyer_id');
            Sums::add($offer->area_id, $offer->area_path, $offer->product, ['thrown' => $left + $lost]);
            // Who has it hears it, and who waits for it too.
            foreach (Order::query()->whereIn('id', [...$open->modelKeys(), ...Pick::query()->where('offer', $offer->number)->pluck('order_id')])->get() as $one) {
                event(new Moved($one, 'food stopped', ['load' => $offer->number, 'why' => $why]));
            }
            $this->history->record('offer.stopped', 'lot', $offer->number, "{$offer->name['en']}, {$offer->number}", after: ['booked' => $open->count(), 'buyers who have it' => $had], reason: $why, actor: $by);

            return ['booked' => $open->count(), 'had' => $had];
        });
    }

    private function lock(Offer $offer): Offer
    {
        $offer = Offer::query()->whereKey($offer->number)->lockForUpdate()->firstOrFail();
        if ($offer->state !== 'open') {
            throw new Wrong('This is not at the market any more.');
        }

        return $offer;
    }
}
