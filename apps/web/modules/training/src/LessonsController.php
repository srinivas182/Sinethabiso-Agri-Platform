<?php

namespace Modules\Training;

use App\Models\User;
use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;
use Symfony\Component\HttpFoundation\Response as Answer;

class LessonsController
{
    /** What is inside the file, never what the name says. */
    private const SOUND = ['audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'video/webm' => 'webm', 'audio/webm' => 'webm', 'audio/ogg' => 'ogg', 'application/ogg' => 'ogg', 'audio/mpeg' => 'mp3'];

    private const VIDEO = ['video/mp4' => 'mp4', 'video/webm' => 'webm'];

    /** Two or three minutes in the quality of a phone. More than that costs a farmer too much data. */
    private const VIDEO_KB = 18432;

    public function __construct(private readonly Training $training, private readonly Access $access) {}

    public function index(Request $request): Response
    {
        $write = $this->writes($request->user());

        return Inertia::render('training/Lessons', [
            'lessons' => Lesson::query()->when(! $write, fn ($query) => $query->open())->with('files')->orderByRaw('published_at IS NULL, created_at, id')->limit(200)->get()->map(fn (Lesson $one) => $one->toPage()),
            'write' => $write,
        ]);
    }

    public function create(): Response
    {
        return $this->editor(null);
    }

    public function show(Request $request, Lesson $lesson): Response
    {
        $write = $this->writes($request->user());
        abort_unless($write || $lesson->published_at !== null, 404);

        return Inertia::render('training/Lesson', ['lesson' => $lesson->toPage(), 'write' => $write, 'names' => Languages::NAMES, 'person' => $request->user()->name]);
    }

    public function edit(Lesson $lesson): Response
    {
        return $this->editor($lesson);
    }

    public function store(Request $request): RedirectResponse
    {
        $lesson = $this->training->save(null, $this->checked($request));

        return redirect("/hq/training/lessons/{$lesson->id}")->with('notice', 'The lesson is saved as a draft');
    }

    public function update(Request $request, Lesson $lesson): RedirectResponse
    {
        $this->training->save($lesson, $this->checked($request));

        return redirect("/hq/training/lessons/{$lesson->id}")->with('notice', 'The lesson is saved');
    }

    public function open(Request $request, Lesson $lesson): RedirectResponse
    {
        $data = $request->validate(['open' => 'required|boolean', 'checkedBy' => 'required_if:open,true|nullable|string|max:120'], ['checkedBy.*' => 'Write who checked this lesson.']);
        $this->training->open($lesson, (bool) $data['open'], $data['checkedBy'] ?? null);

        return back()->with('notice', $data['open'] ? 'Farmers can learn this now' : 'The lesson is hidden. Nothing is lost');
    }

    public function addStart(StartContent $content): RedirectResponse
    {
        $added = $content->add();

        return back()->with('notice', $added === 0 ? 'Everything was here already' : 'Added as drafts. Ask somebody who knows farming to read them');
    }

    public function keepFile(Request $request, Lesson $lesson): RedirectResponse
    {
        $data = $this->fileKey($request, $lesson);
        $sound = $data['kind'] === 'sound';
        $request->validate(['file' => 'required|file|max:'.($sound ? 2048 : self::VIDEO_KB)], ['file.*' => $sound ? 'This recording cannot be used. Please record it again.' : 'This video is too big. Use a short video of less than 18 MB.']);
        $file = $request->file('file');
        $type = (string) $file->getMimeType();
        $ending = ($sound ? self::SOUND : self::VIDEO)[$type] ?? null;
        if ($ending === null) {
            throw ValidationException::withMessages(['file' => $sound ? 'This recording cannot be used. Please record it again.' : 'Use an MP4 or WebM video.']);
        }
        $path = (string) Storage::putFileAs('lessons', $file, Str::uuid7().'.'.$ending);
        $this->training->keepFile($lesson, $data['kind'], $data['language'], $data['part'], ['path' => $path, 'type' => $sound ? str_replace('video/', 'audio/', $type) : $type, 'size' => (int) $file->getSize()]);

        return back()->with('notice', $sound ? null : 'The video is saved');
    }

    public function eraseFile(Request $request, Lesson $lesson): RedirectResponse
    {
        $data = $this->fileKey($request, $lesson);
        $this->training->keepFile($lesson, $data['kind'], $data['language'], $data['part'], null);

        return back();
    }

    /** Lessons hold nothing about people, so the file needs no sign-in, and a network near the farmer may keep it. */
    public function file(LessonFile $file): Answer
    {
        abort_unless(Storage::exists($file->path), 404);
        $headers = ['Content-Type' => $file->type, 'Cache-Control' => 'public, max-age=31536000, immutable'];
        if (config('filesystems.default') === 'local') {
            // This one can send a part of a video, which phones ask for.
            return response()->file(Storage::path($file->path), $headers);
        }

        return redirect()->away(Storage::temporaryUrl($file->path, now()->addHour()));
    }

    /** @return array{kind: string, language: string, part: string} */
    private function fileKey(Request $request, Lesson $lesson): array
    {
        $data = $request->validate([
            'kind' => 'required|in:video,sign,sound', 'language' => ['required', Rule::in([...array_keys(Languages::NAMES), LessonFile::SIGN])],
            'part' => ['nullable', 'required_if:kind,sound', Rule::in(array_keys($lesson->texts()))],
        ]);

        return ['kind' => $data['kind'], 'language' => $data['kind'] === 'sign' ? LessonFile::SIGN : $data['language'], 'part' => $data['kind'] === 'sound' ? (string) $data['part'] : ''];
    }

    private function writes(User $me): bool
    {
        return $this->access->may($me, 'lessons.manage');
    }

    private function editor(?Lesson $lesson): Response
    {
        return Inertia::render('training/LessonEdit', ['lesson' => $lesson?->toPage(), 'kinds' => Farmer::FARMS, 'names' => Languages::NAMES]);
    }

    /** @return array<string, mixed> */
    private function checked(Request $request): array
    {
        $text = ['array:'.implode(',', array_keys(Languages::NAMES))];
        $data = $request->validate([
            'picture' => 'required|string|alpha_dash|max:30', 'title' => ['required', ...$text], 'title.en' => 'required|string|max:80', 'title.*' => 'nullable|string|max:80',
            'farms' => 'array', 'farms.*' => [Rule::in(Farmer::FARMS)], 'months' => 'array', 'months.*' => 'integer|between:1,12|distinct', 'minutes' => 'required|integer|between:1,30',
            'steps' => 'required|array|min:1|max:10', 'steps.*.id' => 'required|string|regex:/^s[0-9a-z]{1,10}$/|distinct', 'steps.*.picture' => 'required|string|alpha_dash|max:30',
            'steps.*.text' => ['required', ...$text], 'steps.*.text.en' => 'required|string|max:160', 'steps.*.text.*' => 'nullable|string|max:200',
            'questions' => 'required|array|min:1|max:6', 'questions.*.id' => 'required|string|regex:/^q[0-9a-z]{1,10}$/|distinct', 'questions.*.right' => 'required|integer|min:0',
            'questions.*.text' => ['required', ...$text], 'questions.*.text.en' => 'required|string|max:120', 'questions.*.text.*' => 'nullable|string|max:160',
            'questions.*.options' => 'required|array|min:2|max:4', 'questions.*.options.*.picture' => 'required|string|alpha_dash|max:30',
            'questions.*.options.*.text' => ['required', ...$text], 'questions.*.options.*.text.en' => 'required|string|max:60', 'questions.*.options.*.text.*' => 'nullable|string|max:80',
        ], [
            'title.en.required' => 'Write a name for the lesson.', 'title.*.max' => 'Use a shorter name.', 'steps.required' => 'Add a step.', 'questions.required' => 'Add a question.',

            'steps.*.text.en.required' => 'Every step needs a text.', 'questions.*.text.en.required' => 'Every question needs a text.', 'questions.*.options.*.text.en.required' => 'Every answer needs a text.',
            'steps.*.text.*.max' => 'One short sentence is enough.', 'questions.*.text.*.max' => 'Ask it shorter.', 'questions.*.options.*.text.*.max' => 'Use a few words.', '*.*' => 'Look at this answer again.',
        ]);
        foreach ($data['questions'] as $n => $question) {
            if ($question['right'] >= count($question['options'])) {
                throw ValidationException::withMessages(["questions.{$n}.right" => 'Choose which answer is right.']);
            }
        }
        $texts = fn (array $one): array => array_map('trim', array_filter($one, 'filled'));

        return [
            ...$data, 'title' => $texts($data['title']), 'farms' => array_values($data['farms'] ?? []), 'months' => array_map('intval', array_values($data['months'] ?? [])),
            'steps' => array_map(fn (array $one) => ['id' => $one['id'], 'picture' => $one['picture'], 'text' => $texts($one['text'])], array_values($data['steps'])),
            'questions' => array_map(fn (array $one) => [
                'id' => $one['id'], 'text' => $texts($one['text']), 'right' => (int) $one['right'],
                'options' => array_map(fn (array $option) => ['picture' => $option['picture'], 'text' => $texts($option['text'])], array_values($one['options'])),
            ], array_values($data['questions'])),
        ];
    }
}
