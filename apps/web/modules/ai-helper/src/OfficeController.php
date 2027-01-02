<?php

namespace Modules\AiHelper;

use App\Platform\Field\Numbers;
use App\Platform\History\History;
use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The office asks about numbers, answers farmers, and sees how the helper does. */
class OfficeController
{
    public function __construct(private readonly Helper $helper, private readonly Access $access, private readonly History $history, private readonly Languages $languages) {}

    public function ask(Request $request, Numbers $numbers): Response
    {
        $me = $request->user();

        return Inertia::render('helper/Ask', [
            'numbers' => array_values(array_map(fn (array $one): array => ['key' => $one['key'], 'name' => $one['name'], 'picture' => $one['picture']], array_filter($numbers->all(), fn (array $one): bool => $this->access->where($me, $one['right']) !== []))),
            'questions' => Question::query()->where('asker_id', $me->id)->where('created_at', '>', now()->subMonths(3))->orderByDesc('created_at')->limit(8)->get()->map(fn (Question $one): array => $this->helper->toPage($one)),
        ]);
    }

    public function send(Request $request, PhoneHelp $phone): JsonResponse
    {
        $data = $request->validate(['words' => 'required|string|max:300', 'voice' => 'boolean']);
        $area = $phone->areaOf($request->user()) ?? ($request->user()->is_owner ? Area::nation() : null);
        abort_if($area === null, 404);
        try {
            $question = $this->helper->ask($request->user(), null, $area, ['words' => $data['words'], 'voice' => (bool) ($data['voice'] ?? false), 'channel' => 'web', 'office' => true]);
        } catch (Wrong $wrong) {
            return response()->json(['problem' => $wrong->getMessage()], 422);
        }

        return response()->json($this->helper->toPage($question));
    }

    public function questions(Request $request, PhoneHelp $phone): Response
    {
        $me = $request->user();
        $open = $this->helper->open($me);
        $done = Question::query()->where('state', 'replied')->where('created_at', '>', now()->subDays(60))->where('replied_by_id', $me->id)->orderByDesc('replied_at')->limit(10)->get();
        $used = Answer::whereIn('from_question', $done->modelKeys())->pluck('from_question')->flip();

        return Inertia::render('helper/Questions', [
            'open' => $phone->forAnswer((clone $open)->orderByRaw("kind = 'danger' DESC, created_at")->limit(60)->get()),
            'done' => $done->map(fn (Question $one): array => ['id' => $one->id, 'words' => $one->words, 'reply' => $one->reply, 'at' => $one->replied_at?->toIso8601String(), 'helped' => $one->helped, 'kept' => isset($used[$one->id])]),
            'rights' => $this->rights($request), 'names' => Languages::NAMES,
        ]);
    }

    public function reply(Request $request, string $question): RedirectResponse
    {
        $text = trim((string) $request->validate(['text' => 'required|string|min:2|max:600'], ['text.*' => 'Write one to three short sentences.'])['text']);
        $this->try(fn () => $this->helper->reply($request->user(), Question::findOrFail($question), $text));

        return back()->with('notice', 'The farmer sees your answer now');
    }

    public function pass(Request $request, string $question): RedirectResponse
    {
        $this->try(fn () => $this->helper->pass($request->user(), Question::findOrFail($question)));

        return back()->with('notice', 'An expert has the question now');
    }

    /** What one farmer asked, others will ask too. */
    public function answers(Request $request): Response
    {
        $paths = [...$this->access->where($request->user(), 'lessons.manage'), ...$this->access->where($request->user(), 'farmers.write')];

        return Inertia::render('helper/Answers', [
            'answers' => Answer::query()->where(fn ($query) => Area::below($query, $paths, 'helper_answers.area_path'))->orderByRaw('published_at IS NOT NULL, created_at DESC, id')->limit(200)->get()->map(fn (Answer $one): array => $one->toPage()),
            'rights' => $this->rights($request), 'names' => array_intersect_key(Languages::NAMES, array_flip($this->languages->open('farmer'))), 'person' => $request->user()->name,
        ]);
    }

    public function keep(Request $request, string $question): RedirectResponse
    {
        $one = Question::query()->where('state', 'replied')->findOrFail($question);
        $this->try(fn () => $this->helper->mustAnswer($request->user(), $one));
        if (! Answer::where('from_question', $one->id)->exists()) {
            $area = Area::nation();
            DB::transaction(function () use ($one, $request, $area): void {
                // The words of the farmer can hold a name, so an expert reads and changes both before anybody sees them.
                $answer = Answer::create(['question' => ['en' => $one->words], 'text' => ['en' => mb_substr((string) $one->reply, 0, 200)], 'picture' => 'star', 'from_question' => $one->id, 'made_by' => $request->user()->name, 'made_by_id' => $request->user()->id, 'area_id' => $area->id, 'area_path' => $area->path]);
                $this->history->record('answer.proposed', 'answer', $answer->id, 'One more answer');
            });
        }

        return back()->with('notice', 'An expert looks at it, and then it helps everybody');
    }

