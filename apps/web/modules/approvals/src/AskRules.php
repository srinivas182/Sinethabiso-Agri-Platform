<?php

namespace Modules\Approvals;

use App\Models\User;
use App\Platform\Field\Asks;
use App\Platform\People\Area;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class AskRules implements Asks
{
    public function __construct(private readonly Rules $rules) {}

    private function open(User $me): ?RuleChange
    {
        $change = $this->rules->may($me) ? RuleChange::query()->where('state', 'asks')->first() : null;

        return $change !== null && $this->rules->mayDecide($me, $change) ? $change : null;
    }

    public function count(User $me): int
    {
        return $this->open($me) === null ? 0 : 1;
    }

    public function waiting(User $me, int $most): array
    {
        $one = $this->open($me);

        return $one === null ? [] : [[
            'id' => $one->id, 'picture' => 'stamp', 'title' => 'New rules for who says yes', 'text' => "{$one->reason}, by {$one->by_name}", 'at' => $one->created_at->toIso8601String(), 'good' => implode(' ', Rules::words($one)),
        ]];
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        $this->rules->decide($me, (Str::isUuid($id) ? RuleChange::find($id) : null) ?? throw new Wrong('This is not there any more.'), $yes, $why);

        return $yes ? 'The new rules count from now on' : 'The old rules stay';
    }

    public function late(Carbon $before): iterable
    {
        if (RuleChange::query()->where('state', 'asks')->where('created_at', '<', $before)->exists()) {
            yield ['area' => Area::nation()->id, 'n' => 1, 'right' => 'payments.approve'];
        }
    }

    public function photo(User $me, string $id): ?string
    {
        return null;
    }
}
