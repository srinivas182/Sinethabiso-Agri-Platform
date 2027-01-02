<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\Field\Produce;
use App\Platform\Field\WardParts;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Distribution\Share;
use Modules\Weighing\Weighing;

/**
 * Food for months ahead. The buyer says what, the market says the price, a second person agrees, and then the buyer says yes.
 * Nobody promises more than what grows without seeing it.
 */
class Contracts
{
    /** So many weeks ahead we know what grows. */
    public const WEEKS = 26;

    public function __construct(private readonly Orders $orders, private readonly Produce $produce, private readonly WardParts $wards, private readonly History $history, private readonly Access $access) {}

    /** @param array{product: string, grade: string, amount: int, weekday: int, from: string, to: string, note?: string|null, place?: string|null} $data */
    public function want(User $by, Buyer $buyer, array $data): Contract
    {
        $known = $this->produce->find($data['product']) ?? throw new Wrong('This is not on the list any more. Choose again.');
        if ($buyer->state !== 'open') {
            throw new Wrong('You cannot order now. Call us.');
        }
        if (($data['place'] ?? null) !== null && ! $buyer->places()->whereKey($data['place'])->exists()) {
            throw new Wrong('Choose where the car must go.');
        }

        return DB::transaction(function () use ($by, $buyer, $data, $known): Contract {
            $one = Contract::create(['number' => 'K'.Weighing::newNumber(today()), 'buyer_id' => $buyer->id, 'place_id' => $data['place'] ?? null, 'product' => $data['product'], 'grade' => $data['grade'], 'amount' => $data['amount'], 'weekday' => $data['weekday'], 'from_on' => $data['from'], 'to_on' => $data['to'], 'note' => $data['note'] ?? null, 'by_name' => $by->name]);
            if ($one->times() < 2) {
                throw new Wrong('A contract is for two weeks or more. For one time, order in the shop.');
            }
            $this->history->record('contract.wanted', 'contract', $one->id, "{$one->number}, {$buyer->name}", after: ['what' => $known['name']['en'], 'each week' => $one->amount, 'from' => $data['from'], 'to' => $data['to']], actor: $by);

            return $one;
        });
    }

    /** The market writes the price. It counts only when a second person agrees and the buyer says yes. */
    public function price(User $by, Contract $contract, int $cents): void
    {
        $this->move($contract, ['wanted', 'asks', 'offered'], function (Contract $one) use ($by, $cents): void {
            $one->update(['cents' => $cents, 'state' => 'asks', 'set_by_id' => $by->id, 'set_by' => $by->name, 'set_at' => now(), 'agreed_by' => null, 'why' => null]);
            $this->history->record('contract.priced', 'contract', $one->id, $this->called($one), after: ['rand for one' => $cents / 100], actor: $by);
        });
    }

    public function decide(User $by, Contract $contract, bool $yes, ?string $why): void
    {
        $this->move($contract, ['asks'], function (Contract $one) use ($by, $yes, $why): void {
            if ($this->access->sameSide($by, $one->set_by_id, 'payments.approve')) {
                throw new Wrong('You wrote this price. Another person must agree.');
            }
            $one->update($yes ? ['state' => 'offered', 'agreed_by' => $this->access->signature($by, 'payments.approve')] : ['state' => 'wanted', 'why' => $why]);
            $this->history->record($yes ? 'contract.offered' : 'contract.refused', 'contract', $one->id, $this->called($one), reason: $why, actor: $by);
        });
    }

    /** The buyer has the last word. */
    public function answer(User $by, Contract $contract, bool $yes): void
    {
        $this->move($contract, ['offered'], function (Contract $one) use ($by, $yes): void {
            $one->update(['state' => $yes ? 'agreed' : 'refused', 'buyer_by' => $by->name, 'buyer_at' => now()]);
            if ($yes) {
                $this->share($one);
            }
            $this->history->record($yes ? 'contract.agreed' : 'contract.declined', 'contract', $one->id, $this->called($one), actor: $by);
        });
    }

