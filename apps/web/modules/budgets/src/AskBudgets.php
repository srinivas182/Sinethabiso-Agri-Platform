<?php

namespace Modules\Budgets;

use App\Models\User;
use App\Platform\Field\ApproverAsks;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AskBudgets extends ApproverAsks
{
    protected function open(): Builder
    {
        return DB::table('budgets')->where('budgets.state', 'asks');
    }

    protected function asker(): string
    {
        return 'by_id';
    }

    public function waiting(User $me, int $most): array
    {
        $all = Budget::query()->with('area')->whereIn('id', $this->query($me)->orderBy('created_at')->limit($most)->pluck('id'))->orderBy('created_at')->get();
        $old = Budget::query()->whereIn('area_id', $all->pluck('area_id'))->where('state', 'agreed')->get()->keyBy(fn (Budget $one): string => $one->area_id.$one->kind.$one->from_on->toDateString());

        return array_values($all->map(function (Budget $one) use ($old): array {
            $before = $old[$one->area_id.$one->kind.$one->from_on->toDateString()] ?? null;
            $what = $one->kind === '' ? 'everything' : strtolower(Pots::KINDS[$one->kind][0] ?? 'food from farmers');

            return [
                'id' => $one->id, 'picture' => 'money', 'title' => "Budget of {$one->area->name} for {$what}", 'text' => "{$one->from_on->isoFormat('MMM YYYY')} to {$one->to_on->isoFormat('MMM YYYY')}, by {$one->by_name}", 'cents' => $one->cents, 'at' => $one->created_at->toIso8601String(),
                'good' => $before === null ? 'There was none before.' : 'Before it was R '.number_format($before->cents / 100, 0, ',', ' ').'.',
            ];
        })->all());
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        $budget = (Str::isUuid($id) ? Budget::find($id) : null) ?? throw new Wrong('This is not there any more.');
        app(Budgets::class)->decide($me, $budget, $yes, $why);

        return $yes ? 'The budget is agreed' : 'The answer is no';
    }
}
