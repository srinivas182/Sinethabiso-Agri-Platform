<?php

namespace Modules\Support;

use App\Models\User;
use App\Platform\Modules\ModuleManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;
use Modules\Privacy\Rights;

class DeskController
{
    public function __construct(private readonly Desk $desk) {}

    public function index(Request $request): Response
    {
        $me = $request->user();
        $done = $request->query('show') === 'done';
        $calls = Call::query()->when($done, fn ($query) => $query->where('state', 'done')->orderByDesc('created_at')->orderByDesc('id'), fn ($query) => $query->where('state', '<>', 'done')->orderBy('created_at')->orderBy('id'))->cursorPaginate(30)->withQueryString();

        return Inertia::render('support/Desk', [
            'calls' => array_map(fn (Call $one): array => [...$one->toPage(), 'mine' => $one->by_id === $me->id], $calls->items()), 'done' => $done, 'before' => $calls->previousPageUrl(), 'next' => $calls->nextPageUrl(),
            'waits' => Call::query()->where('state', 'open')->count(), 'minutes' => Look::MINUTES,
        ]);
    }

    public function take(Request $request, Call $call): RedirectResponse
    {
        $this->try(fn () => $this->desk->take($request->user(), $call));

        return back();
    }

    public function giveBack(Request $request, Call $call): RedirectResponse
    {
        $this->desk->giveBack($request->user(), $call);

        return back();
    }

    public function finish(Request $request, Call $call): RedirectResponse
    {
        $answer = $request->validate(['answer' => 'required|string|min:3|max:500'], ['answer.*' => 'Write in a few words what helped.'])['answer'];
        $this->try(fn () => $this->desk->finish($request->user(), $call, $answer));

        return back()->with('notice', 'Done');
    }

    public function find(Request $request): JsonResponse
    {
        $words = $request->validate(['words' => 'required|string|max:40'])['words'];
        try {
            return response()->json(['people' => $this->desk->find($request->user(), $words)]);
        } catch (Wrong $wrong) {
            return response()->json(['problem' => $wrong->getMessage()], 422);
        }
    }

    public function look(Request $request, User $person): RedirectResponse
    {
        $data = $request->validate(['question' => ['required', Rule::in(array_keys(Desk::QUESTIONS))], 'answer' => 'required|string|max:80', 'why' => 'required|string|min:3|max:200', 'yes' => 'accepted'],
            ['answer.*' => 'Write what the person says.', 'why.*' => 'Write why you look.', 'yes.*' => 'Ask the person first. Without a yes you see nothing.', 'question.*' => 'Choose a question.']);
        $look = $this->try(fn (): Look => $this->desk->look($request->user(), $person, $data['question'], $data['answer'], $data['why']));

        return redirect("/hq/support/looks/{$look->id}");
    }

    public function show(Request $request, Look $look, ModuleManager $modules): Response
    {
        $this->mine($request, $look);

        return Inertia::render('support/Look', ['look' => ['id' => $look->id, 'until' => $look->until->toIso8601String(), 'why' => $look->why, 'over' => $look->until->isPast()], 'facts' => $look->until->isPast() ? null : $this->desk->facts($look), 'privacy' => $modules->isOn('privacy')]);
    }

    public function closePhone(Request $request, Look $look, string $device): RedirectResponse
    {
        $this->mine($request, $look, true);
        $this->try(fn () => $this->desk->closePhone($request->user(), $look, $device));

        return back()->with('notice', 'This phone erases itself when it is online');
    }

    public function signOut(Request $request, Look $look): RedirectResponse
    {
        $this->mine($request, $look, true);
        $this->desk->signOut($request->user(), $look);

        return back()->with('notice', 'Signed out everywhere');
    }

    /** A helper changes nothing about a farmer. The ward does it, and the farmer hears back. */
    public function correct(Request $request, Look $look, ModuleManager $modules): RedirectResponse
    {
        $this->mine($request, $look, true);
        abort_unless($modules->isOn('privacy'), 404);
        $words = $request->validate(['words' => 'required|string|min:3|max:500'], ['words.*' => 'Write what is wrong.'])['words'];
        $farmer = Farmer::query()->here()->where('user_id', $look->person_id)->firstOrFail();
        app(Rights::class)->ask($request->user(), $farmer, 'correct', $words, 'phone');

        return back()->with('notice', 'The ward has it now');
    }

    private function mine(Request $request, Look $look, bool $open = false): void
    {
        abort_unless($look->agent_id === $request->user()->id, 404);
        if ($open && $look->until->isPast()) {
            throw ValidationException::withMessages(['words' => 'The half hour is over. Ask the person again.']);
        }
    }

    private function try(callable $do): mixed
    {
        try {
            return $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['answer' => $wrong->getMessage()]);
        }
    }
}