    public function end(User $by, Contract $contract, string $why): void
    {
        $this->move($contract, ['wanted', 'asks', 'offered', 'agreed'], function (Contract $one) use ($by, $why): void {
            $one->update(['state' => $one->state === 'agreed' ? 'ended' : 'refused', 'why' => $why]);
            $this->history->record('contract.ended', 'contract', $one->id, $this->called($one), reason: $why, actor: $by);
        });
    }

    /**
     * What grows, and what is promised already, week by week.
     *
     * @return list<array{week: string, comes: int, promised: int}>
     */
    public function outlook(string $product, Carbon $from, Carbon $to, ?Contract $without = null, string $path = ''): array
    {
        $comes = $this->comes($path === '' ? Area::nation()->path : $path)[$product] ?? [];
        $promised = $this->promised($from, $to, $product, $without)[$product] ?? [];
        $weeks = [];
        for ($week = $from->copy()->startOfWeek(); $week->lte($to); $week->addWeek()) {
            $weeks[] = ['week' => $week->toDateString(), 'comes' => (int) ($comes[$week->toDateString()] ?? 0), 'promised' => $promised[$week->toDateString()] ?? 0];
        }

        return $weeks;
    }

    /**
     * The first week from the one after next in which we promised more than what grows.
     *
     * @return array{week: string, day: string, name: string, unit: string, missing: int}|null
     */
    public function short(): ?array
    {
        $first = null;
        $comes = $this->comes(Area::nation()->path);
        foreach ($this->promised(today()->addWeeks(2), today()->addWeeks(10)) as $product => $weeks) {
            foreach ($weeks as $week => $amount) {
                $missing = $amount - (int) ($comes[$product][$week] ?? 0);
                if ($missing > 0 && ($first === null || $week < $first['week'])) {
                    $known = $this->produce->find($product);
                    $first = ['week' => $week, 'day' => Carbon::parse($week)->isoFormat('D MMMM'), 'name' => strtolower($known['name']['en'] ?? 'food'), 'unit' => $known['unit'] ?? 'kg', 'missing' => $missing];
                }
            }
        }

        return $first;
    }

    /**
     * Added up by the database, because there can be thousands of contracts.
     *
     * @return array<string, array<string, int>> Product => week => amount
     */
    private function promised(Carbon $from, Carbon $to, ?string $product = null, ?Contract $without = null): array
    {
        $all = [];
        foreach (DB::select("SELECT c.product, w.week::date AS week, sum(c.amount) AS n FROM generate_series(?::date, ?::date, interval '7 days') AS w(week)
            JOIN market_contracts c ON c.state = 'agreed' AND (w.week::date + c.weekday - 1) BETWEEN c.from_on AND c.to_on
            WHERE (?::text IS NULL OR c.product = ?) AND (?::uuid IS NULL OR c.id <> ?::uuid) GROUP BY c.product, w.week",
            [$from->copy()->startOfWeek()->toDateString(), $to->toDateString(), $product, $product, $without?->id, $without?->id]) as $one) {
            $all[$one->product][$one->week] = (int) $one->n;
        }

        return $all;
    }

    /** @return array<string, array<string, float>> */
    private function comes(string $path): array
    {
        return Cache::remember('market.comes:'.md5($path), 900, fn (): array => $this->wards->comesTo($path, today()->addWeeks(self::WEEKS)));
    }

    /** Who brings how much: each region as much as its part of what grows. Written down, so that nobody can say later it was less. */
    private function share(Contract $one): void
    {
        $sums = [];
        foreach (Area::query()->where('level', 'region')->whereNull('closed_at')->orderBy('path')->limit(300)->get() as $area) {
            $kg = array_sum(array_filter($this->wards->comesTo($area->path, $one->to_on)[$one->product] ?? [], fn (string $week): bool => $week >= $one->from_on->copy()->startOfWeek()->toDateString(), ARRAY_FILTER_USE_KEY));
            if ($kg > 0) {
                $sums[$area->id] = [$area->path, $kg];
            }
        }
        $all = array_sum(array_column($sums, 1));
        foreach ($sums as $id => [$path, $kg]) {
            $amount = (int) round($one->amount * $kg / $all);
            if ($amount > 0) {
                DB::table('contract_parts')->insert(['contract_id' => $one->id, 'area_id' => $id, 'area_path' => $path, 'amount' => $amount]);
            }
        }
    }

