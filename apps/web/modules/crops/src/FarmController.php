<?php

namespace Modules\Crops;

use App\Platform\Field\FieldParts;
use App\Platform\People\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;
use Modules\Farmers\Pictures;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The farm of one farmer, for the office and the field. */
class FarmController
{
    public function __construct(private readonly Farm $farm, private readonly Access $access) {}

    public function show(Request $request, Farmer $farmer): Response|RedirectResponse
    {
        if ($farmer->merged_into !== null) {
            return redirect("/hq/farmers/{$farmer->merged_into}/farm");
        }
        abort_unless($this->access->may($request->user(), 'farmers.see', $farmer->area), 404);

        return Inertia::render('crops/Farm', [
            'farmer' => ['id' => $farmer->id, 'name' => $farmer->name, 'area' => $farmer->area->name],
            'farm' => $this->farm->of([$farmer->id], 12)[$farmer->id] ?? ['plots' => [], 'plantings' => []],
            'crops' => Crop::query()->orderBy('created_at')->orderBy('id')->get()->map(fn (Crop $one) => $one->toPage()),
            'sprays' => DB::table('sprays')->whereNull('closed_at')->orderBy('name')->limit(500)->get(['name', 'wait_days AS wait']),
            'write' => $farmer->left_at === null && $this->access->may($request->user(), 'farmers.write', $farmer->area), 'today' => today()->toDateString(),
        ]);
    }

    public function plot(Request $request, Farmer $farmer): RedirectResponse
    {
        $this->mustWrite($request, $farmer);
        $this->farm->addPlot($request->user(), $farmer, $request->validate(Answers::rules('plot'), Answers::SAY));

        return back()->with('notice', 'The plot is saved');
    }

    public function closePlot(Request $request, Farmer $farmer, Plot $plot): RedirectResponse
    {
        $this->mustWrite($request, $farmer);
        abort_if($plot->farmer_id !== $farmer->id, 404);
        if (Planting::where('plot_id', $plot->id)->whereNull('ended_on')->exists()) {
            throw ValidationException::withMessages(['plot' => 'Something still grows here. Finish that first.']);
        }
        $this->farm->closePlot($request->user(), $farmer, $plot);

        return back()->with('notice', 'The plot is gone from the list');
    }

    public function plant(Request $request, Farmer $farmer): RedirectResponse
    {
        $this->mustWrite($request, $farmer);
        $data = $request->validate(Answers::rules('planting'), Answers::SAY);
        $plot = isset($data['plot']) ? Plot::where('farmer_id', $farmer->id)->findOrFail($data['plot']) : null;
        $this->farm->plant($request->user(), $farmer, Crop::findOrFail($data['crop']), [
            'plot_id' => $plot?->id, 'variety' => $data['variety'] ?? null, 'planted_on' => Answers::day($data['day'])->toDateString(), 'plants' => $data['plants'] ?? null,
        ]);

        return back()->with('notice', 'The planting is saved');
    }

    public function change(Request $request, Planting $planting): RedirectResponse
    {
        $this->mustWrite($request, $planting->farmer);
        $this->farm->change($request->user(), $planting, $request->validate(['plants' => 'sometimes|nullable|integer|between:1,1000000', 'lost' => 'sometimes|integer|between:0,100'], Answers::SAY));

        return back()->with('notice', 'Saved');
    }

    public function care(Request $request, Planting $planting): RedirectResponse
    {
        $this->mustWrite($request, $planting->farmer);
        $data = $request->validate(Answers::rules('care'), Answers::SAY);
        $this->farm->care($request->user(), $planting, $data['kind'], Answers::day($data['day']), ['spray' => $data['spray'] ?? null, 'wait' => isset($data['wait']) ? (int) $data['wait'] : null]);

        return back()->with('notice', $planting->refresh()->safe_on?->gt(today()) ? 'Saved. Do not pick before '.$planting->safe_on->format('j F') : 'Saved');
    }

    public function harvest(Request $request, Planting $planting): RedirectResponse
    {
        $this->mustWrite($request, $planting->farmer);
        $data = $request->validate(Answers::rules('harvest'), Answers::SAY);
        $early = $this->farm->harvest($request->user(), $planting, (float) $data['kg'], Answers::day($data['day']));

        return back()->with('notice', $early ? 'Saved. This was too early after a spray: do not eat or sell it' : 'The harvest is saved');
    }

