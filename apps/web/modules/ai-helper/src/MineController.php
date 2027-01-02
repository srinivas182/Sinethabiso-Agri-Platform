<?php

namespace Modules\AiHelper;

use App\Platform\Languages\Languages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;

/** The farmer asks, by voice or in writing. */
class MineController
{
    public function __construct(private readonly Helper $helper, private readonly Languages $languages) {}

    public function index(Request $request): Response
    {
        $farmer = $this->mine($request);
        $wanted = $request->user()->language;

        return Inertia::render('helper/Mine', [
            'pack' => $this->languages->pack(in_array($wanted, $this->languages->open('farmer'), true) ? $wanted : 'en', 'farmer'),
            'questions' => Question::query()->where('asker_id', $request->user()->id)->where('created_at', '>', now()->subMonths(3))->orderByDesc('created_at')->limit(10)->get()->map(fn (Question $one): array => $this->helper->toPage($one)),
            'officer' => $this->helper->officer($farmer->area_id), 'danger' => Finder::book()['danger'],
        ]);
    }

    public function ask(Request $request): JsonResponse
    {
        $farmer = $this->mine($request);
        $data = $request->validate(['words' => 'required|string|max:300', 'voice' => 'boolean']);
        try {
            $question = $this->helper->ask($request->user(), $farmer, $farmer->area, ['words' => $data['words'], 'voice' => (bool) ($data['voice'] ?? false), 'channel' => 'web']);
        } catch (Wrong) {
            return response()->json(['problem' => 'enough'], 422);
        }

        return response()->json($this->helper->toPage($question));
    }

    /** Asked every second by a page that waits. */
    public function look(Request $request, string $question): JsonResponse
    {
        $one = $this->own($request, $question);
        // The service or the queue is slow today. Our own words are better than a farmer who waits.
        if ($one->state === Question::THINKING && $one->created_at->lt(now()->subSeconds(20))) {
            $this->helper->giveUp($one);
        }

        return response()->json($this->helper->toPage($one));
    }

    public function helped(Request $request, string $question): JsonResponse
    {
        $yes = (bool) $request->validate(['yes' => 'required|boolean'])['yes'];
        $one = $this->own($request, $question);
        $this->helper->helped($one, $yes);

        return response()->json($this->helper->toPage($one));
    }

    private function own(Request $request, string $question): Question
    {
        return Question::query()->where('asker_id', $request->user()->id)->findOrFail($question);
    }

    private function mine(Request $request): Farmer
    {
        return Farmer::query()->here()->where('user_id', $request->user()->id)->with('area')->firstOrFail();
    }
}
