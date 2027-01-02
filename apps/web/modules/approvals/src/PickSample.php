<?php

namespace Modules\Approvals;

use App\Platform\Field\ProofParts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Chooses by chance. In a whole nation this can take a minute, so the page does not wait for it. */
class PickSample implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 2;

    public function __construct(private readonly string $sample) {}

    public function handle(ProofParts $proofs): void
    {
        $sample = Sample::with('audit')->find($this->sample);
        if ($sample === null || $sample->total !== null) {
            return;
        }
        $audit = $sample->audit;
        $found = $proofs->find($sample->kind)?->pick($audit->area_path, $audit->from_on->toDateString(), $audit->to_on->toDateString(), $sample->wanted, $sample->seed) ?? ['total' => 0, 'rows' => []];
        DB::transaction(function () use ($sample, $found): void {
            DB::table('audit_items')->insertOrIgnore(array_map(fn (array $one, int $n): array => [
                'id' => (string) Str::uuid7(), 'sample_id' => $sample->id, 'place' => $n + 1, 'kind' => $sample->kind, 'about' => $one['id'], 'label' => mb_substr($one['label'], 0, 200), 'cents' => $one['cents'],
            ], $found['rows'], array_keys($found['rows'])));
            $sample->update(['total' => $found['total']]);
        });
    }
}
