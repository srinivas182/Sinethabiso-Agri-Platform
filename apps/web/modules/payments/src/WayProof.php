<?php

namespace Modules\Payments;

use App\Platform\Field\PicksByChance;
use App\Platform\Field\Proof;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Who changed where the money of a farmer goes. */
class WayProof implements Proof
{
    use PicksByChance;

    public function pick(string $path, string $from, string $to, int $n, string $seed): array
    {
        $query = DB::table('pay_ways')->whereBetween(DB::raw('pay_ways.created_at::date'), [$from, $to])->where('area_path', 'like', $path.'%');
        [$total, $ids] = $this->chance($query, 'id', $n, $seed);
        $rows = DB::table('pay_ways')->join('farmers', 'farmers.id', '=', 'pay_ways.farmer_id')->whereIn('pay_ways.id', $ids)->get(['pay_ways.id', 'pay_ways.last', 'farmers.number'])->keyBy('id');

        return ['total' => $total, 'rows' => array_map(fn (string $id): array => ['id' => $id, 'label' => "Farmer {$rows[$id]->number}, ends with {$rows[$id]->last}", 'cents' => null], $ids)];
    }

    public function trail(string $id): ?array
    {
        $way = Str::isUuid($id) ? PayWay::query()->with('farmer.area')->find($id) : null;
        if ($way === null) {
            return null;
        }
        $others = app(Ways::class)->others($way);
        $two = $way->agreed_by === null || $way->agreed_by !== $way->asked_by;

        return [
            'title' => "Bank details of farmer {$way->farmer->number}", 'text' => "{$way->farmer->area->name}, ends with {$way->last}", 'cents' => null, 'href' => null,
            'steps' => [
                ['words' => $way->by_farmer ? 'Written by the farmer' : 'Written down', 'who' => $way->asked_by, 'at' => $way->created_at->toIso8601String(), 'ok' => true],
                ['words' => ['asks' => 'Waits for a second person', 'agreed' => 'Agreed', 'refused' => 'The answer was no', 'stopped' => 'Stopped', 'old' => 'Agreed or replaced by a newer one'][$way->state] ?? $way->state, 'who' => $way->agreed_by, 'at' => $way->updated_at?->toIso8601String(), 'ok' => $way->agreed_by !== null || $way->state === 'old'],
                ['words' => $way->from_on === null ? 'Never used' : 'Used for payments from this day on', 'who' => null, 'at' => $way->from_on?->toDateString(), 'ok' => $way->from_on !== null],
            ],
            'checks' => [
                ['ok' => $two, 'words' => $two ? 'The person who wrote it did not agree to it.' : 'The same person wrote it and agreed.'],
                ['ok' => $others + 1 < Ways::SHARED, 'words' => $others === 0 ? 'No other farmer has the same one.' : "{$others} other farmers have the same one."],
            ],
        ];
    }
}
