<?php

namespace Modules\Weighing;

use App\Models\User;
use App\Platform\People\Area;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What the pages for managers hear about the scale. */
class WardNumbers
{
    /** @return array<string, int|float> */
    public function numbers(Area $ward): array
    {
        // Kilos only. Eggs cannot be added to them.
        $row = DB::table('ward_weights')->where('area_id', $ward->id)->where('unit', 'kg')->where('day', '>', today()->subDays(30)->toDateString())
            ->selectRaw('coalesce(sum(good), 0) AS good, coalesce(sum(refused), 0) AS refused, coalesce(sum(good + waiting) FILTER (WHERE day > ?), 0) AS week', [today()->subWeek()->toDateString()])->first();

        return ['kg_good' => (float) $row?->good, 'kg_all' => (float) $row?->good + (float) $row?->refused, 'kg_week' => (float) $row?->week];
    }

    /** @return list<array<string, mixed>> */
    public function waiting(User $me, Area $ward): array
    {
        $changes = Change::query()->whereNull('decided_at')->where('area_path', 'like', $ward->path.'%')->orderBy('created_at')->limit(5)->get()->map(fn (Change $one): array => [
            'key' => $one->id, 'picture' => 'scale', 'tone' => 'wait', 'title' => match ($one->kind) {
                'weight' => 'A weight is wrong', 'cancel' => 'A slip should go', default => 'A farmer does not agree with a slip'
            },
            'text' => "{$one->asked_by}: {$one->reason}", 'href' => "/hq/weighing/slips/{$one->number}",
        ])->all();
        $old = Weighing::query()->where('area_path', 'like', $ward->path.'%')->whereNull('grade')->whereNull('cancelled_at')->where('weighed_on', '<', today()->subDay()->toDateString())->where('weighed_on', '>=', today()->subDays(Scale::LOT_DAYS)->toDateString())->count();

        return [...array_values($changes), ...($old === 0 ? [] : [['key' => 'grades', 'picture' => 'scale', 'tone' => 'wait', 'title' => $old === 1 ? 'Food waits two days for a grade' : "{$old} slips wait two days for a grade", 'text' => 'Call the quality checker', 'href' => '/hq/weighing/slips?show=waiting']])];
    }

    /** @return array<string, float> Product => what was weighed and not refused, in whole months */
    public function came(string $path, Carbon $from, Carbon $to): array
    {
        return DB::table('ward_month_weights')->where('area_path', 'like', $path.'%')->whereBetween('month', [$from->copy()->startOfMonth()->toDateString(), $to->toDateString()])
            ->groupBy('product')->selectRaw('product, sum(amount) AS amount')->pluck('amount', 'product')->map(fn ($one): float => (float) $one)->all();
    }
}
