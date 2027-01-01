<?php

namespace Modules\Nursery;

use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Crops\Crop;

/** What the wards need, what must be sown for it, the seed, and what every region has. */
class PlanController
{
    public function __construct(private readonly Access $access, private readonly Growing $growing, private readonly NurseryController $nurseries) {}

    public function plan(Request $request, Plan $plan): Response
    {
        [$all, $nursery] = $this->nurseries->chosen($request);
        $region = $nursery?->area;
        $weeks = array_map(fn (int $n): string => Plan::monday()->addWeeks($n)->toDateString(), range(0, Plan::WEEKS - 1));
        $needs = DB::table('seedling_needs')->join('areas', 'areas.id', '=', 'seedling_needs.area_id')->join('crops', 'crops.id', '=', 'seedling_needs.crop_id')->where('seedling_needs.area_path', 'like', $region === null ? '' : $region->path.'%')->where('week', '>=', $weeks[0])
            ->orderBy('week')->orderBy('areas.name')->limit(500)->selectRaw("seedling_needs.id, areas.id AS area, areas.name AS area_name, crops.id AS crop, crops.name->>'en' AS name, crops.picture, week, plants, by_name")->get();

        return Inertia::render('nursery/Plan', [
            'nurseries' => $all->map(fn (Nursery $one): array => ['id' => $one->id, 'name' => $one->name]), 'nursery' => $nursery === null ? null : ['id' => $nursery->id, 'name' => $nursery->name, 'area' => $region->name],
            'crops' => $region === null ? [] : $plan->of($region),
            'needs' => $needs->map(fn (object $one): array => ['id' => $one->id, 'area' => $one->area, 'areaName' => $one->area_name, 'crop' => $one->crop, 'name' => $one->name, 'picture' => $one->picture, 'week' => $one->week, 'plants' => $one->plants, 'by' => $one->by_name]),
            'wards' => $region === null ? [] : Area::query()->where('level', 'ward')->whereNull('closed_at')->where('path', 'like', $region->path.'%')->orderByRaw('length(name), name')->limit(1000)->get()->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name]),
            'ways' => Way::query()->with('crop')->get()->sortBy(fn (Way $one): string => $one->crop->name['en'])->values()->map(fn (Way $one): array => $one->toPage()), 'weeks' => $weeks, 'today' => today()->toDateString(),
            'can' => ['plan' => $region !== null && $this->access->may($request->user(), 'nursery.plan', $region)],
        ]);
    }

    public function need(Request $request): RedirectResponse
    {
        $data = $request->validate(['area' => 'required|uuid', 'crop' => 'required|uuid', 'week' => 'required|date_format:Y-m-d|after:-7 days|before:+3 years', 'plants' => 'required|integer|between:0,10000000'], ['area.*' => 'Choose a ward.', 'crop.*' => 'Choose a crop.', 'week.*' => 'Choose a week.', 'plants.*' => 'Write how many plants.']);
        $area = Area::findOrFail($data['area']);
        abort_unless($this->access->may($request->user(), 'nursery.plan', $area), 404);
        $this->growing->need($request->user(), $area, Crop::findOrFail($data['crop']), $data['week'], (int) $data['plants']);

        return back()->with('notice', (int) $data['plants'] === 0 ? 'Taken away' : 'Saved. Look what must be sown');
    }

    /** From a suggestion of the plan, or something extra. */
    public function store(Request $request, Nursery $nursery): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'nursery.plan', $nursery->area), 404);
        $data = $request->validate(['crop' => 'required|uuid', 'trays' => 'required|integer|between:1,20000', 'day' => 'required|date_format:Y-m-d|after:yesterday|before:+3 years'], ['crop.*' => 'Choose a crop.', 'trays.*' => 'Write how many trays.', 'day.*' => 'Choose a day from today.']);
        try {
            $this->growing->plan($request->user(), $nursery, Crop::findOrFail($data['crop']), ['trays' => (int) $data['trays'], 'day' => $data['day']]);
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['work' => $wrong->getMessage()]);
        }

        return back()->with('notice', 'In the plan. The nursery sees it on that day');
    }

    public function seed(Request $request): Response
    {
        [$all, $nursery] = $this->nurseries->chosen($request);
        $lots = SeedLot::query()->with('crop')->whereIn('nursery_id', $nursery === null ? [] : [$nursery->id])->whereNull('closed_at')->orderByRaw('"left" = 0, best_before NULLS LAST, created_at')->limit(300)->get();
        $came = DB::table('batches')->whereIn('seed_lot_id', $lots->modelKeys())->groupBy('seed_lot_id')->selectRaw('seed_lot_id, count(*) AS batches, sum(seeds) FILTER (WHERE counted_on IS NOT NULL) AS seeds, sum(alive) FILTER (WHERE counted_on IS NOT NULL) AS alive')->get()->keyBy('seed_lot_id');

        return Inertia::render('nursery/Seed', [
            'nurseries' => $all->map(fn (Nursery $one): array => ['id' => $one->id, 'name' => $one->name]), 'nursery' => $nursery === null ? null : ['id' => $nursery->id, 'name' => $nursery->name],
            'lots' => $lots->map(fn (SeedLot $one): array => [...$one->toPage(), 'batches' => (int) ($came[$one->id]->batches ?? 0)]),
            'crops' => Way::query()->with('crop')->get()->map(fn (Way $one): array => ['id' => $one->crop_id, 'name' => $one->crop->name['en'], 'picture' => $one->crop->picture]), 'today' => today()->toDateString(),
            'can' => ['plan' => $nursery !== null && $this->access->may($request->user(), 'nursery.plan', $nursery->area), 'stop' => $nursery !== null && ($this->access->may($request->user(), 'nursery.plan', $nursery->area) || $this->access->may($request->user(), 'nursery.release', $nursery->area))],
        ]);
    }

    public function addSeed(Request $request, Nursery $nursery): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'nursery.plan', $nursery->area), 404);
        $data = $request->validate([
            'crop' => 'required|uuid|exists:crops,id', 'variety' => 'nullable|string|max:60', 'supplier' => 'nullable|string|max:80', 'number' => 'required|string|max:60', 'seeds' => 'required|integer|between:1,100000000', 'percent' => 'nullable|integer|between:1,100', 'best' => 'nullable|date_format:Y-m-d',
        ], ['crop.*' => 'Choose a crop.', 'number.*' => 'Copy the number on the packet.', 'seeds.*' => 'Write how many seeds came.', 'percent.*' => 'Copy the percent from the packet, from 1 to 100.', 'best.*' => 'Choose the day on the packet.', '*.*' => 'Write less.']);
        $this->growing->addLot($request->user(), $nursery, ['crop_id' => $data['crop'], 'variety' => $data['variety'] ?? null, 'supplier' => $data['supplier'] ?? null, 'number' => trim($data['number']), 'seeds' => (int) $data['seeds'], 'percent' => isset($data['percent']) ? (int) $data['percent'] : null, 'best_before' => $data['best'] ?? null]);

        return back()->with('notice', 'The seed is in the store');
    }

    public function closeSeed(Request $request, SeedLot $lot): RedirectResponse
    {
        $bad = $request->boolean('bad');
        $area = $lot->nursery->area;
        abort_unless($this->access->may($request->user(), 'nursery.plan', $area) || ($bad && $this->access->may($request->user(), 'nursery.release', $area)), 404);
        $stopped = $this->growing->closeLot($request->user(), $lot, $bad);

        return back()->with('notice', $bad ? "Stopped. {$stopped} ".($stopped === 1 ? 'batch' : 'batches').' cannot leave' : 'The seed is gone from the store');
    }

    /** What each region has, and who can help whom. A ward sees the region it gets its seedlings from. */
    public function stock(Request $request, Plan $plan): Response
    {
        $me = $request->user();
        $paths = array_values(array_unique(array_merge(...array_map(fn (string $right): array => $this->access->where($me, $right), NurseryController::RIGHTS))));
        $areas = Area::query()->whereIn('path', $paths)->orderByRaw('length(path)')->get();
        $area = $request->query('area') === null ? $areas->first() : Area::findOrFail($request->query('area'));
        abort_if($area === null, 403);
        abort_unless(collect($paths)->contains(fn (string $path): bool => $area->isIn($path)), 404);
        $regions = Area::query()->where('level', 'region')->whereNull('closed_at')->where(fn ($query) => $query->where('path', 'like', $area->path.'%')->orWhereRaw("? LIKE path || '%'", [$area->path]))->orderByRaw('length(name), name')->limit(500)->get();
        $all = $plan->ofMany(array_values($regions->modelKeys()));
        $names = $regions->pluck('name', 'id');
        $line = $area->line()->filter(fn (Area $one): bool => collect($paths)->contains(fn (string $path): bool => $one->isIn($path)));

        return Inertia::render('nursery/Stock', [
            'area' => ['id' => $area->id, 'name' => $area->name, 'level' => $area->level], 'line' => $line->values()->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name]),
            'regions' => $regions->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name, 'crops' => array_map(fn (array $crop): array => array_diff_key($crop, ['weeks' => 1, 'sow' => 1, 'over' => 1, 'gaps' => 1, 'open' => 1, 'seeds' => 1]), $all[$one->id] ?? [])]),
            'helps' => array_map(fn (array $one): array => [...$one, 'from' => $names[$one['from']], 'to' => $names[$one['to']]], array_slice(Plan::helps($all), 0, 200)),
        ]);
    }

    public function start(StartContent $content): RedirectResponse
    {
        $added = $content->add();

        return back()->with('notice', $added === 0 ? 'Everything was here already' : 'Added as drafts. Ask somebody who knows nurseries to read them');
    }

    public function way(Request $request, Way $way, History $history): RedirectResponse
    {
        $data = $request->validate([
            'cells' => 'required|integer|between:1,1000', 'sprout_days' => 'required|integer|between:1,365', 'sprout_percent' => 'required|integer|between:1,100', 'ready_days' => 'required|integer|gt:sprout_days|max:2000', 'harden_days' => 'required|integer|between:0,90', 'hold_days' => 'required|integer|between:1,730', 'feed_every' => 'nullable|integer|between:1,90',
        ], ['ready_days.*' => 'Write the days until they can leave. It is more than the days to come up.', '*.*' => 'Write a number.']);
        DB::transaction(function () use ($way, $data, $history): void {
            // New numbers are a draft again until somebody reads them. Batches that grow keep their own.
            $way->update([...array_map(fn ($one) => $one === null ? null : (int) $one, $data), 'published_at' => null, 'checked_by' => null]);
            $history->record('growing-times.changed', 'growing-times', $way->id, $way->crop->name['en'], after: $data);
        });

        return back()->with('notice', 'Saved as a draft. Somebody who knows nurseries opens it');
    }

    public function open(Request $request, Way $way, History $history): RedirectResponse
    {
        $data = $request->validate(['checkedBy' => 'required|string|max:120'], ['checkedBy.*' => 'Write who checked this.']);
        DB::transaction(function () use ($way, $data, $history): void {
            $way->update(['published_at' => now(), 'checked_by' => trim($data['checkedBy'])]);
            $history->record('growing-times.opened', 'growing-times', $way->id, $way->crop->name['en'], after: ['checked by' => trim($data['checkedBy'])]);
        });

        return back()->with('notice', 'The plan can use this now');
    }
}
