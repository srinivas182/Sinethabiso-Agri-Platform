<?php

namespace Modules\Market;

use App\Platform\Field\Produce;
use App\Platform\Field\WardParts;
use App\Platform\History\History;
use App\Platform\People\Area;
use App\Platform\People\Phone;
use App\Platform\Safety\SignInWatch;
use App\Platform\SignIn\PhoneCodes;
use App\Platform\SignIn\SendCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The market for everybody in the street. What is there now, and how to become a buyer. */
class DoorController
{
    use Tries;

    public function show(Stock $stock, SalePrices $prices, WardParts $wards, Produce $produce): Response
    {
        // The same for every visitor, so a busy day costs nothing.
        return Inertia::render('market/Door', Cache::remember('market.door', 60, function () use ($stock, $prices, $wards, $produce): array {
            $now = $prices->today();
            $names = array_column($produce->all(), null, 'key');
            $goods = $stock->there(Orders::first())->filter(fn (object $one): bool => isset($now[$one->product][$one->grade]))->groupBy('product');
            $comes = [];
            foreach ($wards->comesTo(Area::nation()->path, today()->addWeeks(4)) as $product => $weeks) {
                if (isset($names[$product]) && ! isset($goods[$product]) && array_sum($weeks) >= 1) {
                    $comes[] = ['name' => $names[$product]['name']['en'], 'picture' => $names[$product]['picture'], 'from' => (string) array_key_first(array_filter($weeks))];
                }
            }

            return [
                'goods' => array_values($goods->map(fn ($some, string $product): array => ['name' => $some[0]->called, 'picture' => $some[0]->picture, 'unit' => $some[0]->unit, 'amount' => (int) $some->sum('amount'), 'from' => (int) $some->min(fn (object $one): int => (int) $prices->one($product, $one->grade, (int) $one->off, $now)), 'photo' => $some->firstWhere('photo', '!=', null)?->photo])->sortBy('name')->all()),
                'soon' => array_slice($comes, 0, 8), 'buyers' => DB::table('buyers')->where('state', 'open')->count(), 'wards' => DB::table('market_offers')->where('state', 'open')->where('left', '>', 0)->distinct()->count('area_id'),
            ];
        }));
    }

    public function form(): Response
    {
        return Inertia::render('market/Join', [
            'step' => 'form', 'kinds' => array_map(fn (array $one): array => ['name' => $one[0], 'picture' => $one[2]], Buyer::KINDS),
            'regions' => Cache::remember('market.regions', 600, fn (): array => DB::table('areas AS r')->join('areas AS p', 'p.id', '=', 'r.parent_id')->where('r.level', 'region')->whereNull('r.closed_at')->orderBy('p.name')->orderByRaw('length(r.name), r.name')->limit(500)->get(['r.id', 'r.name', 'p.name AS province'])->map(fn (object $one): array => (array) $one)->all()),
        ]);
    }

    public function ask(Request $request, PhoneCodes $codes): RedirectResponse
    {
        $data = $request->validate(Answers::rules('join'), Answers::SAY);
        $phone = Phone::clean($data['phone']) ?? throw ValidationException::withMessages(['phone' => 'Write a phone number like 082 123 4567.']);
        if (! SendCode::canSend() && app()->isProduction()) {
            throw ValidationException::withMessages(['phone' => 'We cannot send an SMS now. Please call us.']);
        }
        $wait = $codes->wait($phone);
        $code = $wait === null ? $codes->sendNew($phone, (string) $request->ip()) : null;
        if ($code === null) {
            throw ValidationException::withMessages(['phone' => 'Too many messages were asked for. Try again later.']);
        }
        $request->session()->put('market.join', [...$data, 'phone' => $phone, 'until' => now()->addMinutes(15)->getTimestamp()]);

        // A test system without SMS shows the code. This can never happen in production.
        return redirect('/market/join/code')->with('demo-code', app()->isProduction() || SendCode::canSend() ? null : $code);
    }

    public function code(Request $request): Response|RedirectResponse
    {
        $data = $this->waiting($request);

        return $data === null ? redirect('/market/join') : Inertia::render('market/Join', ['step' => 'code', 'phone' => Phone::hidden($data['phone']), 'demoCode' => $request->session()->get('demo-code')]);
    }

    public function check(Request $request, PhoneCodes $codes, Joining $joining, History $history, SignInWatch $watch): RedirectResponse
    {
        $data = $this->waiting($request);
        if ($data === null) {
            return redirect('/market/join');
        }
        if (! $codes->check($data['phone'], (string) preg_replace('/\D/', '', (string) $request->input('code')))) {
            throw ValidationException::withMessages(['code' => 'These numbers are not right. Look at the SMS again.']);
        }
        $person = $joining->join($data);
        $request->session()->forget('market.join');
        // Somebody with a second step, like a manager, signs in the normal way.
        if ($person->second_step_at !== null || $person->blocked_at !== null) {
            return redirect('/sign-in');
        }
        Auth::login($person);
        $request->session()->regenerate();
        $request->session()->put('signed_in_at', now()->getTimestamp());
        $watch->entered($request, $person);
        $person->forceFill(['last_sign_in_at' => now()])->save();
        $history->record('person.signed-in', 'person', $person->id, $person->name);

        return redirect('/shop')->with('notice', 'Welcome to the market');
    }

    /** @return array{name: string, kind: string, person: string, phone: string, address: string, area: string, charity?: string|null}|null */
    private function waiting(Request $request): ?array
    {
        /** @var array{name: string, kind: string, person: string, phone: string, address: string, area: string, charity?: string|null, until: int}|null $data */
        $data = $request->session()->get('market.join');

        return $data !== null && $data['until'] > now()->getTimestamp() ? $data : null;
    }
}
