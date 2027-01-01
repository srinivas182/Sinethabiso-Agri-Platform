<?php

namespace Modules\Livestock;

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

/** The animals of one farmer, and the problems that wait for the office. */
class AnimalsController
{
    public function __construct(private readonly Animals $animals, private readonly Access $access) {}

    public function show(Request $request, Farmer $farmer): Response|RedirectResponse
    {
        if ($farmer->merged_into !== null) {
            return redirect("/hq/farmers/{$farmer->merged_into}/animals");
        }
        abort_unless($this->access->may($request->user(), 'farmers.see', $farmer->area), 404);

        return Inertia::render('animals/Farm', [
            'farmer' => ['id' => $farmer->id, 'name' => $farmer->name, 'area' => $farmer->area->name, 'farms' => $farmer->farms],
            'groups' => $this->animals->of([$farmer->id], 12)[$farmer->id] ?? [],
            'kinds' => Kind::query()->orderBy('created_at')->orderBy('id')->get()->map(fn (Kind $one) => $one->toPage()),
            'medicines' => DB::table('medicines')->whereNull('closed_at')->orderBy('name')->limit(500)->get(['name', 'wait_eggs AS waitEggs', 'wait_meat AS waitMeat']),
            'write' => $farmer->left_at === null && $this->access->may($request->user(), 'farmers.write', $farmer->area), 'today' => today()->toDateString(),
        ]);
    }

    public function add(Request $request, Farmer $farmer): RedirectResponse
    {
        $this->mustWrite($request, $farmer);
        $data = $request->validate(Answers::rules('add'), Answers::SAY);
        $this->animals->add($request->user(), $farmer, Kind::findOrFail($data['animals']), ['name' => $data['name'] ?? null, 'number' => (int) $data['number'], 'weeks' => (int) ($data['weeks'] ?? 0), 'day' => Answers::day($data['day'])]);

        return back()->with('notice', 'Saved');
    }

    public function change(Request $request, Group $group): RedirectResponse
    {
        $this->mustWrite($request, $group->farmer);
        $this->animals->recount($request->user(), $group, (int) $request->validate(['number' => 'required|integer|between:0,1000000'], Answers::SAY)['number']);

        return back()->with('notice', 'Saved');
    }

    public function day(Request $request, Group $group): RedirectResponse
    {
        $this->mustWrite($request, $group->farmer);

        return back()->with('notice', match ($this->keepDay($request, $group)) {
            'throw-away' => 'Saved. There is medicine in these eggs: do not eat or sell them',
            'too-early' => 'Saved. This was too early after a medicine: do not eat or sell it',
            'deaths' => 'Saved. Too many died this week. The office sees it now',
            default => 'Saved',
        });
    }

    public function medicine(Request $request, Group $group): RedirectResponse
    {
        $this->mustWrite($request, $group->farmer);
        $data = $request->validate(Answers::rules('medicine', $group), Answers::SAY);
        $this->animals->medicine($request->user(), $group, $data['kind'], Answers::day($data['day']), ['medicine' => $data['medicine'], 'waitEggs' => isset($data['waitEggs']) ? (int) $data['waitEggs'] : null, 'waitMeat' => (int) $data['waitMeat']]);

        return back()->with('notice', 'Saved');
    }

    public function problem(Request $request, Group $group, Pictures $pictures): RedirectResponse
    {
        $this->mustWrite($request, $group->farmer);
        $this->keepProblem($request, $group, $pictures);

        return back()->with('notice', 'The office sees it now');
    }

    public function end(Request $request, Group $group): RedirectResponse
    {
        $this->mustWrite($request, $group->farmer);
        $this->animals->end($request->user(), $group, $request->validate(Answers::rules('end'), Answers::SAY)['reason']);

        return back()->with('notice', 'It is finished');
    }

    public function problems(Request $request): Response
    {
        $paths = $this->access->where($request->user(), 'farmers.see');
        $done = $request->query('show') === 'done';
        $problems = Problem::query()->with(['farmer.area', 'group.kind'])
            ->where(function ($query) use ($paths): void {
                $query->whereRaw('false');
                foreach ($paths as $path) {
                    $query->orWhere('area_path', 'like', $path.'%');
                }
            })
            ->when($done, fn ($query) => $query->whereNotNull('closed_at')->orderByDesc('created_at')->orderByDesc('id'), fn ($query) => $query->whereNull('closed_at')->orderBy('created_at')->orderBy('id'))
            ->cursorPaginate(20)->withQueryString();

        return Inertia::render('animals/Problems', [
            'problems' => array_map(fn (Problem $one) => [
                'id' => $one->id, 'kind' => $one->kind, 'note' => $one->note, 'photo' => $one->photo_path === null ? null : "/hq/animals/problems/{$one->id}/photo?".substr(md5($one->photo_path), 0, 8),
                'answer' => $one->answer, 'by' => $one->answered_by, 'at' => $one->created_at->toIso8601String(), 'animals' => $one->group->kind->name['en'], 'picture' => $one->group->kind->picture, 'number' => $one->group->number,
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
        $this->animals->answer($request->user(), $problem, $data['answer'], (bool) $data['solved']);

        return back()->with('notice', 'The farmer sees your answer');
    }

    public function photo(Request $request, Problem $problem): StreamedResponse
    {
        abort_unless($this->access->may($request->user(), 'farmers.see', $problem->farmer->area) || $problem->farmer->user_id === $request->user()->id, 404);
        abort_if($problem->photo_path === null || ! Storage::exists($problem->photo_path), 404);

        return Storage::response($problem->photo_path, 'animal.jpg', ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=3600']);
    }

    public function closeAlarm(Request $request, Alarm $alarm): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'farmers.write', $alarm->area) && $alarm->closed_at === null, 404);
        $this->animals->closeAlarm($request->user(), $alarm, $request->validate(['done' => 'required|string|max:400'], ['done.*' => 'Write what was done.'])['done']);

        return back()->with('notice', 'The alarm is closed');
    }

    public function keepDay(Request $request, Group $group): ?string
    {
        $data = $request->validate(Answers::rules('day', $group), Answers::SAY);
        $wrong = Answers::wrong($group, $data);
        if ($wrong !== null) {
            throw ValidationException::withMessages(['count' => $wrong]);
        }

        return $this->animals->day($request->user(), $group, $data['kind'], Answers::day($data['day']), $data);
    }

    public function keepProblem(Request $request, Group $group, Pictures $pictures): void
    {
        $data = $request->validate([...Answers::rules('problem', $group), 'photo' => 'nullable|file|max:12288'], ['photo.*' => 'This photo cannot be used. Take it again.', ...Answers::SAY]);
        $path = null;
        if ($request->file('photo') instanceof UploadedFile) {
            $path = $pictures->keep($request->file('photo'), 'animals', 1080) ?? throw ValidationException::withMessages(['photo' => 'This photo cannot be used. Take it again.']);
        }
        $this->animals->problem($request->user(), $group, $data['kind'], $data['note'] ?? null, photo: $path);
    }

    private function mustWrite(Request $request, Farmer $farmer): void
    {
        abort_unless($farmer->left_at === null && $farmer->merged_into === null && $this->access->may($request->user(), 'farmers.write', $farmer->area), 404);
    }
}