    public function change(Request $request, Answer $answer): RedirectResponse
    {
        $this->mustManage($request, $answer);
        $data = $request->validate([
            'question' => 'required|array:'.implode(',', array_keys(Languages::NAMES)), 'question.en' => 'required|string|max:160', 'question.*' => 'nullable|string|max:200',
            'text' => 'required|array:'.implode(',', array_keys(Languages::NAMES)), 'text.en' => 'required|string|max:200', 'text.*' => 'nullable|string|max:240',
            'picture' => 'required|string|alpha_dash|max:30', 'open' => 'required|boolean', 'checkedBy' => 'required_if:open,true|nullable|string|max:120',
        ], ['question.en.*' => 'Write the question in a few words.', 'text.en.*' => 'Write one or two short sentences.', 'checkedBy.*' => 'Write who checked this.', '*.*' => 'Use fewer words.']);
        DB::transaction(function () use ($answer, $data): void {
            $open = (bool) $data['open'];
            $answer->update(['question' => array_filter($data['question'], filled(...)), 'text' => array_filter($data['text'], filled(...)), 'picture' => $data['picture'], 'published_at' => $open ? ($answer->published_at ?? now()) : null, 'checked_by' => $open ? $data['checkedBy'] : $answer->checked_by]);
            $this->history->record($open ? 'answer.opened' : 'answer.closed', 'answer', $answer->id, mb_substr($answer->question['en'], 0, 60), after: $open ? ['text' => $answer->text['en'], 'checked by' => $answer->checked_by] : null);
        });

        return back()->with('notice', $data['open'] ? 'Farmers hear this answer now' : 'Saved, and farmers do not hear it');
    }

    /** How it goes, what it costs, and every question with its answer, without a name. */
    public function use(Request $request): Response
    {
        $me = $request->user();
        $paths = array_merge(...array_map(fn (string $right): array => $this->access->where($me, $right), ['lessons.manage', 'history.see', 'integrations.manage']));
        $kind = in_array($request->query('kind'), ['lesson', 'own', 'number', 'person', 'danger', 'unknown', 'no'], true) ? (string) $request->query('kind') : null;
        $brain = $this->helper->brain();
        $log = Question::query()->where(fn ($query) => Area::below($query, $paths, 'helper_questions.area_path'))->where('created_at', '>', now()->subMonths(13))
            ->when($kind === 'no', fn ($query) => $query->where('helped', false))->when($kind !== null && $kind !== 'no', fn ($query) => $query->where('kind', $kind))
            ->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate(30)->withQueryString();
        $month = $this->helper->month();

        return Inertia::render('helper/Use', [
            'service' => $brain?->name(), 'example' => $brain instanceof ExampleBrain, 'on' => app(Settings::class)->get('helper.ai', true) === true, 'month' => $month, 'limit' => $this->helper->limit(), 'each' => Helper::MONTH, 'day' => Helper::DAY,
            'cents' => round(($month['tokens_in'] * Claude::PRICE[0] + $month['tokens_out'] * Claude::PRICE[1]) / 10000, 2), 'model' => Claude::MODEL, 'kind' => $kind, 'rights' => $this->rights($request),
            'log' => array_map(fn (Question $one): array => ['id' => $one->id, 'words' => $one->words, 'at' => $one->created_at->toIso8601String(), 'kind' => $one->kind, 'topic' => $one->topic, 'state' => $one->state, 'by' => $one->found_by, 'helped' => $one->helped, 'office' => $one->office, 'voice' => $one->voice,
                'said' => array_column($one->answer['sentences'] ?? [], 'text'), 'number' => $one->answer['number']['text'] ?? null, 'reply' => $one->reply, 'replier' => $one->replied_by], $log->items()),
            'before' => $log->previousPageUrl(), 'next' => $log->nextPageUrl(),
        ]);
    }

    public function set(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate(['on' => 'required|boolean', 'limit' => 'required|integer|between:0,10000000'], ['limit.*' => 'Write a number from 0 to 10 000 000.']);
        DB::transaction(function () use ($settings, $data): void {
            $this->history->record('helper.set', 'settings', 'ai-helper', 'AI helper', ['AI' => $settings->get('helper.ai', true) ? 'on' : 'off', 'questions in a month' => $this->helper->limit()], ['AI' => $data['on'] ? 'on' : 'off', 'questions in a month' => (int) $data['limit']]);
            $settings->put('helper.ai', (bool) $data['on']);
            $settings->put('helper.limit', (int) $data['limit']);
        });

        return back()->with('notice', $data['on'] ? 'Saved' : 'The AI is off. Our own words answer.');
    }

    /** @return array{expert: bool, set: bool, look: bool, answer: bool} */
    private function rights(Request $request): array
    {
        $has = fn (string ...$some): bool => collect($some)->contains(fn (string $one): bool => $this->access->where($request->user(), $one) !== []);

        return ['expert' => $has('lessons.manage'), 'set' => $has('integrations.manage', 'lessons.manage'), 'look' => $has('lessons.manage', 'history.see', 'integrations.manage'), 'answer' => $has('lessons.manage', 'farmers.write')];
    }

    private function mustManage(Request $request, Answer $answer): void
    {
        abort_unless($this->access->may($request->user(), 'lessons.manage', Area::findOrFail($answer->area_id)), 404);
    }

    private function try(callable $do): void
    {
        try {
            $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['text' => $wrong->getMessage()]);
        }
    }
}
