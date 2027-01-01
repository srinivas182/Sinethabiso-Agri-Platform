<?php

namespace Modules\Crops;

use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The harvest that comes: how much, of what, where and in which week. */
class HarvestController
{
    private const WEEKS = 8;

    public function __construct(private readonly Access $access) {}

    public function __invoke(Request $request, CountHarvest $counting): Response
    {
        $paths = $this->access->where($request->user(), 'farmers.see');
        $wards = Area::query()->where('level', 'ward')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $paths, 'areas.path'))->limit(4)->get();
        if ($wards->count() < 4) {
            // A ward or two is counted at once, so that what somebody wrote a second ago is there.
            $wards->each(fn (Area $ward) => $counting->count($ward));
        } elseif (! DB::table('ward_harvest')->exists()) {
            CountHarvest::dispatch();
        }
        $crop = Crop::query()->open()->find($request->query('crop'));
        $start = today()->startOfWeek(Carbon::MONDAY);
        $weeks = collect(range(0, self::WEEKS - 1))->map(fn (int $n) => $start->copy()->addWeeks($n)->toDateString());
        $rows = fn (): Builder => DB::table('ward_harvest')->whereBetween('week', [$weeks->first(), $weeks->last()])->where(function (Builder $query) use ($paths): void {
            $query->whereRaw('false');
            foreach ($paths as $path) {
                $query->orWhere('ward_harvest.area_path', 'like', $path.'%');
            }
        });
        $byWeek = $rows()->when($crop !== null, fn (Builder $query) => $query->where('crop_id', $crop?->id))->groupBy('week')->selectRaw('week, sum(kg) AS kg')->pluck('kg', 'week');
        $byCrop = $rows()->groupBy('crop_id')->selectRaw('crop_id, sum(kg) AS kg')->orderByDesc('kg')->pluck('kg', 'crop_id');
        $crops = Crop::whereIn('id', $byCrop->keys())->get()->keyBy('id');

        return Inertia::render('crops/Harvest', [
            'weeks' => $weeks->map(fn (string $week) => ['week' => $week, 'kg' => (float) ($byWeek[$week] ?? 0)]),
            'crops' => $byCrop->map(fn ($kg, string $id) => ['id' => $id, 'name' => $crops[$id]->name['en'], 'picture' => $crops[$id]->picture, 'kg' => (float) $kg])->values(),
            'crop' => $crop?->id,
            'wards' => $rows()->when($crop !== null, fn (Builder $query) => $query->where('crop_id', $crop?->id))->join('areas', 'areas.id', '=', 'ward_harvest.area_id')
                ->groupBy('areas.id', 'areas.name')->selectRaw('areas.id, areas.name, sum(kg) AS kg')->orderByDesc('kg')->limit(20)->get()->map(fn (object $one) => ['id' => $one->id, 'name' => $one->name, 'kg' => (float) $one->kg]),
            'problems' => DB::query()->fromSub(DB::table('crop_problems')->whereNull('closed_at')->where(function (Builder $query) use ($paths): void {
                $query->whereRaw('false');
                foreach ($paths as $path) {
                    $query->orWhere('area_path', 'like', $path.'%');
                }
            })->select('id')->limit(100), 'some')->count(),
        ]);
    }
}
