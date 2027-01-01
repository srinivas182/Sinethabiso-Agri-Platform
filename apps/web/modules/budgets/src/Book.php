<?php

namespace Modules\Budgets;

use App\Platform\People\Area;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The book behind the pages. Each line goes from one account to another one in the same pot, so it always adds up.
 * Nothing is ever changed or taken out: a mistake gets a second line the other way round.
 */
class Book
{
    /** A closed month stays as it is. What comes late is written down today. */
    public function dayFor(Carbon $day): Carbon
    {
        return DB::table('closed_months')->where('month', $day->copy()->startOfMonth()->toDateString())->where('state', 'closed')->exists() ? today() : $day;
    }

    /** @param array{debit: string, credit: string, cents: int, about: string, id: string, text: string, by: string, kind?: string} $line */
    public function write(Area $area, Carbon $day, array $line): void
    {
        $this->many([['area_id' => $area->id, 'area_path' => $area->path, 'cents' => $line['cents']]], $day, $line);
    }

    /**
     * The same booking for many places, like one payment list with thousands of wards.
     *
     * @param  iterable<array{area_id: string, area_path: string, cents: int}>  $places
     * @param  array{debit: string, credit: string, about: string, id: string, text: string, by: string, kind?: string, cents?: int}  $line
     */
    public function many(iterable $places, Carbon $day, array $line): void
    {
        $day = $this->dayFor($day);
        $rows = [];
        foreach ($places as $one) {
            if ($one['cents'] > 0) {
                $rows[] = [
                    'id' => (string) Str::uuid7(), 'day' => $day->toDateString(), 'pot' => Str::before($line['debit'], '.'), 'debit' => $line['debit'], 'credit' => $line['credit'], 'kind' => $line['kind'] ?? '', 'cents' => $one['cents'],
                    'area_id' => $one['area_id'], 'area_path' => $one['area_path'], 'about' => $line['about'], 'about_id' => $line['id'], 'text' => Str::limit($line['text'], 197), 'by_name' => $line['by'],
                ];
            }
        }
        DB::transaction(function () use ($rows, $day): void {
            foreach (array_chunk($rows, 1000) as $some) {
                DB::table('bookings')->insert($some);
                $sums = [];
                foreach ($some as $one) {
                    foreach ([[$one['debit'], $one['cents']], [$one['credit'], -$one['cents']]] as [$account, $cents]) {
                        $key = "{$one['area_id']}|{$account}|{$one['kind']}";
                        $sums[$key] ??= ['area_id' => $one['area_id'], 'month' => $day->copy()->startOfMonth()->toDateString(), 'account' => $account, 'kind' => $one['kind'], 'area_path' => $one['area_path'], 'cents' => 0];
                        $sums[$key]['cents'] += $cents;
                    }
                }
                // Always in the same order, so that two people never wait for each other.
                ksort($sums);
                DB::table('book_sums')->upsert(array_values($sums), ['area_id', 'month', 'account', 'kind'], ['cents' => DB::raw('book_sums.cents + excluded.cents')]);
            }
        });
    }

    /** Everything about one thing, the other way round. */
    public function undo(string $about, string $id, string $why, string $by): void
    {
        foreach (DB::table('bookings')->where('about', $about)->where('about_id', $id)->orderBy('id')->get() as $one) {
            $this->many([['area_id' => $one->area_id, 'area_path' => $one->area_path, 'cents' => (int) $one->cents]], today(), ['debit' => $one->credit, 'credit' => $one->debit, 'kind' => $one->kind, 'about' => 'undo', 'id' => $id, 'text' => $why, 'by' => $by]);
        }
    }

    /**
     * What stands on each account. Positive is what we have or what was spent, negative is what we owe or what came in.
     *
     * @return array<string, int>
     */
    public function balances(?string $path = null, ?Carbon $until = null): array
    {
        return array_map(intval(...), DB::table('book_sums')->when($path !== null, fn ($query) => $query->where('area_path', 'like', $path.'%'))->when($until !== null, fn ($query) => $query->where('month', '<=', $until?->toDateString()))->groupBy('account')->selectRaw('account, sum(cents)::bigint AS cents')->pluck('cents', 'account')->all());
    }
}
