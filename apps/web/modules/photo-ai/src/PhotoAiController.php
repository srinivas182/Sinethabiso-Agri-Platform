<?php

namespace Modules\PhotoAi;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Crops\Crop;
use Modules\Crops\Problem;
use Modules\Farmers\Farmer;

class PhotoAiController
{
    public function __construct(private readonly PhotoAi $ai, private readonly Access $access) {}

    /** Is it worth it? How often the officers agreed, and what it costs in photos. */
    public function index(): Response
    {
        $rows = Look::query()->where('created_at', '>', now()->subYear())->where('example', $this->ai->eyes() instanceof ExampleEyes)->groupBy('crop')
            ->selectRaw("crop, count(*) AS asked, count(agreed) AS decided, count(*) FILTER (WHERE agreed) AS agreed, count(*) FILTER (WHERE \"right\" = 'none') AS none")->orderByDesc('asked')->toBase()->get();
        $crops = Crop::whereIn('key', $rows->pluck('crop'))->get()->keyBy('key');
        $eyes = $this->ai->eyes();

        return Inertia::render('photo-ai/Index', [
            'service' => $eyes?->name(), 'example' => $eyes instanceof ExampleEyes, 'limit' => $this->ai->limit(), 'used' => $this->ai->used(), 'enough' => PhotoAi::ENOUGH,
            'unknown' => $eyes === null ? [] : Crop::query()->open()->get()->reject(fn (Crop $one): bool => $eyes->knows((string) $one->key))->map(fn (Crop $one) => ['name' => $one->name['en'], 'picture' => $one->picture])->values(),
            'crops' => $rows->map(fn (object $one) => ['name' => $crops[$one->crop]->name['en'] ?? $one->crop, 'picture' => $crops[$one->crop]->picture ?? 'seed', 'asked' => (int) $one->asked, 'decided' => (int) $one->decided, 'agreed' => (int) $one->agreed, 'none' => (int) $one->none]),
            'still' => Look::query()->whereNotNull('token')->where('created_at', '<', now()->subHour())->count(),
        ]);
    }

    public function limit(Request $request, Settings $settings, History $history): RedirectResponse
    {
        $limit = (int) $request->validate(['limit' => 'required|integer|between:0,100000'], ['limit.*' => 'Write a number from 0 to 100 000.'])['limit'];
        DB::transaction(function () use ($settings, $history, $limit): void {
            $history->record('photo.limit', 'settings', 'photo-ai', 'Photo AI', ['photos in a month' => $this->ai->limit()], ['photos in a month' => $limit]);
            $settings->put('photo-ai.limit', $limit);
        });

        return back()->with('notice', 'The limit is saved.');
    }

    public function ask(Request $request, Problem $problem): RedirectResponse
    {
        $this->mine($request->user(), $problem->farmer);
        $request->validate(['no_person' => 'accepted'], ['no_person.*' => 'Look first if a person is in the photo.']);
        $this->try(fn () => $this->ai->ask($request->user(), $problem->load(['planting.crop', 'farmer'])));

        return back();
    }

    public function waiting(string $look): JsonResponse
    {
        return response()->json(['ready' => Look::findOrFail($look)->status !== 'waiting']);
    }

    public function decide(Request $request, Look $look): RedirectResponse
    {
        $this->mine($request->user(), Farmer::with('area')->findOrFail($look->farmer_id));
        $right = $request->validate(['right' => 'required|string|max:80'], ['right.*' => 'Choose one of these, or none.'])['right'];
        $this->try(fn () => $this->ai->decide($request->user(), $look, $right));

        return back();
    }

    private function mine(User $me, Farmer $farmer): void
    {
        abort_unless($farmer->left_at === null && $this->access->may($me, 'farmers.write', $farmer->area), 404);
    }

    private function try(callable $do): void
    {
        try {
            $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['ai' => $wrong->getMessage()]);
        }
    }
}