    /**
     * Each early morning, before everything else that comes each week. Too little is shared, like there.
     *
     * @return int How many orders were made
     */
    public function orders(?Carbon $day = null): int
    {
        $day ??= today()->addDays(Orders::EARLY);
        $all = Contract::query()->where('state', 'agreed')->where('weekday', $day->dayOfWeekIso)->where('from_on', '<=', $day->toDateString())->where('to_on', '>=', $day->toDateString())
            ->where(fn ($query) => $query->whereNull('last_on')->orWhere('last_on', '<', $day->toDateString()))->with(['buyer', 'place'])->orderBy('created_at')->orderBy('id')->get();
        $gets = [];
        foreach ($all->groupBy(fn (Contract $one): string => "{$one->product}|{$one->grade}") as $key => $some) {
            [$product, $grade] = explode('|', (string) $key);
            $there = (int) Offer::query()->where('state', 'open')->where('product', $product)->where('grade', $grade)->where('off', 0)->where('good_until', '>=', $day->toDateString())->sum('left');
            $gets += Share::fair($some->mapWithKeys(fn (Contract $one): array => [$one->id => $one->amount])->all(), $there, 5)['shares'];
        }
        $made = 0;
        foreach ($all->groupBy(fn (Contract $one): string => "{$one->buyer_id}|{$one->place_id}") as $mine) {
            $first = $mine->firstOrFail();
            $wants = array_values($mine->filter(fn (Contract $one): bool => $gets[$one->id] > 0)->map(fn (Contract $one): array => ['product' => $one->product, 'grade' => $one->grade, 'amount' => $gets[$one->id], 'contract' => $one->id, 'fixed' => (int) $one->cents])->all());
            $said = null;
            try {
                $made += $wants !== [] && $this->orders->book(null, $first->buyer, $wants, $day, less: true, place: $first->place) !== null ? 1 : 0;
            } catch (Wrong $wrong) {
                Log::info('No order for a contract', ['contract' => $first->id, 'why' => $wrong->getMessage()]);
                $said = $wrong->getMessage();
            }
            foreach ($mine as $one) {
                $one->update(['last_on' => $day, 'said' => $said ?? ($gets[$one->id] < $one->amount ? "Only {$gets[$one->id]} of {$one->amount} for ".$day->isoFormat('D MMMM') : null)]);
            }
        }

        return $made;
    }

    /**
     * What each region brought for one contract.
     *
     * @return array<string, int> Path of the region => amount
     */
    public function broughtFrom(Contract $one): array
    {
        // The path of a region is three ids long: nation, province, region.
        return DB::table('market_lines')->join('market_picks', 'market_picks.line_id', '=', 'market_lines.id')->join('market_offers', 'market_offers.number', '=', 'market_picks.offer')->where('contract_id', $one->id)
            ->groupByRaw('left(market_offers.area_path, 112)')->selectRaw('left(market_offers.area_path, 112) AS path, sum(market_picks.got) AS n')->pluck('n', 'path')->map(fn (mixed $n): int => (int) $n)->all();
    }

    /**
     * What was brought for some contracts.
     *
     * @param  list<string>  $ids
     * @return array<string, int>
     */
    public function brought(array $ids): array
    {
        return DB::table('market_lines')->join('market_orders', 'market_orders.id', '=', 'market_lines.order_id')->whereIn('contract_id', $ids)->where('market_orders.state', 'done')->groupBy('contract_id')->selectRaw('contract_id, sum(got) AS n')->pluck('n', 'contract_id')->map(fn (mixed $n): int => (int) $n)->all();
    }

    /**
     * @param  list<string>  $from
     * @param  \Closure(Contract): void  $do
     */
    private function move(Contract $contract, array $from, \Closure $do): void
    {
        DB::transaction(function () use ($contract, $from, $do): void {
            $one = Contract::query()->whereKey($contract->id)->lockForUpdate()->firstOrFail();
            if (! in_array($one->state, $from, true)) {
                throw new Wrong('Somebody changed this contract just now. Look again.');
            }
            $do($one);
        });
    }

    private function called(Contract $one): string
    {
        return "{$one->number}, {$one->buyer->name}";
    }
}
