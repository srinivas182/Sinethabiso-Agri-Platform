<?php

namespace Modules\Weighing;

use App\Platform\Field\PicksByChance;
use App\Platform\Field\Proof;
use Illuminate\Support\Facades\DB;

class SlipProof implements Proof
{
    use PicksByChance;

    public function pick(string $path, string $from, string $to, int $n, string $seed): array
    {
        $query = DB::table('weighings')->whereBetween('weighed_on', [$from, $to])->where('area_path', 'like', $path.'%');
        [$total, $ids] = $this->chance($query, 'number', $n, $seed);
        $rows = DB::table('weighings')->whereBetween('weighed_on', [$from, $to])->whereIn('number', $ids)->get(['number', 'net', 'unit'])->keyBy('number');

        return ['total' => $total, 'rows' => array_map(fn (string $id): array => ['id' => $id, 'label' => "Slip {$id}, ".$this->kilos($rows[$id]->net)." {$rows[$id]->unit}", 'cents' => null], $ids)];
    }

    public function trail(string $id): ?array
    {
        $slip = Weighing::numbered($id)?->load(['farmer', 'area']);
        if ($slip === null) {
            return null;
        }
        $changes = Change::query()->where('number', $slip->number)->orderBy('created_at')->get();
        $steps = [
            ['words' => "Weighed: {$this->kilos($slip->first_net)} {$slip->unit}", 'who' => $slip->by_name, 'at' => $slip->weighed_at->toIso8601String(), 'ok' => true],
            ['words' => $slip->grade === null ? 'No grade yet' : ($slip->grade === 'refused' ? 'Refused' : "Grade {$slip->grade}"), 'who' => $slip->graded_by, 'at' => $slip->graded_at?->toIso8601String(), 'ok' => $slip->grade !== null],
        ];
        $alone = false;
        foreach ($changes as $one) {
            $alone = $alone || $one->decided_by === $one->asked_by;
            $steps[] = ['words' => match ($one->kind) {
                'weight' => "Should be {$this->kilos((string) $one->now)}: {$one->reason}", 'cancel' => "Should be cancelled: {$one->reason}", default => "Question: {$one->reason}"
            }, 'who' => $one->asked_by, 'at' => $one->created_at->toIso8601String(), 'ok' => true];
            $steps[] = ['words' => $one->decided_at === null ? 'Waits for an answer' : ($one->accepted === true ? 'The answer was yes' : 'The answer was no'), 'who' => $one->decided_by, 'at' => $one->decided_at?->toIso8601String(), 'ok' => $one->decided_at !== null];
        }
        $moved = abs((float) $slip->net - (float) $slip->first_net) > 0.001;
        $known = ! $moved || $changes->contains(fn (Change $one): bool => $one->kind === 'weight' && $one->accepted === true);
        $two = $slip->graded_by_id === null || $slip->graded_by_id !== $slip->by_id;

        return [
            'title' => "Slip {$slip->number}", 'text' => "Farmer {$slip->farmer->number}, {$slip->area->name}", 'cents' => null, 'href' => "/hq/weighing/slips/{$slip->number}", 'steps' => $steps,
            'checks' => [
                ['ok' => $known, 'words' => $moved ? ($known ? "The weight changed from {$this->kilos($slip->first_net)} to {$this->kilos($slip->net)}, with a reason." : 'The weight changed, and nobody wrote why.') : 'The weight never changed.'],
                ['ok' => $two, 'words' => $two ? 'The person who weighed did not give the grade.' : 'The same person weighed and gave the grade.'],
                ['ok' => ! $alone, 'words' => $alone ? 'The same person asked for a change and agreed.' : 'Nobody agreed to an own question.'],
            ],
        ];
    }

    private function kilos(string $weight): string
    {
        return str_replace('.', ',', (string) (float) $weight);
    }
}
