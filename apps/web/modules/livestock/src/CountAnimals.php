<?php

namespace Modules\Livestock;

use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Counts the eggs, birds and fish that come in one ward, or sends every ward its own small job. */
class CountAnimals implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public const WEEKS_AHEAD = 26;

    public int $uniqueFor = 600;

    public function __construct(private readonly ?string $ward = null) {}

    public function uniqueId(): string
    {
        return $this->ward ?? 'all';
    }

    public function handle(ModuleManager $modules): void
    {
        if (! $modules->isOn('livestock')) {
            return;
        }
        if ($this->ward === null) {
            Area::query()->where('level', 'ward')->whereNull('closed_at')->select('id')->lazyById(500)->each(fn (Area $one) => self::dispatch($one->id));

            return;
        }
        $ward = Area::find($this->ward);
        if ($ward !== null) {
            $this->count($ward);
        }
    }

    public function count(Area $ward): void
    {
        $kinds = Kind::query()->open()->get()->keyBy('id');
        $today = today();
        $alive = fn () => DB::table('animal_groups')->where('animal_groups.area_path', 'like', $ward->path.'%')->whereNull('ended_on')->where('number', '>', 0);
        $own = $alive()->join('animal_diary', 'animal_diary.group_id', '=', 'animal_groups.id')->where('animal_diary.kind', 'eggs')->whereBetween('on_day', [$today->copy()->subDays(14)->toDateString(), $today->copy()->subDay()->toDateString()])
            ->groupBy('group_id')->havingRaw('count(DISTINCT on_day) >= ?', [Outlook::ENOUGH_DAYS])->selectRaw('group_id, sum(count)::float / count(DISTINCT on_day) AS own')->pluck('own', 'group_id');
        $sum = [];
        $known = []; // one bird or fish of this kind and age
        $mondays = Outlook::mondays($today, self::WEEKS_AHEAD);
        $now = strtotime($today->toDateString().' UTC');
        $alive()->whereIn('kind_id', $kinds->keys())->whereExists(fn ($query) => $query->selectRaw('1')->from('farmers')->whereColumn('farmers.id', 'animal_groups.farmer_id')->whereNull('left_at'))
            ->select(['id', 'kind_id', 'number', 'born_on', 'eggs_safe_on', 'meat_safe_on'])->cursor()
            ->each(function (object $one) use ($kinds, $today, $now, $mondays, $own, &$sum, &$known): void {
                $kind = $kinds[$one->kind_id];
                $in = fn (string $day): int => intdiv(strtotime($day.' UTC') - $now, 86400);
                if ($kind->laysEggs()) {
                    $age = -$in($one->born_on);
                    $curve = Outlook::laying($kind, $age, $mondays, $today->dayOfWeekIso - 1, $one->eggs_safe_on === null ? null : $in($one->eggs_safe_on));
                    $weeks = Outlook::scale($curve, $one->number, $kind->lays($age / 7), isset($own[$one->id]) ? (float) $own[$one->id] : null);
                } else {
                    $weeks = $known[$one->kind_id.$one->born_on.$one->meat_safe_on] ??= Outlook::weeks($kind, 1, Carbon::parse($one->born_on), $today, self::WEEKS_AHEAD, null, null, $one->meat_safe_on === null ? null : Carbon::parse($one->meat_safe_on));
                    $weeks = array_map(fn (array $each): array => [$each[0] * $one->number, $each[1] * $one->number], $weeks);
                }
                foreach ($weeks as $week => [$amount, $kg]) {
                    $sum[$one->kind_id][$week][0] = ($sum[$one->kind_id][$week][0] ?? 0) + $amount;
                    $sum[$one->kind_id][$week][1] = ($sum[$one->kind_id][$week][1] ?? 0) + $kg;
                }
            });
        $rows = [];
        foreach ($sum as $kind => $weeks) {
            foreach ($weeks as $week => [$amount, $kg]) {
                $rows[] = ['area_id' => $ward->id, 'area_path' => $ward->path, 'kind_id' => $kind, 'week' => $week, 'amount' => (int) round($amount), 'kg' => round($kg, 1)];
            }
        }
        DB::transaction(function () use ($ward, $rows): void {
            DB::table('ward_animals')->where('area_id', $ward->id)->delete();
            DB::table('ward_animals')->insertOrIgnore($rows);
        });
    }
}
