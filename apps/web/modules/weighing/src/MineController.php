<?php

namespace Modules\Weighing;

use App\Platform\Field\LotFacts;
use App\Platform\Languages\Languages;
use App\Platform\Support\Code;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;

/** The farmer and her slips, and everybody who wants to know if a slip is real. */
class MineController
{
    public function index(Request $request, Languages $languages, Went $went): Response
    {
        $farmer = $this->mine($request);
        $wanted = $request->user()->language;
        $slips = Weighing::query()->where('farmer_id', $farmer->id)->where('weighed_on', '>=', today()->subYear()->toDateString())->orderByDesc('weighed_on')->orderByDesc('weighed_at')->limit(60)->get();
        $where = $went->of(array_values($slips->pluck('lot')->filter()->unique()->all()));
        $changes = Change::whereIn('number', $slips->modelKeys())->orderBy('created_at')->get()->keyBy('number');

        return Inertia::render('weighing/Mine', [
            'pack' => $languages->pack(in_array($wanted, $languages->open('farmer'), true) ? $wanted : 'en', 'farmer'),
            'slips' => $slips->map(fn (Weighing $one) => [
                ...$one->toPage(), 'called' => $one->name[$wanted] ?? $one->name['en'], 'photo' => $one->photo_path === null ? null : "/hq/weighing/slips/{$one->number}/photo", 'code' => Code::of(url("/slip/{$one->number}")),
                'went' => $where[$one->lot ?? ''] ?? null,
                'asked' => isset($changes[$one->number]) ? ['open' => $changes[$one->number]->decided_at === null, 'answer' => $changes[$one->number]->answer] : null,
            ]),
        ]);
    }

    /** One touch: this is not right. The ward manager calls her. */
    public function question(Request $request, Scale $scale, Weighing $slip): RedirectResponse
    {
        abort_if($slip->farmer_id !== $this->mine($request)->id, 404);
        try {
            $scale->ask($request->user(), $slip, ['kind' => Change::QUESTION, 'why' => 'The farmer says that this slip is not right']);
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['slip' => $wrong->getMessage()]);
        }

        return back();
    }

    public function check(string $number, LotFacts $facts): Response
    {
        $number = strtoupper($number);
        $lot = str_starts_with($number, 'L') ? Lot::with('area')->find($number) : null;
        $slip = str_starts_with($number, 'L') ? null : Weighing::numbered($number);

        $told = $lot === null ? [] : $facts->of(['number' => $lot->number, 'product' => $lot->product, 'slips' => array_values(Weighing::query()->where('lot', $lot->number)->get(['farmer_id', 'weighed_on'])->map(fn (Weighing $one): array => ['farmer' => $one->farmer_id, 'day' => $one->weighed_on->toDateString()])->all())]);

        return Inertia::render('weighing/Check', [
            'facts' => $told, 'number' => $number, 'load' => $lot !== null,
            'found' => match (true) {
                $lot !== null => ['name' => $lot->name['en'], 'picture' => $lot->picture, 'unit' => $lot->unit, 'net' => (float) $lot->net, 'grade' => $lot->grade, 'day' => $lot->created_at->toDateString(), 'ward' => $lot->area->name, 'state' => 'good', 'farms' => $lot->farms],
                $slip !== null => ['name' => $slip->name['en'], 'picture' => $slip->picture, 'unit' => $slip->unit, 'net' => (float) $slip->net, 'grade' => $slip->grade, 'day' => $slip->weighed_on->toDateString(), 'ward' => $slip->area->name, 'state' => $slip->state(), 'farms' => null],
                default => null,
            },
        ]);
    }

    private function mine(Request $request): Farmer
    {
        return Farmer::query()->here()->where('user_id', $request->user()->id)->firstOrFail();
    }
}