    public function problem(Request $request, Planting $planting, Pictures $pictures): RedirectResponse
    {
        $this->mustWrite($request, $planting->farmer);
        $this->keepProblem($request, $planting, $pictures);

        return back()->with('notice', 'The office sees it now');
    }

    public function end(Request $request, Planting $planting): RedirectResponse
    {
        $this->mustWrite($request, $planting->farmer);
        $this->farm->end($request->user(), $planting, $request->validate(Answers::rules('end'), Answers::SAY)['reason']);

        return back()->with('notice', 'The planting is finished');
    }

    public function problems(Request $request, FieldParts $parts): Response
    {
        $paths = $this->access->where($request->user(), 'farmers.see');
        $done = $request->query('show') === 'done';
        $problems = Problem::query()->with(['farmer.area', 'planting.crop'])
            ->where(function ($query) use ($paths): void {
                $query->whereRaw('false');
                foreach ($paths as $path) {
                    $query->orWhere('area_path', 'like', $path.'%');
                }
            })
            ->when($done, fn ($query) => $query->whereNotNull('closed_at')->orderByDesc('created_at')->orderByDesc('id'), fn ($query) => $query->whereNull('closed_at')->orderBy('created_at')->orderBy('id'))
            ->cursorPaginate(20)->withQueryString();

        $beside = $parts->besideOf(array_values($problems->items()));

        return Inertia::render('crops/Problems', [
            'problems' => array_map(fn (Problem $one) => [
                'ai' => $beside[$one->id] ?? null, 'id' => $one->id, 'kind' => $one->kind, 'note' => $one->note, 'photo' => $one->photo_path === null ? null : "/hq/crops/problems/{$one->id}/photo?".substr(md5($one->photo_path), 0, 8),
                'answer' => $one->answer, 'by' => $one->answered_by, 'at' => $one->created_at->toIso8601String(), 'crop' => $one->planting->crop->name['en'], 'picture' => $one->planting->crop->picture,
                'farmer' => ['id' => $one->farmer->id, 'name' => $one->farmer->name, 'area' => $one->farmer->area->name, 'phone' => $one->farmer->phone],
                'write' => $this->access->may($request->user(), 'farmers.write', $one->farmer->area),
            ], $problems->items()),
            'next' => $problems->nextPageUrl(), 'done' => $done,
        ]);
    }

    public function answer(Request $request, Problem $problem): RedirectResponse
    {
        $this->mustWrite($request, $problem->farmer);
        $data = $request->validate(['answer' => 'required|string|max:400', 'solved' => 'required|boolean'], ['answer.*' => 'Write what the farmer can do.']);
        $this->farm->answer($request->user(), $problem, $data['answer'], (bool) $data['solved']);

        return back()->with('notice', 'The farmer sees your answer');
    }

    public function photo(Request $request, Problem $problem): StreamedResponse
    {
        abort_unless($this->access->may($request->user(), 'farmers.see', $problem->farmer->area) || $problem->farmer->user_id === $request->user()->id, 404);
        abort_if($problem->photo_path === null || ! Storage::exists($problem->photo_path), 404);

        return Storage::response($problem->photo_path, 'plant.jpg', ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=3600']);
    }

    public function keepProblem(Request $request, Planting $planting, Pictures $pictures): void
    {
        $data = $request->validate([...Answers::rules('problem'), 'photo' => 'nullable|file|max:12288'], ['photo.*' => 'This photo cannot be used. Take it again.', ...Answers::SAY]);
        $path = null;
        if ($request->file('photo') instanceof UploadedFile) {
            $path = $pictures->keep($request->file('photo'), 'problems', 1080) ?? throw ValidationException::withMessages(['photo' => 'This photo cannot be used. Take it again.']);
        }
        $this->farm->problem($request->user(), $planting, $data['kind'], $data['note'] ?? null, photo: $path);
    }

    private function mustWrite(Request $request, Farmer $farmer): void
    {
        abort_unless($farmer->left_at === null && $farmer->merged_into === null && $this->access->may($request->user(), 'farmers.write', $farmer->area), 404);
    }
}
