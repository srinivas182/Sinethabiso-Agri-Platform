<?php

namespace Modules\Livestock;

use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The eggs, birds and fish that come: how many, where and in which week. And alarms on top. */
class OutlookController
{
    private const WEEKS = 8;

    public function __construct(private readonly Access $access) {}

    public function __invoke(Request $request, CountAnimals $counting): Response
    {
        $user = $request->user();
        $paths = $this->access->where($user, 'farmers.see');
        $wards = Area::query()->where('level', 'ward')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $paths, 'areas.path'))->limit(4)->get();
        if ($wards->count() < 4) {
            // A ward or two is counted at once, so that what somebody wrote a second ago is there.
            $wards->each(fn (Area $ward) => $counting->count($ward));
        } elseif (! DB::table('ward_animals')->exists()) {
            CountAnimals::dispatch();
        }
        $start = today()->startOfWeek(Carbon::MONDAY);
        $weeks = collect(range(0, self::WEEKS - 1))->map(fn (int $n) => $start->copy()->addWeeks($n)->toDateString());
        $in = function (Builder $query, string $column) use ($paths): void {
            $query->whereRaw('false');
            foreach ($paths as $path) {
                $query->orWhere($column, 'like', $path.'%');
            }
        };
        $rows = fn (): Builder => DB::table('ward_animals')->whereBetween('week', [$weeks->first(), $weeks->last()])->where(fn (Builder $query) => $in($query, 'ward_animals.area_path'));
        $byKind = $rows()->groupBy('kind_id')->selectRaw('kind_id, sum(amount) AS amount, sum(kg) AS kg')->get()->keyBy('kind_id');
        $kinds = Kind::whereIn('id', $byKind->keys())->orderBy('created_at')->orderBy('id')->get();
        // Eggs and fish cannot be added up, so there is always one kind on the screen.
        $kind = $kinds->firstWhere('id', $request->query('kind')) ?? $kinds->first();
        $of = fn (): Builder => $rows()->where('kind_id', $kind?->id);
        $byWeek = $of()->groupBy('week')->selectRaw('week, sum(amount) AS amount')->pluck('amount', 'week');

        return Inertia::render('animals/Outlook', [
            'weeks' => $weeks->map(fn (string $week) => ['week' => $week, 'amount' => (int) ($byWeek[$week] ?? 0)]),
            'kinds' => $kinds->map(fn (Kind $one) => ['id' => $one->id, 'name' => $one->name['en'], 'picture' => $one->picture, 'type' => $one->type, 'amount' => (int) $byKind[$one->id]->amount, 'kg' => (float) $byKind[$one->id]->kg]),
            'kind' => $kind?->id,
            'wards' => $of()->join('areas', 'areas.id', '=', 'ward_animals.area_id')->groupBy('areas.id', 'areas.name')->selectRaw('areas.id, areas.name, sum(amount) AS amount')->orderByDesc('amount')->limit(20)->get()
                ->map(fn (object $one) => ['id' => $one->id, 'name' => $one->name, 'amount' => (int) $one->amount]),
            'problems' => DB::query()->fromSub(DB::table('animal_problems')->whereNull('closed_at')->where(fn (Builder $query) => $in($query, 'area_path'))->select('id')->limit(100), 'some')->count(),
            'alarms' => Alarm::query()->openIn($paths)->with('area')->orderByDesc('created_at')->limit(20)->get()->map(fn (Alarm $one) => [
                'id' => $one->id, 'ward' => $one->area->name, 'about' => $one->about, 'farms' => $one->farms, 'write' => $this->access->may($user, 'farmers.write', $one->area),
            ]),
        ]);
    }
}
