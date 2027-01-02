<?php

namespace Modules\Budgets;

use App\Models\User;
use App\Platform\Field\ApproverAsks;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AskMonths extends ApproverAsks
{
    protected function open(): Builder
    {
        return DB::table('closed_months')->where('closed_months.state', 'asks');
    }

    protected function asker(): string
    {
        return 'asked_by_id';
    }

    public function waiting(User $me, int $most): array
    {
        return array_values($this->query($me)->orderBy('month')->limit($most)->get()->map(fn (object $one): array => [
            'id' => $one->month, 'picture' => 'stamp', 'title' => 'Close '.Carbon::parse($one->month)->isoFormat('MMMM YYYY'), 'text' => "By {$one->asked_by}. Every line of the bank is explained", 'at' => Carbon::parse($one->created_at)->toIso8601String(),
            'warn' => 'After this nobody can change this month.',
        ])->all());
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        $month = preg_match('/^\d{4}-\d{2}-\d{2}$/', $id) === 1 ? Carbon::parse($id) : throw new Wrong('This is not there any more.');
        app(Months::class)->decide($me, $month, $yes, $why);

        return $yes ? 'The month is closed' : 'The month stays open';
    }
}
