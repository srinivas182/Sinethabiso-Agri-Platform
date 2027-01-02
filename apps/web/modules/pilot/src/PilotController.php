<?php

namespace Modules\Pilot;

use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\Start\Setup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The pilot on one page: what is still missing before the start, and then how it goes. */
class PilotController
{
    public function __construct(private readonly Pilots $pilots, private readonly Access $access) {}

    public function index(Request $request, Count $count, Setup $setup): Response
    {
        $me = $request->user();
        $leads = $this->access->may($me, 'goals.manage');
        $pilot = $this->pilots->open() ?? ($request->boolean('new') ? null : $this->pilots->last());
        $wards = $pilot === null ? [] : $this->pilots->wards($pilot, $leads ? null : $this->access->where($me, 'reports.see'));
        abort_if(! $leads && $wards === [], 404);
        $weeks = $pilot === null || $pilot->state === 'plan' ? [] : $count->weeks($pilot);

        return Inertia::render('pilot/Index', [
            'pilot' => $pilot?->toPage(), 'wards' => $wards, 'steps' => array_map(fn (array $one, string $key): array => ['key' => $key, 'name' => $one[0], 'text' => $one[1], 'picture' => $one[2], 'auto' => $one[3]], Pilots::STEPS, array_keys(Pilots::STEPS)),
            'goals' => array_map(fn (array $one): string => $one[0], Count::GOALS), 'least' => array_map(fn (array $one): int => $one[2], Count::GOALS), 'weeks' => $weeks,
            'advice' => $pilot === null || $pilot->state === 'plan' ? null : Advice::of($pilot->goals, $weeks), 'said' => $weeks === [] ? null : $count->said($pilot, $weeks[0]['week']),
            'troubles' => array_map(fn (array $one): array => ['name' => $one[0], 'picture' => $one[1]], Pilots::TROUBLES), 'decisions' => Pilots::DECISIONS, 'leads' => $leads,
            'needs' => $leads && ($pilot === null || $pilot->state === 'plan') ? count(array_filter($setup->needs(), fn (array $one): bool => ! $one['done'])) : 0,
            'choose' => $leads && ($pilot === null || $pilot->state === 'over') ? $this->choose((string) $request->query('find', '')) : [], 'find' => (string) $request->query('find', ''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:80', 'wards' => 'required|array|min:1|max:30', 'wards.*' => 'uuid', 'weeks' => 'required|integer|between:4,26'], ['name.*' => 'Give it a name.', 'wards.*' => 'Choose 1 to 30 wards.', 'weeks.*' => 'From 4 to 26 weeks.']);
        $this->pilots->plan($request->user(), trim($data['name']), array_values($data['wards']), (int) $data['weeks']);

        return redirect('/hq/pilot')->with('notice', 'The pilot is planned');
    }

    public function goals(Request $request, Pilot $pilot): RedirectResponse
    {
        $rules = ['why' => 'required|string|min:3|max:300'];
        foreach (array_keys(Count::GOALS) as $key) {
            $rules["goals.{$key}"] = 'required|integer|between:10,100';
        }
        $data = $request->validate($rules, ['why.*' => 'Write why.', 'goals.*' => 'From 10 to 100.']);
        $this->pilots->goals($request->user(), $pilot, array_map(intval(...), $data['goals']), $data['why']);

        return back()->with('notice', 'The goals are saved');
    }

    public function step(Request $request, Pilot $pilot, Area $area, string $step): RedirectResponse
    {
        $me = $request->user();
        abort_unless($this->access->may($me, 'goals.manage') || $this->access->may($me, 'reports.see', $area), 404);
        $this->pilots->tick($me, $pilot, $area, $step, $request->validate(['done' => 'required|boolean'])['done'] ? true : false);

        return back();
    }

    public function start(Request $request, Pilot $pilot, Setup $setup): RedirectResponse
    {
        $why = $request->validate(['why' => 'nullable|string|min:5|max:300'], ['why.*' => 'Write a whole sentence.'])['why'] ?? null;
        $missing = count(array_filter($setup->needs(), fn (array $one): bool => ! $one['done']));
        foreach ($this->pilots->wards($pilot) as $one) {
            $missing += count(Pilots::STEPS) - $one['done'];
        }
        $this->pilots->start($request->user(), $pilot, $why, $missing);

        return back()->with('notice', 'The pilot runs');
    }

    public function decide(Request $request, Pilot $pilot): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(array_keys(Pilots::DECISIONS))], 'why' => 'required|string|min:10|max:500'], ['decision.*' => 'Choose one.', 'why.*' => 'Write why, in a whole sentence.']);
        $this->pilots->decide($request->user(), $pilot, $data['decision'], $data['why']);

        return back()->with('notice', 'This is decided');
    }

    /** @return list<array{id: string, name: string, above: string}> */
    private function choose(string $find): array
    {
        return array_values(DB::table('areas')->join('areas AS above', 'above.id', '=', 'areas.parent_id')->where('areas.level', 'ward')->whereNull('areas.closed_at')
            ->when($find !== '', fn ($query) => $query->where(fn ($some) => $some->where('areas.name', 'ilike', '%'.addcslashes($find, '%_\\').'%')->orWhere('above.name', 'ilike', '%'.addcslashes($find, '%_\\').'%')))
            ->orderBy('above.name')->orderBy('areas.name')->limit(40)->get(['areas.id', 'areas.name', 'above.name AS above'])->map(fn (object $one): array => ['id' => $one->id, 'name' => $one->name, 'above' => $one->above])->all());
    }
}
