<?php

namespace Modules\Weighing;

use App\Platform\People\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Pictures;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The quality checker. She sees the food and the slip, and never the name. */
class GradeController
{
    public function __construct(private readonly Scale $scale, private readonly Access $access) {}

    public function index(Request $request): Response
    {
        $me = $request->user();

        return Inertia::render('weighing/Grade', [
            'queue' => PhoneScale::queue($me, $this->access->where($me, 'weights.grade'), 50)->map(fn (Weighing $one) => PhoneScale::blind($one)),
            'reasons' => Weighing::REASONS,
        ]);
    }

    public function store(Request $request, Weighing $slip, Pictures $pictures): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'weights.grade', $slip->area), 404);
        $data = $request->validate([...Answers::rules('grade'), 'photo' => 'required_if:grade,refused|nullable|file|max:12288'], ['photo.required_if' => 'Take a photo, so that the farmer sees why.', 'photo.*' => 'This photo cannot be used. Take it again.', ...Answers::SAY]);
        $path = null;
        if ($request->file('photo') instanceof UploadedFile) {
            $path = $pictures->keep($request->file('photo'), 'slips', 1080) ?? throw ValidationException::withMessages(['photo' => 'This photo cannot be used. Take it again.']);
        }
        try {
            $this->scale->grade($request->user(), $slip, $data['grade'], $data['reason'] ?? null, $path);
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['grade' => $wrong->getMessage()]);
        }

        return back()->with('notice', $data['grade'] === 'refused' ? 'Refused. Put it apart' : "Grade {$data['grade']} is saved");
    }

    public function photo(Request $request, Weighing $slip): StreamedResponse
    {
        $me = $request->user();
        abort_unless($slip->farmer->user_id === $me->id || $this->access->may($me, 'farmers.see', $slip->area) || $this->access->may($me, 'weights.correct', $slip->area), 404);
        abort_if($slip->photo_path === null || ! Storage::exists($slip->photo_path), 404);

        return Storage::response($slip->photo_path, 'food.jpg', ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=3600']);
    }
}
