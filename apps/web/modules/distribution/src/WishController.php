<?php

namespace Modules\Distribution;

use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Crops\Crop;
use Modules\Farmers\Farmer;
use Modules\Nursery\Plan;

/** Wishes: of one farmer, of a ward, and on the farmer's own page. */
class WishController
{
    public function __construct(private readonly Giving $giving, private readonly Access $access, private readonly Things $things) {}

    /** The plants of one farmer, for who works with her. */
    public function farm(Request $request, Farmer $farmer, PhoneGiving $phone): Response
    {
        abort_unless($this->access->may($request->user(), 'farmers.see', $farmer->area), 404);

        return Inertia::render('distribution/Farm', [
            'farmer' => ['id' => $farmer->id, 'name' => $farmer->name, 'number' => $farmer->number], ...$phone->of([$farmer->id])[$farmer->id] ?? ['wishes' => [], 'plants' => []],
            'things' => array_values($this->things->all()), 'before' => (object) $this->before($farmer), 'deaths' => Giving::DEATHS, 'today' => today()->toDateString(), 'can' => ['write' => $this->access->may($request->user(), 'farmers.write', $farmer->area)],
        ]);
    }

    /**
     * What she planted the last time. A good first guess.
     *
     * @return array<string, int>
     */
    private function before(Farmer $farmer): array
    {
        return DB::table('plantings')->where('farmer_id', $farmer->id)->whereNotNull('plants')->orderBy('planted_on')->selectRaw("'crop:' || crop_id AS thing, plants")->pluck('plants', 'thing')->map(fn ($one): int => (int) $one)->all();
    }

