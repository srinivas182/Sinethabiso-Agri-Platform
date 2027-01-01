<?php

namespace Modules\Weighing;

use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\Support\Code;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Food that leaves together, and the way back to every farm. */
class LotsController
{
    public function __construct(private readonly Access $access) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $see = array_values(array_unique([...$this->access->where($user, 'farmers.see'), ...$this->access->where($user, 'weights.correct')]));
        $load = array_values(array_unique([...$this->access->where($user, 'weights.write'), ...$this->access->where($user, 'weights.correct')]));
        $ready = Weighing::query()->where(fn ($query) => Area::below($query, $load, 'weighings.area_path'))->where('weighed_on', '>=', today()->subDays(Scale::LOT_DAYS)->toDateString())
            ->whereIn('grade', ['A', 'B', 'C'])->whereNull('lot')->whereNull('cancelled_at')
            ->leftJoin('weigh_points', 'weigh_points.id', '=', 'weighings.point_id')->join('areas', 'areas.id', '=', 'weighings.area_id')
            ->groupBy('weighings.area_id', 'areas.name', 'weighings.point_id', 'weigh_points.name', 'product', 'picture', 'unit', 'grade')
            ->selectRaw("weighings.area_id AS ward, areas.name AS ward_name, weighings.point_id AS point, weigh_points.name AS point_name, product, picture, unit, grade, max(weighings.name->>'en') AS called, sum(net) AS total, count(*) AS slips, count(DISTINCT farmer_id) AS farms, min(weighed_on) AS oldest")
            ->orderBy('oldest')->orderBy('called')->orderBy('grade')->limit(100)->toBase()->get();
        $lots = Lot::query()->where(fn ($query) => Area::below($query, $see, 'lots.area_path'))->orderByDesc('created_at')->orderByDesc('number')->cursorPaginate(30);

        return Inertia::render('weighing/Loads', [
            'ready' => $ready->map(fn (object $one) => ['ward' => $one->ward, 'wardName' => $one->ward_name, 'point' => $one->point, 'pointName' => $one->point_name ?? 'At the farm', 'product' => $one->product, 'name' => $one->called, 'picture' => $one->picture, 'unit' => $one->unit, 'grade' => $one->grade, 'net' => (float) $one->total, 'slips' => (int) $one->slips, 'farms' => (int) $one->farms, 'oldest' => $one->oldest]),
            'loads' => array_map(fn (Lot $one) => $one->toPage(), $lots->items()), 'next' => $lots->nextPageUrl(),
        ]);
    }

    public function store(Request $request, Scale $scale): RedirectResponse
    {
        $data = $request->validate(['ward' => 'required|uuid', 'point' => 'nullable|uuid', 'product' => 'required|string|max:60', 'grade' => ['required', Rule::in(['A', 'B', 'C'])]], ['*.*' => 'Choose what is loaded.']);
        $ward = Area::where('level', 'ward')->findOrFail($data['ward']);
        abort_unless($this->access->may($request->user(), 'weights.write', $ward) || $this->access->may($request->user(), 'weights.correct', $ward), 404);
        try {
            $lot = $scale->load($request->user(), $ward, isset($data['point']) ? Point::where('area_id', $ward->id)->findOrFail($data['point']) : null, $data['product'], $data['grade']);
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['load' => $wrong->getMessage()]);
        }

        return redirect("/hq/weighing/loads/{$lot->number}");
    }

    public function show(Request $request, string $lot): Response
    {
        $lot = Lot::with(['area', 'point'])->findOrFail(strtoupper($lot));
        abort_unless($this->access->may($request->user(), 'farmers.see', $lot->area) || $this->access->may($request->user(), 'weights.correct', $lot->area), 404);
        $from = $lot->created_at->copy()->subDays(Scale::LOT_DAYS + 1)->toDateString();
        $slips = Weighing::query()->with('farmer')->where('lot', $lot->number)->whereBetween('weighed_on', [$from, $lot->created_at->copy()->addDay()->toDateString()])->orderBy('weighed_on')->orderBy('number')->limit(1000)->get();
        $link = url("/slip/{$lot->number}");

        return Inertia::render('weighing/Load', [
            'load' => [...$lot->toPage(), 'ward' => $lot->area->name, 'point' => $lot->point->name ?? null],
            'slips' => $slips->map(fn (Weighing $one) => ['number' => $one->number, 'day' => $one->weighed_on->toDateString(), 'net' => (float) $one->net, 'farmer' => ['id' => $one->farmer->id, 'name' => $one->farmer->name, 'phone' => $one->farmer->phone]]),
            'code' => Code::of($link), 'link' => $link,
        ]);
    }
}
