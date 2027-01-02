<?php

namespace Modules\Budgets;

use App\Platform\Field\PicksByChance;
use App\Platform\Field\Proof;
use App\Platform\People\Votes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CostProof implements Proof
{
    use PicksByChance;

    public function pick(string $path, string $from, string $to, int $n, string $seed): array
    {
        $query = DB::table('costs')->whereBetween('day', [$from, $to])->where('area_path', 'like', $path.'%')->where('state', 'agreed');
        [$total, $ids] = $this->chance($query, 'id', $n, $seed);
        $rows = DB::table('costs')->whereIn('id', $ids)->get(['id', 'number', 'what', 'cents'])->keyBy('id');

        return ['total' => $total, 'rows' => array_map(fn (string $id): array => ['id' => $id, 'label' => "{$rows[$id]->what}, {$rows[$id]->number}", 'cents' => (int) $rows[$id]->cents], $ids)];
    }

    public function trail(string $id): ?array
    {
        $cost = Str::isUuid($id) ? Cost::query()->with('area')->find($id) : null;
        if ($cost === null) {
            return null;
        }
        $booked = (int) DB::table('bookings')->where('about', 'cost')->where('about_id', $cost->id)->sum('cents');
        $first = $cost->big ? app(Votes::class)->first('cost', $cost->id) : null;
        $alone = $cost->state === 'agreed' && $cost->agreed_by === null;
        $two = $alone || ($cost->agreed_by !== null && $cost->agreed_by !== $cost->by_name);

        return [
            'title' => $cost->what, 'text' => "{$cost->number}, {$cost->area->name}", 'cents' => $cost->cents, 'href' => $cost->photo_path === null ? null : "/hq/costs/{$cost->id}/photo",
            'steps' => [
                ['words' => $cost->photo_path === null ? 'Written down, without a photo' : 'Written down, with a photo of the receipt', 'who' => $cost->by_name, 'at' => $cost->created_at->toIso8601String(), 'ok' => $cost->photo_path !== null],
                ['words' => match (true) {
                    $alone => 'Small, with a photo and inside the budget. Nobody else was needed', $cost->state === 'asks' => 'Waits for a yes', $cost->state === 'refused' => 'The answer was no', $cost->state === 'gone' => 'Taken back',
                    $first !== null && $first !== $cost->agreed_by => "Agreed. The first yes came from {$first}", default => 'Agreed'
                }, 'who' => $cost->agreed_by, 'at' => $cost->agreed_at?->toIso8601String(), 'ok' => $cost->state === 'agreed'],
                ['words' => $cost->banked_on === null ? 'The bank does not show it yet' : 'The bank shows it', 'who' => null, 'at' => $cost->banked_on?->toDateString(), 'ok' => $cost->banked_on !== null],
            ],
            'checks' => [
                ['ok' => $cost->photo_path !== null, 'words' => $cost->photo_path !== null ? 'There is a photo of the receipt.' : 'There is no photo of a receipt.'],
                ['ok' => $two, 'words' => $alone ? 'It is small enough to need nobody else.' : ($two ? 'One person wrote it, and another one agreed.' : 'Nobody else agreed.')],
                ['ok' => $cost->pot !== 'costs' || $booked !== 0, 'words' => $cost->pot !== 'costs' || $booked !== 0 ? 'It stands in the book.' : 'It is missing in the book.'],
            ],
        ];
    }
}
