<?php

namespace Modules\Payments;

use App\Platform\Field\Produce;
use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;

/** The money of one farmer: for the farmer, and for who helps with it. */
class FarmerMoneyController
{
    public function __construct(private readonly Ways $ways, private readonly Backs $backs, private readonly Money $money, private readonly Runs $runs, private readonly Access $access) {}

    public function farm(Request $request, Farmer $farmer): Response
    {
        $me = $request->user();
        abort_unless(array_filter(Money::HELPERS, fn (string $one): bool => $this->access->may($me, $one, $farmer->area)) !== [], 404);

        return Inertia::render('money/Farm', [
            'farmer' => ['id' => $farmer->id, 'name' => $farmer->name, 'number' => $farmer->number], 'money' => $this->money->of([$farmer->id], 12)[$farmer->id] ?? null, 'banks' => array_map(fn (array $one): string => $one[0], Ways::BANKS),
            'can' => ['write' => $this->access->may($me, 'farmers.write', $farmer->area), 'back' => $this->access->may($me, 'payments.prepare')],
        ]);
    }

    public function setWay(Request $request, Farmer $farmer): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'farmers.write', $farmer->area), 404);
        $this->try(fn () => $this->ways->ask($request->user(), $farmer, $request->validate(Answers::rules('way'), Answers::SAY)));

        return back()->with('notice', 'Another person looks at it now');
    }

    public function addBack(Request $request, Farmer $farmer): RedirectResponse
    {
        $this->try(fn () => $this->backs->ask($request->user(), $farmer, $request->validate(Answers::rules('back'), Answers::SAY)));

        return back()->with('notice', 'Now the farmer says yes or no');
    }

    public function stopBack(Request $request, PayBack $back): RedirectResponse
    {
        $this->try(fn () => $this->backs->stop($request->user(), $back));

        return back()->with('notice', 'Nothing more is taken off');
    }

    public function ward(Request $request): Response
    {
        $me = $request->user();
        $paths = array_values(array_unique([...$this->access->where($me, 'jobs.give'), ...$this->access->where($me, 'payments.prepare')]));
        $wards = Area::query()->where('level', 'ward')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $paths, 'areas.path'));
        $ward = $request->query('ward') === null ? null : (clone $wards)->find($request->query('ward'));
        // First where something waits.
        $open = (clone $wards)->leftJoin('ward_money', 'ward_money.area_id', '=', 'areas.id')
            ->selectRaw("areas.*, coalesce(no_way, 0) AS no_way, (SELECT count(*) FROM pay_ways WHERE pay_ways.area_path = areas.path AND state = 'asks') AS asks")
            ->where(fn ($query) => $query->where('no_way', '>', 0)->orWhereExists(fn ($query) => $query->from('pay_ways')->whereColumn('pay_ways.area_path', 'areas.path')->where('state', 'asks')))
            ->orderByRaw('asks DESC, no_way DESC')->limit(200)->get();
        $ward ??= $open->first() ?? $wards->orderBy('name')->first();

        return Inertia::render('money/Ways', [
            'wards' => $open->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name, 'asks' => (int) $one->getAttribute('asks'), 'none' => (int) $one->getAttribute('no_way')]), 'ward' => $ward === null ? null : ['id' => $ward->id, 'name' => $ward->name],
            'asks' => $ward === null ? [] : PayWay::query()->where('area_path', $ward->path)->where('state', 'asks')->with('farmer.area')->orderBy('created_at')->limit(100)->get()->map(fn (PayWay $one): array => [
                ...$one->toPage(), 'holder' => $one->details['holder'] ?? null, 'others' => $this->ways->others($one), 'old' => $this->ways->of($one->farmer_id)?->toPage(), 'mine' => ! $this->ways->mayDecide($me, $one),
                'farmer' => ['id' => $one->farmer_id, 'name' => $one->farmer->name, 'number' => $one->farmer->number, 'face' => $one->farmer->face, 'phone' => $one->farmer->phone],
            ]),
            'none' => $ward === null ? [] : $this->money->without($ward),
        ]);
    }

    public function decide(Request $request, PayWay $way): RedirectResponse
    {
        $data = $request->validate(Answers::rules('decide'), Answers::SAY);
        abort_unless($this->access->may($request->user(), 'payments.prepare') || $this->access->may($request->user(), 'jobs.give', $way->farmer->area), 404);
        $this->try(fn () => $this->ways->decide($request->user(), $way, (bool) $data['yes'], $data['why'] ?? null));
        CountMoney::dispatch($way->area_id);

        return back()->with('notice', $data['yes'] ? 'Agreed' : 'The old one stays');
    }

    /** The farmer herself. */
    public function mine(Request $request, Languages $languages, Produce $produce, Prices $prices): Response
    {
        $farmer = $this->me($request);
        $wanted = $request->user()->language;
        $today = $prices->today();

        return Inertia::render('money/Mine', [
            'pack' => $languages->pack(in_array($wanted, $languages->open('farmer'), true) ? $wanted : 'en', 'farmer'), 'money' => $this->money->of([$farmer->id], 24)[$farmer->id] ?? null, 'banks' => array_map(fn (array $one): string => $one[0], Ways::BANKS), 'name' => $farmer->name,
            'prices' => collect($produce->all())->filter(fn (array $one): bool => isset($today[$one['key']]))->values()->map(fn (array $one): array => ['name' => $one['name'][$wanted] ?? $one['name']['en'], 'picture' => $one['picture'], 'unit' => $one['unit'], 'prices' => $today[$one['key']]]),
        ]);
    }

    public function setMine(Request $request): RedirectResponse
    {
        $this->try(fn () => $this->ways->ask($request->user(), $this->me($request), $request->validate(Answers::rules('way'), Answers::SAY)));

        return back();
    }

    public function notMe(Request $request, PayWay $way): RedirectResponse
    {
        abort_if($way->farmer_id !== $this->me($request)->id, 404);
        $this->try(fn () => $this->ways->stop($request->user(), $way));

        return back();
    }

    public function say(Request $request, PayBack $back): RedirectResponse
    {
        abort_if($back->farmer_id !== $this->me($request)->id, 404);
        $yes = $request->validate(['yes' => 'required|boolean'], Answers::SAY)['yes'];
        $this->try(fn () => $this->backs->say($request->user(), $back, (bool) $yes, 'page'));

        return back();
    }

    public function question(Request $request, Payment $payment): RedirectResponse
    {
        abort_if($payment->farmer_id !== $this->me($request)->id, 404);
        $this->try(fn () => $this->runs->question($request->user(), $payment, 'The farmer says that this is not right'));

        return back();
    }

    private function me(Request $request): Farmer
    {
        return Farmer::query()->here()->where('user_id', $request->user()->id)->with('area')->firstOrFail();
    }

    private function try(Closure $do): mixed
    {
        try {
            return $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['work' => $wrong->getMessage()]);
        }
    }
}
