<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use App\Platform\People\People;
use Illuminate\Support\Facades\DB;

/** Who buys, and how much somebody may owe us. */
class Buyers
{
    public function __construct(private readonly History $history, private readonly Access $access, private readonly People $people) {}

    public function of(User $person): ?Buyer
    {
        return Buyer::query()->whereHas('people', fn ($query) => $query->whereKey($person->id))->with('area')->first();
    }

    /**
     * @param  array{name: string, kind: string, person: string, phone: string|null, email: string|null, address: string, days: int}  $data
     * @return array{Buyer, string} The link works once, for the person who buys
     */
    public function open(User $by, Area $area, array $data, int $limit): array
    {
        return DB::transaction(function () use ($by, $area, $data, $limit): array {
            $person = User::create(['name' => trim($data['person']), 'phone' => $data['phone'], 'email' => $data['email']]);
            Assignment::create(['user_id' => $person->id, 'role' => 'buyer', 'area_id' => Area::nation()->id, 'made_by' => $by->id]);
            $buyer = Buyer::create(['name' => trim($data['name']), 'kind' => $data['kind'], 'phone' => $data['phone'], 'address' => trim($data['address']), 'area_id' => $area->id, 'area_path' => $area->path, 'days' => $data['days'], 'by_name' => $by->name]);
            $buyer->people()->attach($person->id);
            $this->history->record('buyer.added', 'buyer', $buyer->id, $buyer->name, after: ['kind' => $data['kind'], 'person' => $person->name], actor: $by);
            if ($limit > 0) {
                $this->askLimit($by, $buyer, $limit);
            }

            return [$buyer, $this->people->invite($person)];
        });
    }

    public function askLimit(User $by, Buyer $buyer, int $cents): void
    {
        DB::transaction(function () use ($by, $buyer, $cents): void {
            $buyer = Buyer::whereKey($buyer->id)->lockForUpdate()->firstOrFail();
            $less = $cents < $buyer->limit_cents;
            // Less risk needs nobody. More risk needs a second person.
            $buyer->update($less ? ['limit_cents' => $cents, 'limit_by' => $by->name, 'asks_cents' => null] : ['asks_cents' => $cents, 'asks_by_id' => $by->id, 'asks_by' => $by->name, 'asks_at' => now()]);
            $this->history->record($less ? 'buyer.limit' : 'buyer.limit-asked', 'buyer', $buyer->id, $buyer->name, ['rand' => $buyer->limit_cents / 100], ['rand' => $cents / 100], actor: $by);
        });
    }

    public function decideLimit(User $by, Buyer $buyer, bool $yes, ?string $why): void
    {
        DB::transaction(function () use ($by, $buyer, $yes, $why): void {
            $buyer = Buyer::whereKey($buyer->id)->lockForUpdate()->firstOrFail();
            if ($buyer->asks_cents === null) {
                throw new Wrong('Somebody decided already.');
            }
            if ($this->access->sameSide($by, $buyer->asks_by_id, 'payments.approve')) {
                throw new Wrong('You asked for this. Another person agrees to it.');
            }
            $before = $buyer->limit_cents;
            $asked = $buyer->asks_cents;
            $buyer->update([...($yes ? ['limit_cents' => $asked, 'limit_by' => $this->access->signature($by, 'payments.approve')] : []), 'asks_cents' => null, 'asks_by_id' => null, 'asks_by' => null, 'asks_at' => null]);
            $this->history->record($yes ? 'buyer.limit' : 'buyer.limit-refused', 'buyer', $buyer->id, $buyer->name, ['rand' => $before / 100], ['rand' => $asked / 100], $why, $by);
        });
    }

    public function stop(User $by, Buyer $buyer, bool $stop, ?string $why): void
    {
        DB::transaction(function () use ($by, $buyer, $stop, $why): void {
            $buyer->update(['state' => $stop ? 'stopped' : 'open']);
            $this->history->record($stop ? 'buyer.stopped' : 'buyer.opened', 'buyer', $buyer->id, $buyer->name, reason: $why, actor: $by);
        });
    }

    /** What is booked and what is not paid yet. */
    public function owes(Buyer $buyer): int
    {
        return (int) DB::table('market_orders')->leftJoin('incomes', 'incomes.id', '=', 'market_orders.income_id')->where('buyer_id', $buyer->id)
            ->where(fn ($query) => $query->whereIn('market_orders.state', ['booked', 'driving'])->orWhere(fn ($bill) => $bill->where('incomes.state', 'open')->whereNull('market_orders.paid_at')))->sum(DB::raw("CASE WHEN market_orders.state = 'done' THEN incomes.cents ELSE market_orders.cents END"));
    }

    public function free(Buyer $buyer): int
    {
        return $buyer->limit_cents + $buyer->credit_cents - $this->owes($buyer);
    }
}
