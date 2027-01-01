<?php

namespace Modules\Budgets;

use App\Models\User;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Support\Facades\DB;
use Modules\Payments\Warnings as Money;

/** What waits or goes wrong with costs, budgets and the bank. */
class Warnings
{
    public function __construct(private readonly Access $access, private readonly Budgets $budgets, private readonly Book $book) {}

    /** @return iterable<array<string, mixed>> */
    public function find(): iterable
    {
        $nation = Area::nation()->id;
        foreach (DB::table('costs')->join('areas', 'areas.id', '=', 'costs.area_id')->where('state', 'asks')->where('big', false)->where('costs.created_at', '<', now()->subHours(4))->groupBy('areas.id', 'areas.name')->selectRaw('areas.id, areas.name, count(*) AS n')->get() as $one) {
            yield ['key' => "costs:{$one->id}", 'kind' => 'money', 'area' => $one->id, 'tone' => 'wait', 'picture' => 'receipt', 'title' => $one->n === 1 ? "A cost in {$one->name} waits for your yes." : "{$one->n} costs in {$one->name} wait for your yes.", 'text' => 'Look at the photo', 'href' => '/hq/costs?show=asks', 'right' => 'costs.agree'];
        }
        $big = DB::table('costs')->where('state', 'asks')->where('big', true)->count();
        $others = ['budgets' => 'budgets', 'pot_moves' => 'moves between pots'];
        if ($big > 0) {
            yield ['key' => 'costs:big', 'kind' => 'money', 'area' => $nation, 'tone' => 'wait', 'picture' => 'receipt', 'title' => $big === 1 ? 'A big cost waits for your yes.' : "{$big} big costs wait for your yes.", 'text' => 'Look at the photo', 'href' => '/hq/costs?show=asks', 'right' => 'payments.approve'];
        }
        foreach ($others as $table => $name) {
            $n = DB::table($table)->where('state', 'asks')->count();
            if ($n > 0) {
                yield ['key' => "asks:{$table}", 'kind' => 'money', 'area' => $nation, 'tone' => 'wait', 'picture' => 'money', 'title' => ucfirst($name).' wait for your yes: '.$n.'.', 'text' => 'Look at them', 'href' => $table === 'budgets' ? '/hq/budgets' : '/hq/accounts', 'right' => 'payments.approve'];
            }
        }
        $month = DB::table('closed_months')->where('state', 'asks')->value('month');
        if ($month !== null) {
            yield ['key' => "month:{$month}", 'kind' => 'money', 'area' => $nation, 'tone' => 'wait', 'picture' => 'money', 'title' => 'A month waits to be closed.', 'text' => 'After that nothing in it can change', 'href' => '/hq/accounts/months', 'right' => 'payments.approve'];
        }
        foreach ($this->budgets->full() as $one) {
            $what = $one->kind === '' ? 'The budget' : 'The budget for '.strtolower(Pots::KINDS[$one->kind][0] ?? 'food from farmers');
            $over = $one->used > $one->cents;
            yield ['key' => "budget:{$one->id}:".($over ? 'over' : 'soon'), 'kind' => 'money', 'area' => $one->area_id, 'tone' => $over ? 'bad' : 'wait', 'picture' => 'money', 'title' => "{$what} of {$one->area} is ".($over ? 'used up.' : 'nearly used up.'), 'text' => $over ? Money::rand((int) ($one->used - $one->cents)).' too much' : Money::rand((int) ($one->cents - $one->used)).' left', 'href' => "/hq/budgets?area={$one->area_id}"];
        }
        $twice = DB::table('bank_lines')->where('state', 'open')->where('why', 'twice')->count();
        if ($twice > 0) {
            yield ['key' => 'bank:twice', 'kind' => 'money', 'area' => $nation, 'tone' => 'bad', 'picture' => 'bank', 'title' => $twice === 1 ? 'The bank paid one farmer twice.' : "The bank paid {$twice} farmers twice.", 'text' => 'Call the bank today', 'href' => '/hq/accounts/bank', 'right' => 'accounts.manage'];
        }
        $old = DB::table('bank_lines')->where('state', 'open')->where('day', '<', today()->subDays(7)->toDateString())->count();
        if ($old > 0) {
            yield ['key' => 'bank:old', 'kind' => 'money', 'area' => $nation, 'tone' => 'wait', 'picture' => 'bank', 'title' => $old === 1 ? 'Nobody knows what one line of the bank is.' : "Nobody knows what {$old} lines of the bank are.", 'text' => 'They are older than a week', 'href' => '/hq/accounts/bank', 'right' => 'accounts.manage'];
        }
        $back = $this->book->balances()['farmers.putback'] ?? 0;
        if ($back > 0) {
            yield ['key' => 'bank:putback', 'kind' => 'money', 'area' => $nation, 'tone' => 'bad', 'picture' => 'bank', 'title' => 'The bank took fees from farmer money.', 'text' => 'Put '.Money::rand($back).' back', 'href' => '/hq/accounts', 'right' => 'accounts.manage'];
        }
    }

    /** @return list<array<string, mixed>> */
    public function ward(User $me, Area $ward): array
    {
        $n = $this->access->may($me, 'costs.agree', $ward) ? DB::table('costs')->where('area_path', $ward->path)->where('state', 'asks')->where('big', false)->where('by_id', '!=', $me->id)->count() : 0;

        return $n === 0 ? [] : [['picture' => 'receipt', 'tone' => 'wait', 'title' => $n === 1 ? 'One cost waits for your yes' : "{$n} costs wait for your yes", 'text' => 'Look at the photo', 'href' => '/hq/costs?show=asks']];
    }
}
