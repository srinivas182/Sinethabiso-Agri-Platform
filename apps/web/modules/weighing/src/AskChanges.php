<?php

namespace Modules\Weighing;

use App\Models\User;
use App\Platform\Field\Asks;
use App\Platform\People\Access;
use App\Platform\People\Nearest;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Somebody says that a slip is wrong. */
class AskChanges implements Asks
{
    public function __construct(private readonly Scale $scale, private readonly Access $access, private readonly Nearest $nearest) {}

    private function query(User $me): Builder
    {
        return $this->nearest->to(DB::table('weighing_changes')->whereNull('weighing_changes.decided_at'), $me, 'weights.correct', 'weighing_changes', 'asked_by_id');
    }

    public function count(User $me): int
    {
        return DB::query()->fromSub($this->query($me)->select('weighing_changes.id')->limit(100), 'x')->count();
    }

    public function waiting(User $me, int $most): array
    {
        $all = Change::query()->whereIn('id', $this->query($me)->orderBy('created_at')->limit($most)->pluck('id'))->orderBy('created_at')->get();
        $slips = Weighing::query()->with(['farmer', 'area'])->whereIn('number', $all->pluck('number'))->whereIn('weighed_on', $all->map(fn (Change $one): ?string => Weighing::dayOf($one->number)?->toDateString())->filter()->unique())->get()->keyBy('number');
        $rows = [];
        foreach ($all as $one) {
            $slip = $slips[$one->number] ?? null;
            if ($slip === null || $slip->by_id === $me->id) {
                continue;
            }
            $unit = $slip->unit === 'eggs' ? 'eggs' : 'kg';
            $n = fn (?string $value): string => rtrim(rtrim(number_format((float) $value, 2, ',', ' '), '0'), ',');
            $rows[] = [
                'id' => $one->id, 'picture' => $slip->picture, 'title' => match ($one->kind) {
                    'weight' => "{$n($one->was)} {$unit} should be {$n($one->now)} {$unit}", 'cancel' => "Cancel a slip of {$n($one->was)} {$unit}", default => "A question about {$n($one->was)} {$unit}",
                },
                'text' => "{$slip->farmer->name}, {$slip->area->name}, asked by {$one->asked_by}", 'at' => $one->created_at->toIso8601String(), 'good' => "\"{$one->reason}\"",
                'warn' => $one->kind === 'weight' && abs((float) $one->now - (float) $one->was) > 0.2 * max(0.01, (float) $one->was) ? 'This is a big difference.' : null,
            ];
        }

        return $rows;
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        $change = (Str::isUuid($id) ? Change::find($id) : null) ?? throw new Wrong('This is not there any more.');
        $slip = Weighing::numbered($change->number);
        if ($slip === null || ! $this->access->may($me, 'weights.correct', $slip->area)) {
            throw new Wrong('Another person decides about this.');
        }
        $this->scale->decide($me, $change, $yes, $why);

        return $yes ? 'Done. The old weight stays on the slip' : 'The slip stays as it is';
    }

    public function late(Carbon $before): iterable
    {
        foreach (DB::table('weighing_changes')->join('areas', 'areas.path', '=', 'weighing_changes.area_path')->whereNull('decided_at')->where('weighing_changes.created_at', '<', $before)->groupBy('areas.id')->selectRaw('areas.id, count(*) AS n')->get() as $one) {
            yield ['area' => $one->id, 'n' => (int) $one->n, 'right' => 'weights.correct'];
        }
    }

    public function photo(User $me, string $id): ?string
    {
        return null;
    }
}