    public function store(Request $request, Farmer $farmer): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'farmers.write', $farmer->area), 404);
        $data = $request->validate(Answers::rules('wish'), Answers::SAY);
        $this->try(fn () => $this->giving->wish($request->user(), $farmer, $data['thing'], $data['week'], (int) $data['asked']));

        return back()->with('notice', 'The wish is written down');
    }

    public function destroy(Request $request, Wish $wish): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'farmers.write', $wish->farmer->area), 404);
        $this->try(fn () => $this->giving->unwish($request->user(), $wish));

        return back()->with('notice', 'The wish is gone');
    }

    public function work(Request $request, Allotment $allotment, string $about): RedirectResponse
    {
        abort_unless($allotment->farmer !== null && $this->access->may($request->user(), 'farmers.write', $allotment->farmer->area), 404);
        $this->done($request, $allotment, $about);

        return back()->with('notice', 'Written down');
    }

    /** What the farmers of a ward wish for, and a button that tells the nursery. */
    public function ward(Request $request, Warnings $warnings): Response
    {
        $paths = $this->access->where($request->user(), 'farmers.see');
        $wards = Area::query()->where('level', 'ward')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $paths, 'areas.path'))->orderByRaw('length(name), name')->limit(500)->get();
        $ward = $wards->firstWhere('id', $request->query('ward')) ?? $wards->first();
        $rows = $ward === null ? [] : $warnings->unsent($ward, all: true);

        return Inertia::render('distribution/Wishes', [
            'wards' => $wards->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name]), 'ward' => $ward === null ? null : ['id' => $ward->id, 'name' => $ward->name],
            'wishes' => array_map(fn (object $one): array => [...array_diff_key($this->things->get($one->thing), ['months' => 1]), 'week' => $one->week, 'asked' => (int) $one->asked, 'farmers' => (int) $one->farmers, 'known' => (int) $one->known], $rows),
            'bad' => $ward === null ? [] : Allotment::query()->where('area_id', $ward->id)->where('state', 'given')->whereHas('batch', fn ($query) => $query->where('stopped_at', '>', now()->subDays(Warnings::REMIND)))->with(['farmer', 'batch'])->limit(300)->get()->map(fn (Allotment $one): array => ['id' => $one->farmer_id, 'name' => $one->farmer?->name, 'phone' => $one->farmer?->phone, 'what' => $this->things->get($one->thing)['name'], 'got' => $one->got]),
            'goal' => $ward === null ? [] : $this->goal($ward), 'can' => ['send' => $ward !== null && $this->access->may($request->user(), 'jobs.give', $ward)],
        ]);
    }

    public function agree(Request $request): RedirectResponse
    {
        $data = $request->validate(['ward' => 'required|uuid', 'thing' => 'required|string|max:50', 'week' => 'required|date_format:Y-m-d', 'plants' => 'required|integer|between:1,10000000'], ['plants.*' => 'Write how many plants.', ...Answers::SAY]);
        $ward = Area::where('level', 'ward')->findOrFail($data['ward']);
        abort_unless($this->access->may($request->user(), 'jobs.give', $ward), 404);
        $this->try(fn () => $this->giving->agree($request->user(), $ward, $data['thing'], $data['week'], (int) $data['plants']));

        return back()->with('notice', 'The nursery knows it now');
    }

    /**
     * How many plants the goals of this ward need, or its part of the goals of the area above. Only a hint.
     *
     * @return list<array{name: string, picture: string, plants: int, until: string}>
     */
    private function goal(Area $ward): array
    {
        $plans = DB::table('plans')->join('areas', 'areas.id', '=', 'plans.area_id')->where('to_on', '>=', today()->toDateString())->where('product', 'like', 'crop:%')->whereRaw("? LIKE areas.path || '%'", [$ward->path])->orderByRaw('length(areas.path) DESC')->get(['product', 'amount', 'to_on', 'areas.path'])->unique('product');
        if ($plans->isEmpty()) {
            return [];
        }
        $farmers = DB::table('ward_state')->whereIn('area_path', [$ward->path])->sum(DB::raw("(numbers->>'farmers')::int"));
        $crops = Crop::query()->whereIn('id', $plans->map(fn (object $one): string => substr($one->product, 5)))->get()->keyBy('id');
        $all = $of = [];
        foreach ($plans->unique('path')->pluck('path') as $path) {
            $of[$path] = (int) DB::table('ward_state')->where('area_path', 'like', $path.'%')->sum(DB::raw("(numbers->>'farmers')::int"));
        }
        foreach ($plans as $one) {
            $crop = $crops[substr($one->product, 5)] ?? null;
            if ($crop !== null && ! $crop->isTree() && (float) $crop->kg_per_plant > 0 && ($of[$one->path] ?? 0) > 0) {
                $all[] = ['name' => $crop->name['en'], 'picture' => $crop->picture, 'plants' => (int) (round($one->amount * $farmers / $of[$one->path] / (float) $crop->kg_per_plant / 10) * 10), 'until' => $one->to_on];
            }
        }

        return array_values(array_filter($all, fn (array $one): bool => $one['plants'] > 0));
    }

    /** The farmer herself. */
    public function mine(Request $request, PhoneGiving $phone, Languages $languages): Response
    {
        $farmer = $this->me($request);
        $wanted = $request->user()->language;
        $names = Crop::query()->pluck('name', 'id');
        $called = fn (string $thing, string $else): string => $names[substr($thing, 5)][$wanted] ?? $else;
        $all = $phone->of([$farmer->id])[$farmer->id] ?? ['wishes' => [], 'plants' => []];
        $month = today()->addWeeks(4)->month;

        return Inertia::render('distribution/Mine', [
            'pack' => $languages->pack(in_array($wanted, $languages->open('farmer'), true) ? $wanted : 'en', 'farmer'), 'number' => $farmer->number,
            'plants' => array_map(fn (array $one): array => [...$one, 'name' => $called($one['thing'], $one['name'])], $all['plants']),
            'wishes' => array_map(fn (array $one): array => [...$one, 'name' => $called($one['thing'], $this->things->get($one['thing'])['name']), 'picture' => $this->things->get($one['thing'])['picture']], $all['wishes']),
            // Six pictures are enough: what grows well in the next weeks comes first.
            'things' => collect($this->things->all())->filter(fn (array $one): bool => str_starts_with($one['key'], 'crop:'))->sortByDesc(fn (array $one): bool => in_array($month, $one['months'], true))->take(6)->values()->map(fn (array $one): array => ['key' => $one['key'], 'picture' => $one['picture'], 'name' => $called($one['key'], $one['name']), 'tree' => $one['step'] === 1]),
            'today' => today()->toDateString(),
        ]);
    }

    public function wishMine(Request $request): RedirectResponse
    {
        $data = $request->validate(['thing' => Answers::rules('wish')['thing'], 'asked' => 'required|integer|between:1,5000'], Answers::SAY);
        $this->try(fn () => $this->giving->wish($request->user(), $this->me($request), $data['thing'], Plan::monday()->addWeeks(Giving::WEEKS)->toDateString(), (int) $data['asked']));

        return back();
    }

    public function workMine(Request $request, Allotment $allotment, string $about): RedirectResponse
    {
        abort_unless($allotment->farmer_id === $this->me($request)->id, 404);
        $this->done($request, $allotment, $about);

        return back();
    }

    private function done(Request $request, Allotment $allotment, string $about): void
    {
        $data = $request->validate(Answers::rules($about), Answers::SAY);
        $this->try(fn () => $about === 'planted' ? $this->giving->planted($request->user(), $allotment, Carbon::parse($data['day'])->min(today())) : $this->giving->died($request->user(), $allotment, (int) $data['plants'], $data['why'] ?? 'other'));
    }

    private function me(Request $request): Farmer
    {
        return Farmer::query()->here()->where('user_id', $request->user()->id)->firstOrFail();
    }

    /** @param \Closure(): mixed $do */
    private function try(\Closure $do): void
    {
        try {
            $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['work' => $wrong->getMessage()]);
        }
    }
}
