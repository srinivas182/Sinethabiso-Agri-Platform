<?php

namespace Modules\Training;

use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;

/** The farmer herself: her lessons, the advice of this month and her certificates. */
class MineController
{
    public function __construct(private readonly Languages $languages) {}

    public function index(Request $request): Response
    {
        $farmer = $this->mine($request);
        $known = DB::table('farmer_lessons')->where('farmer_id', $farmer->id)->get()->keyBy('lesson_id');
        $month = now()->month;
        $language = $this->language($request);

        return Inertia::render('training/Mine', [
            'pack' => $this->languages->pack($language, 'farmer'),
            'advice' => Advice::query()->for($farmer->area_path)->orderBy('created_at')->limit(300)->get()
                ->filter(fn (Advice $one) => $this->fits($one->farms, $farmer) && ($one->months === [] || in_array($month, $one->months, true)))->take(4)
                ->map(fn (Advice $one) => ['id' => $one->id, 'picture' => $one->picture, 'text' => $one->text[$language] ?? $one->text['en'], 'lesson' => $one->lesson_id])->values(),
            'lessons' => Lesson::query()->open()->orderBy('created_at')->limit(200)->get()->filter(fn (Lesson $one) => $this->fits($one->farms, $farmer))
                // First what the season asks for, then what is new, and last what she knows already.
                ->sortBy(fn (Lesson $one) => [$known->get($one->id)?->passed_at !== null, $one->months === [] || ! in_array($month, $one->months, true)])
                ->map(fn (Lesson $one) => ['id' => $one->id, 'name' => $one->name($language), 'picture' => $one->picture, 'minutes' => $one->minutes, 'passed' => $known->get($one->id)?->passed_at !== null])->values(),
        ]);
    }

    public function show(Request $request, Lesson $lesson): Response
    {
        $farmer = $this->mine($request);
        abort_if($lesson->published_at === null, 404);

        return Inertia::render('training/Learn', [
            'lesson' => $lesson->toPage(), 'pack' => $this->languages->pack($this->language($request), 'farmer'),
            'certificate' => DB::table('farmer_lessons')->where('farmer_id', $farmer->id)->where('lesson_id', $lesson->id)->value('certificate'),
        ]);
    }

    public function answer(Request $request, Lesson $lesson, Training $training): JsonResponse
    {
        abort_if($lesson->published_at === null, 404);
        $answers = $request->validate(['answers' => 'required|array|max:6', 'answers.*' => 'integer|min:0|max:9'])['answers'];

        return response()->json($training->learn($request->user(), $this->mine($request), $lesson, array_values(array_map('intval', $answers))));
    }

    public function certificate(Request $request, Lesson $lesson): Response
    {
        return $this->paper($this->mine($request), $lesson, '/my/lessons');
    }

    /** The same paper, printed by the office. */
    public function print(Request $request, Access $access, Farmer $farmer, Lesson $lesson): Response
    {
        abort_unless($access->may($request->user(), 'farmers.see', $farmer->area), 404);

        return $this->paper($farmer, $lesson, "/hq/farmers/{$farmer->id}");
    }

    /** Anybody can check if a certificate is real. It tells what was learned and when, and never who. */
    public function check(string $number): Response
    {
        $row = DB::table('farmer_lessons')->where('certificate', strtoupper($number))->whereNotNull('passed_at')->first();

        return Inertia::render('training/Check', [
            'number' => strtoupper($number),
            'lesson' => $row === null ? null : Lesson::find($row->lesson_id)?->name(), 'month' => $row === null ? null : Carbon::parse($row->passed_at)->format('F Y'),
        ]);
    }

    private function paper(Farmer $farmer, Lesson $lesson, string $back): Response
    {
        $row = DB::table('farmer_lessons')->where('farmer_id', $farmer->id)->where('lesson_id', $lesson->id)->whereNotNull('certificate')->first();
        abort_if($row === null, 404);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(240, 0), new SvgImageBackEnd)))->writeString(url("/certificate/{$row->certificate}"));

        return Inertia::render('training/Certificate', [
            'name' => $farmer->name, 'area' => $farmer->area->name, 'lesson' => $lesson->name($farmer->language), 'picture' => $lesson->picture,
            'number' => $row->certificate, 'day' => Carbon::parse($row->passed_at)->toIso8601String(), 'code' => 'data:image/svg+xml;base64,'.base64_encode($svg),
            'back' => $back, 'pack' => $this->languages->pack(in_array($farmer->language, $this->languages->open('farmer'), true) ? $farmer->language : 'en', 'farmer'),
        ]);
    }

    /** @param list<string> $farms */
    private function fits(array $farms, Farmer $farmer): bool
    {
        return $farms === [] || array_intersect($farms, $farmer->farms) !== [];
    }

    private function language(Request $request): string
    {
        return in_array($request->user()->language, $this->languages->open('farmer'), true) ? $request->user()->language : 'en';
    }

    private function mine(Request $request): Farmer
    {
        return Farmer::query()->here()->where('user_id', $request->user()->id)->with('area')->firstOrFail();
    }
}
