<?php

namespace Modules\Payments;

use App\Models\User;
use App\Platform\Field\ApproverAsks;
use App\Platform\People\Votes;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A list with the money of many farmers. Nobody says yes to it without opening it. */
class AskRuns extends ApproverAsks
{
    protected function open(): Builder
    {
        return DB::table('pay_runs')->where('pay_runs.state', 'asks');
    }

    protected function asker(): string
    {
        return 'made_by_id';
    }

    protected function votes(): string
    {
        return 'pay-run';
    }

    public function waiting(User $me, int $most): array
    {
        return array_values(Run::query()->with('area')->whereIn('id', $this->query($me)->orderBy('created_at')->limit($most)->pluck('id'))->orderBy('created_at')->get()->map(fn (Run $one): array => [
            'id' => $one->id, 'picture' => 'money', 'title' => $one->name, 'text' => "{$one->farmers} farmers in {$one->area->name}, by {$one->made_by}", 'cents' => $one->net, 'at' => $one->created_at->toIso8601String(),
            'look' => "/hq/money/runs/{$one->id}", 'first' => app(Votes::class)->first('pay-run', $one->id, (string) $one->seal),
        ])->all());
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        throw new Wrong('Open the list and look at it first.');
    }
}
