<?php

namespace Modules\Payments;

use App\Platform\People\Area;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Weighing\Weighing;

/** Works out what farmers earned. Cents are whole numbers, and every rand comes from a slip with a grade. */
class Money
{
    /** Who sees the money of a farmer. Somebody who only weighs or drives does not. */
    public const HELPERS = ['farmers.write', 'jobs.give', 'payments.see'];

    /** Older slips than that are for a person, not for a list. */
    public const DAYS = 365;

    /** Cash by phone often stops at so many cents for one person and day. */
    public const CASH_LIMIT = 500000;

    public function __construct(private readonly Prices $prices) {}

    /** What can be paid: good, not cancelled, not in another list, and nobody says that the weight is wrong. */
    private const OPEN = "grade IN ('A', 'B', 'C') AND cancelled_at IS NULL AND NOT EXISTS (SELECT 1 FROM paid_slips WHERE slip = w.number AND paid_slips.weighed_on = w.weighed_on)";

    /** One farmer with many slips, times cents, is rounded for each slip, like on paper. */
    public static function cents(float|string $net, int $price): int
    {
        return (int) round((float) $net * $price);
    }

    public function collect(string $runId, string $wardId): void
    {
        DB::transaction(function () use ($runId, $wardId): void {
            // The list may go away while we count.
            $run = Run::whereKey($runId)->sharedLock()->first();
            $row = DB::table('pay_run_wards')->where('run_id', $runId)->where('area_id', $wardId)->lockForUpdate()->first();
            if ($run === null || $run->state !== 'counting' || $row === null || $row->counted_at !== null) {
                return;
            }
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["pay:{$wardId}"]);
            $path = Area::whereKey($wardId)->value('path');
            $slips = collect(DB::select('SELECT number, weighed_on, farmer_id, product, name->>\'en\' AS name, picture, unit, grade, net, by_id, EXISTS (SELECT 1 FROM weighing_changes c WHERE c.number = w.number AND c.decided_at IS NULL) AS asked
                FROM weighings w WHERE area_path = ? AND weighed_on BETWEEN ? AND ? AND '.self::OPEN.' ORDER BY weighed_on, number', [$path, $run->until_on->copy()->subDays(self::DAYS)->toDateString(), $run->until_on->toDateString()]))->groupBy('farmer_id');
            $sum = ['farmers' => 0, 'gross' => 0, 'net' => 0];
            $out = ['way' => 0, 'price' => 0, 'asked' => 0];
            foreach ($slips->chunk(500) as $some) {
                $this->some($run, $wardId, (string) $path, $some, $sum, $out);
            }
            DB::table('pay_run_wards')->where('run_id', $runId)->where('area_id', $wardId)->update([...$sum, 'left_out' => json_encode($out), 'counted_at' => now()]);
            CountMoney::dispatch($wardId)->afterCommit();
        });
    }

    /**
     * @param  Collection<array-key, Collection<int, mixed>>  $slips  By farmer
     * @param  array{farmers: int, gross: int, net: int}  $sum
     * @param  array{way: int, price: int, asked: int}  $out
     */
    private function some(Run $run, string $ward, string $path, Collection $slips, array &$sum, array &$out): void
    {
        $ids = $slips->keys()->all();
        $people = DB::table('farmers')->whereIn('id', $ids)->pluck('user_id', 'id');
        $ways = PayWay::query()->whereIn('farmer_id', $ids)->where('state', 'agreed')->where('from_on', '<=', today()->toDateString())->orderBy('from_on')->orderBy('created_at')->get()->groupBy('farmer_id');
        $shared = DB::table('pay_ways')->whereIn('hash', $ways->flatten()->pluck('hash')->unique())->where('state', 'agreed')->groupBy('hash')->havingRaw('count(DISTINCT farmer_id) >= ?', [Ways::SHARED])->pluck('hash')->flip();
        $backs = PayBack::query()->whereIn('farmer_id', $ids)->where('state', 'agreed')->where('left', '>', 0)->orderBy('agreed_at')->orderBy('id')->lockForUpdate()->get()->groupBy('farmer_id');
        $before = collect(DB::select("SELECT farmer_id, avg(net) FILTER (WHERE state = 'paid') AS usual, bool_or(state = 'failed' AND done_at > ?) AS failed FROM payments WHERE farmer_id = ANY(?::uuid[]) AND made_on > ? GROUP BY farmer_id", [now()->subDays(90), '{'.implode(',', $ids).'}', today()->subYear()->toDateString()]))->keyBy('farmer_id');
        $rows = $paid = $less = [];
        foreach ($slips as $farmer => $own) {
            $lines = [];
            $looks = [];
            foreach ($own as $one) {
                $price = $this->prices->on($one->product, $one->grade, $one->weighed_on);
                if ($one->asked || $price === null) {
                    $out[$one->asked ? 'asked' : 'price']++;

                    continue;
                }
                $lines[] = ['slip' => $one->number, 'day' => $one->weighed_on, 'product' => $one->name, 'picture' => $one->picture, 'unit' => $one->unit, 'grade' => $one->grade, 'net' => (float) $one->net, 'price' => $price, 'cents' => self::cents($one->net, $price)];
                if ($one->by_id === ($people[$farmer] ?? null)) {
                    $looks['own'] = 'own';
                }
            }
            $gross = array_sum(array_column($lines, 'cents'));
            if ($gross === 0) {
                continue;
            }
            $way = ($ways[$farmer] ?? collect())->last();
            if ($way === null) {
                $out['way']++;

                continue;
            }
            $number = 'P'.Weighing::newNumber($run->created_at);
            $taken = [];
            $left = $gross;
            foreach ($backs[$farmer] ?? [] as $back) {
                // At most the part that she said yes to, and never everything.
                $cents = min($back->left, intdiv($gross * $back->part, 100), $left - 1);
                if ($cents > 0) {
                    $taken[] = ['id' => $back->id, 'what' => $back->what, 'cents' => $cents];
                    $less[] = [$back->id, $cents];
                    $left -= $cents;
                }
            }
            $last = $before[$farmer] ?? null;
            $ways[$farmer]->count() > 1 && $way->from_on?->gt(today()->subDays(30)) && $looks['new'] = 'new';
            isset($shared[$way->hash]) && $looks['shared'] = 'shared';
            $last?->failed && $looks['again'] = 'again';
            $last?->usual !== null && $left > 4 * (float) $last->usual && $left > 100000 && $looks['much'] = 'much';
            $way->kind !== 'bank' && $left > self::CASH_LIMIT && $looks['limit'] = 'limit';
            $rows[] = [
                'number' => $number, 'made_on' => $run->created_at->toDateString(), 'run_id' => $run->id, 'farmer_id' => $farmer, 'area_id' => $ward, 'area_path' => $path, 'gross' => $gross, 'back' => $gross - $left, 'net' => $left,
                'lines' => json_encode($lines), 'backs' => json_encode($taken), 'looks' => json_encode(array_values($looks)), 'way_id' => $way->id, 'kind' => $way->kind, 'last' => $way->last,
            ];
            foreach ($lines as $one) {
                $paid[] = ['slip' => $one['slip'], 'weighed_on' => $one['day'], 'payment' => $number];
            }
            $sum = ['farmers' => $sum['farmers'] + 1, 'gross' => $sum['gross'] + $gross, 'net' => $sum['net'] + $left];
        }
        DB::table('payments')->insert($rows);
        foreach (array_chunk($paid, 5000) as $part) {
            DB::table('paid_slips')->insert($part);
        }
        foreach ($less as [$back, $cents]) {
            DB::update('UPDATE pay_backs SET "left" = "left" - ?, state = CASE WHEN "left" = ? THEN \'done\' ELSE state END, updated_at = now() WHERE id = ?', [$cents, $cents, $back]);
        }
    }

    /**
     * What each farmer earned and got, in a few queries for any number of farmers.
     *
     * @param  list<string>  $farmers
     * @return array<string, array<string, mixed>>
     */
    public function of(array $farmers, int $last = 4): array
    {
        if ($farmers === []) {
            return [];
        }
        $ids = '{'.implode(',', $farmers).'}';
        $all = [];
        $from = today()->subDays(self::DAYS)->toDateString();
        foreach (DB::select('SELECT farmer_id, product, grade, weighed_on, net FROM weighings w WHERE farmer_id = ANY(?::uuid[]) AND weighed_on >= ? AND '.self::OPEN, [$ids, $from]) as $one) {
            $all[$one->farmer_id]['owed'] = ($all[$one->farmer_id]['owed'] ?? 0) + self::cents($one->net, $this->prices->on($one->product, $one->grade, $one->weighed_on) ?? 0);
        }
        foreach (DB::select("SELECT farmer_id, sum(net) AS net FROM payments WHERE farmer_id = ANY(?::uuid[]) AND state = 'paid' AND made_on >= ? GROUP BY farmer_id", [$ids, today()->subYear()->toDateString()]) as $one) {
            $all[$one->farmer_id]['year'] = (int) $one->net;
        }
        $rows = Payment::query()->fromRaw('(SELECT s.* FROM unnest(?::uuid[]) AS who(id) CROSS JOIN LATERAL (SELECT * FROM payments WHERE farmer_id = who.id AND made_on > ? ORDER BY made_on DESC, number DESC LIMIT ?) s) AS payments', [$ids, today()->subMonths(18)->toDateString(), $last])->get();
        foreach ($rows as $one) {
            $all[$one->farmer_id]['payments'][] = $one->toPage();
        }
        foreach (PayWay::query()->whereIn('farmer_id', $farmers)->whereIn('state', ['asks', 'agreed'])->orderBy('from_on')->orderBy('created_at')->get() as $one) {
            // The newest that is good today, and beside it what is new or waits.
            $key = $one->state === 'agreed' && $one->from_on?->lte(today()) ? 'way' : 'next';
            $all[$one->farmer_id][$key] = $one->toPage();
        }
        foreach (PayBack::query()->whereIn('farmer_id', $farmers)->whereIn('state', ['asks', 'agreed'])->orderBy('created_at')->get() as $one) {
            $all[$one->farmer_id]['backs'][] = $one->toPage();
        }

        return array_map(fn (array $one): array => ['owed' => 0, 'year' => 0, 'payments' => [], 'way' => null, 'next' => null, 'backs' => [], ...$one], $all);
    }

    /**
     * What a farmer hears who asks about money. Only what was weighed and what was paid, never a day or a promise.
     *
     * @return list<array{picture: string, key: string, blanks: array<string, string>}>
     */
    public function told(string $farmer, string $language): array
    {
        $money = $this->of([$farmer], 3)[$farmer] ?? null;
        $rand = fn (int $cents): string => "R\u{a0}".number_format($cents / 100, 2, ',', "\u{a0}");
        $lines = [];
        if (($money['owed'] ?? 0) > 0) {
            $lines[] = ['picture' => 'scale', 'key' => 'farmer.ask.owed', 'blanks' => ['money' => $rand((int) $money['owed'])]];
        }
        $paid = array_find($money['payments'] ?? [], fn (array $one): bool => $one['state'] === 'paid');
        if ($paid !== null) {
            $lines[] = ['picture' => 'money', 'key' => 'farmer.ask.paid-last', 'blanks' => ['money' => $rand((int) $paid['net']), 'day' => Carbon::parse($paid['day'])->locale($language)->isoFormat('D MMMM')]];
        }

        return $lines;
    }

    /**
     * Farmers of a ward who earned something, and nobody knows where to send it.
     *
     * @return list<object{id: string, name: string, number: string, phone: string|null, face: int}>
     */
    public function without(Area $ward): array
    {
        return DB::select("SELECT f.id, f.name, f.number, f.phone, f.face FROM farmers f WHERE f.area_id = ? AND f.left_at IS NULL AND f.merged_into IS NULL
            AND NOT EXISTS (SELECT 1 FROM pay_ways p WHERE p.farmer_id = f.id AND p.state IN ('asks', 'agreed'))
            AND EXISTS (SELECT 1 FROM weighings w WHERE w.farmer_id = f.id AND w.weighed_on >= ? AND ".self::OPEN.') ORDER BY f.name LIMIT 300', [$ward->id, today()->subDays(self::DAYS)->toDateString()]);
    }
}
