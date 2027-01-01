<?php

namespace Modules\Payments;

use App\Models\User;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Support\Facades\DB;

/** What waits or goes wrong with money. */
class Warnings
{
    /** So many days a farmer waits before somebody is told. */
    public const LATE = 14;

    public function __construct(private readonly Access $access) {}

    /** @return iterable<array<string, mixed>> */
    public function find(): iterable
    {
        $nation = Area::nation()->id;
        foreach (Run::query()->where(fn ($query) => $query->whereIn('state', ['asks', 'agreed', 'stopped'])->orWhere(fn ($query) => $query->where('state', 'draft')->whereNotNull('why'))->orWhere(fn ($query) => $query->where('state', 'sending')->where('updated_at', '<', now()->subDays(2))))->orderBy('created_at')->limit(50)->get() as $one) {
            [$tone, $title, $text, $right] = match ($one->state) {
                'asks' => ['wait', "\"{$one->name}\" waits for your yes.", self::rand($one->net)." for {$one->farmers} farmers", 'payments.approve'],
                'agreed' => ['wait', "\"{$one->name}\" is agreed.", 'Take the file to the bank', 'payments.prepare'],
                'stopped' => ['bad', "\"{$one->name}\" was stopped.", 'Somebody changed the list after it was agreed', 'payments.prepare'],
                'sending' => ['bad', "Nobody knows yet if \"{$one->name}\" arrived.", 'Look at the answer of the bank', 'payments.prepare'],
                default => ['bad', "\"{$one->name}\" came back to you.", (string) $one->why, 'payments.prepare'],
            };
            yield ['key' => "pay-run:{$one->id}:{$one->state}", 'kind' => 'money', 'area' => $nation, 'tone' => $tone, 'picture' => 'money', 'title' => $title, 'text' => $text, 'href' => "/hq/money/runs/{$one->id}", 'right' => $right];
        }
        $prices = DB::table('prices')->where('state', 'asks')->distinct()->count('product');
        if ($prices > 0) {
            yield ['key' => 'prices', 'kind' => 'money', 'area' => $nation, 'tone' => 'wait', 'picture' => 'money', 'title' => $prices === 1 ? 'A new price waits for your yes.' : "{$prices} new prices wait for your yes.", 'text' => 'Look at them', 'href' => '/hq/money/prices', 'right' => 'payments.approve'];
        }
        $asked = DB::table('payments')->whereNotNull('asked_at')->whereNull('answer')->count();
        if ($asked > 0) {
            yield ['key' => 'pay-questions', 'kind' => 'money', 'area' => $nation, 'tone' => 'bad', 'picture' => 'call', 'title' => $asked === 1 ? 'A farmer asks about a payment.' : "{$asked} farmers ask about a payment.", 'text' => 'Answer today', 'href' => '/hq/money/questions', 'right' => 'payments.prepare'];
        }
        foreach (DB::select('SELECT a.id, a.name, sum(m.owed_farmers) AS n FROM ward_money m JOIN areas a ON a.level = \'province\' AND m.area_path ~>=~ a.path AND m.area_path ~<~ (rtrim(a.path, \'/\') || \'0\') WHERE m.oldest < ? AND m.owed > 0 GROUP BY a.id, a.name', [today()->subDays(self::LATE)->toDateString()]) as $one) {
            yield ['key' => "late:{$one->id}", 'kind' => 'money', 'area' => $one->id, 'tone' => 'wait', 'picture' => 'money', 'title' => "Farmers in {$one->name} wait longer than two weeks for money.", 'text' => 'Prepare a payment', 'href' => "/hq/money/numbers?area={$one->id}", 'right' => 'payments.prepare'];
        }
        foreach (DB::table('pay_ways')->join('areas', 'areas.id', '=', 'pay_ways.area_id')->where('state', 'asks')->where('pay_ways.created_at', '<', now()->subDay())->groupBy('areas.id', 'areas.name')->selectRaw('areas.id, areas.name, count(*) AS n')->get() as $one) {
            yield ['key' => "pay-ways:{$one->id}", 'kind' => 'help', 'area' => $one->id, 'tone' => 'wait', 'picture' => 'money', 'title' => $one->n === 1 ? "One farmer in {$one->name} waits for your look at the bank details." : "{$one->n} farmers in {$one->name} wait for your look at the bank details.", 'text' => 'Look at them', 'href' => "/hq/money/ways?ward={$one->id}"];
        }
    }

    /** @return list<array<string, mixed>> */
    public function ward(User $me, Area $ward): array
    {
        if (! $this->access->may($me, 'jobs.give', $ward)) {
            return [];
        }
        $asks = DB::table('pay_ways')->where('area_path', $ward->path)->where('state', 'asks')->count();
        $none = (int) DB::table('ward_money')->where('area_id', $ward->id)->value('no_way');

        return [
            ...($asks === 0 ? [] : [['picture' => 'money', 'tone' => 'wait', 'title' => $asks === 1 ? 'One farmer has new bank details' : "{$asks} farmers have new bank details", 'text' => 'Look if they are right', 'href' => "/hq/money/ways?ward={$ward->id}"]]),
            ...($none === 0 ? [] : [['picture' => 'money', 'tone' => 'bad', 'title' => $none === 1 ? 'One farmer cannot be paid yet' : "{$none} farmers cannot be paid yet", 'text' => 'Nobody knows where to send the money', 'href' => "/hq/money/ways?ward={$ward->id}"]]),
        ];
    }

    public static function rand(int $cents): string
    {
        return 'R '.number_format($cents / 100, 2, ',', ' ');
    }
}
