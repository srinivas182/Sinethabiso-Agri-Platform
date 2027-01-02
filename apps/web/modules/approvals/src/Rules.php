<?php

namespace Modules\Approvals;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;

/** From which amount on somebody else, and two others, must look. Whoever could change this alone could do everything alone, so it needs two people. */
class Rules
{
    /** key => [setting, what it is without a choice, the words, is it money] */
    public const ALL = [
        'alone' => ['costs.alone', 50000, 'Up to this amount a day nobody else looks at a cost', true],
        'big' => ['costs.big', 1000000, 'From this amount on the payment approver decides about a cost', true],
        'twice' => ['yes.twice', null, 'From this amount on two people must say yes', true],
        'hours' => ['yes.hours', 48, 'After so many hours the next level sees it too', false],
    ];

    public function __construct(private readonly Settings $settings, private readonly History $history, private readonly Access $access) {}

    /** @return array<string, int|null> */
    public function now(): array
    {
        return array_map(function (array $one): ?int {
            $value = $this->settings->get($one[0], $one[1]);

            return $value === null ? null : (int) $value;
        }, self::ALL);
    }

    public function may(User $me): bool
    {
        return $this->access->may($me, 'payments.approve') || $this->access->may($me, 'roles.manage');
    }

    /** @param array<string, int|null> $after */
    public function ask(User $by, array $after, string $reason): RuleChange
    {
        $before = $this->now();
        match (true) {
            $after['big'] <= $after['alone'] => throw new Wrong('The payment approver must start above the small amount.'),
            $after['twice'] !== null && $after['twice'] < $after['big'] => throw new Wrong('Two people are needed only from the amount of the payment approver on.'),
            $after === $before => throw new Wrong('Nothing is different.'),
            default => null,
        };

        return DB::transaction(function () use ($by, $before, $after, $reason): RuleChange {
            // The newest wish counts.
            RuleChange::query()->where('state', 'asks')->update(['state' => 'old']);
            $change = RuleChange::create(['before' => $before, 'after' => $after, 'reason' => trim($reason), 'by_id' => $by->id, 'by_name' => $by->name]);
            $this->history->record('rules.asked', 'setting', 'yes', 'Who says yes', $before, $after, $reason, $by);

            return $change;
        });
    }

    public function mayDecide(User $me, RuleChange $change): bool
    {
        return $change->state === 'asks' && $change->by_id !== $me->id && ($this->access->may($me, 'roles.manage') || ($this->access->may($me, 'payments.approve') && ! $this->access->sameSide($me, $change->by_id, 'payments.approve')));
    }

    public function decide(User $by, RuleChange $change, bool $yes, ?string $why): void
    {
        DB::transaction(function () use ($by, $change, $yes, $why): void {
            $change = RuleChange::whereKey($change->id)->lockForUpdate()->firstOrFail();
            match (true) {
                $change->state !== 'asks' => throw new Wrong('Somebody decided already.'),
                ! $this->mayDecide($by, $change) => throw new Wrong('You asked for this. Another person agrees to it.'),
                default => null,
            };
            $change->update(['state' => $yes ? 'agreed' : 'refused', 'agreed_by' => $by->name, 'why' => $why]);
            foreach ($yes ? self::ALL : [] as $key => [$setting]) {
                $this->settings->put($setting, $change->after[$key]);
            }
            $this->history->record($yes ? 'rules.changed' : 'rules.kept', 'setting', 'yes', 'Who says yes', $change->before, $change->after, $why ?? $change->reason, $by);
        });
    }

    /** @return list<string> What is different, in words */
    public static function words(RuleChange $change): array
    {
        $all = [];
        foreach (self::ALL as $key => [, , $words, $money]) {
            [$was, $now] = [$change->before[$key] ?? null, $change->after[$key] ?? null];
            if ($was !== $now) {
                $say = fn (?int $one): string => $one === null ? 'never' : ($money ? 'R '.number_format($one / 100, 0, ',', ' ') : "{$one} hours");
                $all[] = "{$words}: {$say($now)}. Until now: {$say($was)}.";
            }
        }

        return $all;
    }
}
