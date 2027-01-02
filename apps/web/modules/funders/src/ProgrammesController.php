<?php

namespace Modules\Funders;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProgrammesController
{
    public function __construct(private readonly History $history, private readonly Access $access) {}

    /** The office makes programmes. */
    public function index(): Response
    {
        return Inertia::render('funders/Index', [
            'programmes' => Programme::query()->with('areas')->orderByRaw('closed_at IS NOT NULL, to_on DESC, id')->limit(200)->get()->map(fn (Programme $one): array => $one->toPage()),
            'form' => $this->form(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $programme = $this->save($request, new Programme);

        return redirect("/hq/funders/{$programme->id}");
    }

    public function update(Request $request, Programme $programme): RedirectResponse
    {
        $this->save($request, $programme);

        return back()->with('notice', 'Saved. The numbers come in a moment');
    }

    public function show(Request $request, Programme $programme): Response
    {
        return Inertia::render('funders/Show', [
            'programme' => $programme->load('areas')->toPage(), 'form' => $this->form(), 'areaIds' => $programme->areas->modelKeys(), 'peopleIds' => $programme->people()->pluck('users.id'),
            'links' => $programme->links()->orderByDesc('created_at')->limit(50)->get()->map(fn (Link $one): array => ['id' => $one->id, 'for' => $one->for, 'ends' => $one->ends_on->toDateString(), 'opened' => $one->opened, 'last' => $one->opened_at?->toIso8601String(), 'works' => $one->works(), 'by' => $one->made_by]),
            'made' => $request->session()->get('link'), 'goalKinds' => Programme::GOALS,
        ]);
    }

    /** The address is shown once. We keep only its print. */
    public function link(Request $request, Programme $programme): RedirectResponse
    {
        $data = $request->validate(['for' => 'required|string|max:120', 'days' => ['required', Rule::in([7, 30, 90, 365])]], ['for.*' => 'Write who gets it.', 'days.*' => 'Choose for how long.']);
        $token = Str::random(40);
        DB::transaction(function () use ($programme, $data, $token, $request): void {
            $link = $programme->links()->create(['for' => $data['for'], 'hash' => hash('sha256', $token), 'ends_on' => today()->addDays((int) $data['days']), 'made_by' => $request->user()->name]);
            $this->history->record('funders.link', 'programme', $programme->id, $programme->name, after: ['for' => $link->for, 'until' => $link->ends_on->toDateString()]);
        });

        return back()->with('link', url("/results/{$token}"));
    }

    public function stop(Programme $programme, Link $link): RedirectResponse
    {
        abort_unless($link->programme_id === $programme->id, 404);
        DB::transaction(function () use ($programme, $link): void {
            $link->update(['stopped_at' => $link->stopped_at ?? now()]);
            $this->history->record('funders.stopped', 'programme', $programme->id, $programme->name, after: ['for' => $link->for]);
        });

        return back()->with('notice', 'This address opens nothing any more');
    }

    /** A funder with an account sees the own programmes, and nobody else's. */
    public function mine(Request $request): Response|RedirectResponse
    {
        $all = $this->of($request->user());
        if (count($all) === 1) {
            return redirect("/results/programme/{$all[0]['id']}");
        }

        return Inertia::render('funders/Mine', ['programmes' => $all]);
    }

    public function results(Request $request, Programme $programme): Response
    {
        $me = $request->user();
        abort_unless($this->access->may($me, 'goals.manage') || $programme->people()->whereKey($me->id)->exists(), 404);

        return Inertia::render('funders/Results', ['programme' => $programme->load('areas')->toPage(), 'goalKinds' => Programme::GOALS, 'until' => null, 'home' => true]);
    }

    public function open(string $token): Response
    {
        $link = Link::query()->with('programme.areas')->where('hash', hash('sha256', $token))->first();
        if ($link === null || ! $link->works()) {
            return Inertia::render('funders/Over');
        }
        Link::whereKey($link->id)->update(['opened' => DB::raw('opened + 1'), 'opened_at' => now()]);

        return Inertia::render('funders/Results', ['programme' => $link->programme->toPage(), 'goalKinds' => Programme::GOALS, 'until' => $link->ends_on->toDateString(), 'home' => false]);
    }

    private function save(Request $request, Programme $programme): Programme
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'funder' => 'required|string|max:120', 'about' => 'nullable|string|max:400', 'from' => 'required|date', 'to' => 'required|date|after:from', 'areas' => 'required|array|min:1|max:200', 'areas.*' => 'uuid|exists:areas,id',
            'people' => 'array|max:50', 'people.*' => ['uuid', Rule::in(array_column($this->form()['people'], 'id'))], 'goals' => 'array:'.implode(',', array_keys(Programme::GOALS)), 'goals.*' => 'nullable|integer|between:0,2000000000', 'closed' => 'boolean',
        ], ['name.*' => 'Write a name.', 'funder.*' => 'Who pays for it?', 'from.*' => 'From which day?', 'to.*' => 'The last day comes after the first.', 'areas.*' => 'Choose where.', 'goals.*' => 'Write a whole number.', 'people.*' => 'Choose somebody with the role Funder.', 'about.*' => 'Use fewer words.']);
        DB::transaction(function () use ($programme, $data): void {
            $new = ! $programme->exists;
            $programme->fill(['name' => $data['name'], 'funder' => $data['funder'], 'about' => $data['about'] ?? null, 'from_on' => $data['from'], 'to_on' => $data['to'], 'goals' => array_map('intval', array_filter($data['goals'] ?? [], fn ($one): bool => $one !== null)), 'closed_at' => ($data['closed'] ?? false) ? ($programme->closed_at ?? now()) : null])->save();
            $programme->areas()->sync($data['areas']);
            $programme->people()->sync($data['people'] ?? []);
            $this->history->record($new ? 'funders.added' : 'funders.changed', 'programme', $programme->id, $programme->name, after: ['areas' => count($data['areas'])]);
        });
        CountProgramme::dispatch($programme->id)->afterCommit();

        return $programme;
    }

    /** @return list<array<string, mixed>> */
    private function of(User $me): array
    {
        return array_values(Programme::query()->with('areas')->when(! $this->access->may($me, 'goals.manage'), fn ($query) => $query->whereHas('people', fn ($some) => $some->whereKey($me->id)))->orderByDesc('to_on')->limit(100)->get()->map(fn (Programme $one): array => $one->toPage())->all());
    }

    /** @return array{areas: list<array<string, string>>, people: list<array<string, string>>} */
    private function form(): array
    {
        return [
            'areas' => array_values(Area::query()->whereIn('level', ['nation', 'province', 'region'])->whereNull('closed_at')->orderByRaw('path')->limit(600)->get()->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name, 'level' => $one->level])->all()),
            'people' => array_values(Assignment::query()->now()->where('role', 'funder')->with('user')->limit(200)->get()->map(fn (Assignment $one): array => ['id' => $one->user_id, 'name' => $one->user->name])->unique('id')->all()),
        ];
    }
}
