<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use App\Platform\People\Phone;
use App\Platform\People\Roles;
use App\Platform\Safety\SignInWatch;
use App\Platform\SignIn\PhoneCodes;
use App\Platform\SignIn\SecondStep;
use App\Platform\SignIn\SendCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A phone number and six numbers by SMS, or an email and a password.
 * Then the second step for everybody who has one. Errors are keys of texts, so they can be translated.
 */
class SignInController
{
    public function __construct(
        private readonly PhoneCodes $codes,
        private readonly SecondStep $second,
        private readonly Languages $languages,
        private readonly History $history,
        private readonly SignInWatch $watch,
    ) {}

    public function show(Request $request): Response
    {
        return $this->page($request, $request->query('with') === 'email' ? 'email' : 'phone');
    }

    public function askCode(Request $request): RedirectResponse
    {
        $phone = Phone::clean((string) $request->input('phone'));
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'farmer.signin.phone.problem']);
        }
        if (! SendCode::canSend() && app()->isProduction()) {
            throw ValidationException::withMessages(['phone' => 'farmer.signin.no-sms']);
        }
        $this->addressIsCalm($request, 'phone');
        if ($this->codes->wait($phone) !== null) {
            throw ValidationException::withMessages(['phone' => 'farmer.signin.wait']);
        }
        RateLimiter::hit($this->addressKey($request), 300);
        $code = $this->codes->send($phone);
        $request->session()->put('sign-in.phone', $phone);

        // A test system without SMS shows the code. This can never happen in production.
        return redirect('/sign-in/code')->with('demo-code', app()->isProduction() || SendCode::canSend() ? null : $code);
    }

    public function code(Request $request): Response|RedirectResponse
    {
        $phone = $request->session()->get('sign-in.phone');

        return $phone === null ? redirect('/sign-in') : $this->page($request, 'code', [
            'phone' => Phone::hidden($phone), 'demoCode' => $request->session()->get('demo-code'),
        ]);
    }

    public function checkCode(Request $request): RedirectResponse
    {
        $phone = $request->session()->get('sign-in.phone');
        if ($phone === null) {
            return redirect('/sign-in');
        }
        $code = (string) preg_replace('/\D/', '', (string) $request->input('code'));
        if (! $this->codes->check($phone, $code)) {
            throw ValidationException::withMessages(['code' => 'farmer.signin.code.problem']);
        }
        $people = User::where('phone', $phone)->whereNull('blocked_at')->orderBy('name')->limit(12)->get();
        $request->session()->forget('sign-in.phone');
        if ($people->count() === 1) {
            return $this->finish($request, $people->sole());
        }
        // A family shares this phone.
        $request->session()->put('sign-in.who', ['ids' => $people->modelKeys(), 'until' => now()->addMinutes(10)->getTimestamp()]);

        return redirect('/sign-in/who');
    }

    public function who(Request $request, Access $access, Roles $roles): Response|RedirectResponse
    {
        $ids = $this->waiting($request, 'who');

        return $ids === [] ? redirect('/sign-in') : $this->page($request, 'who', [
            'people' => User::whereKey($ids)->orderBy('name')->get()->map(fn (User $one) => [
                'id' => $one->id, 'name' => $one->name,
                'role' => $roles->find((string) $access->of($one)->first()?->role)?->name,
            ]),
        ]);
    }

    public function chooseWho(Request $request): RedirectResponse
    {
        $id = (string) $request->input('id');
        if (! in_array($id, $this->waiting($request, 'who'), true)) {
            return redirect('/sign-in');
        }
        $request->session()->forget('sign-in.who');

        return $this->finish($request, User::findOrFail($id));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['email' => 'required|email|max:255', 'password' => 'required|string|max:255'],
            ['email.*' => 'farmer.signin.email.problem', 'password.*' => 'farmer.signin.password.empty'],
        );
        $email = mb_strtolower($data['email']);
        // Only wrong tries count. Thousands of phones can share one address on a mobile network,
        // so the limit for an address is wide and the limits for a person are strict.
        $own = ['sign-in:'.sha1($email.'|'.$request->ip()) => 5, 'sign-in:'.sha1($email) => 20];
        $this->addressIsCalm($request, 'email');
        foreach ($own as $key => $tries) {
            if (RateLimiter::tooManyAttempts($key, $tries)) {
                throw ValidationException::withMessages(['email' => 'farmer.signin.wait']);
            }
        }
        $person = User::where('email', $email)->whereNotNull('password')->whereNull('blocked_at')->first();
        // The same work for an unknown email, so that the time tells nothing.
        $right = Hash::check($data['password'], $person->password ?? Cache::rememberForever('sign-in.nobody', fn () => Hash::make(Str::random(40))));
        if ($person === null || ! $right) {
            foreach ([...array_keys($own), $this->addressKey($request)] as $key) {
                RateLimiter::hit($key, 300);
            }
            if (RateLimiter::attempts('sign-in:'.sha1($email)) === 20) {
                $this->watch->triedTooOften($person);
            }
            throw ValidationException::withMessages(['email' => 'farmer.signin.password.problem']);
        }
        foreach (array_keys($own) as $key) {
            RateLimiter::clear($key);
        }

        return $this->finish($request, $person);
    }

    public function second(Request $request): Response|RedirectResponse
    {
        return $this->waiting($request, 'second') === [] ? redirect('/sign-in') : $this->page($request, 'second');
    }

    public function checkSecond(Request $request): RedirectResponse
    {
        $ids = $this->waiting($request, 'second');
        $person = $ids === [] ? null : User::whereKey($ids)->whereNull('blocked_at')->first();
        if ($person === null) {
            return redirect('/sign-in');
        }
        $key = 'second-step:'.$person->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'farmer.signin.wait']);
        }
        RateLimiter::hit($key, 300);
        if (! $this->second->check($person, (string) $request->input('code'))) {
            throw ValidationException::withMessages(['code' => 'farmer.signin.code.problem']);
        }
        RateLimiter::clear($key);

        return $this->enter($request, $person);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/sign-in');
    }

    private function finish(Request $request, User $person): RedirectResponse
    {
        if ($person->second_step_at === null) {
            return $this->enter($request, $person);
        }
        $request->session()->put('sign-in.second', ['ids' => [$person->id], 'until' => now()->addMinutes(10)->getTimestamp()]);

        return redirect('/sign-in/second');
    }

    private function enter(Request $request, User $person): RedirectResponse
    {
        Auth::login($person);
        $request->session()->forget('sign-in');
        $request->session()->regenerate();
        $request->session()->put('signed_in_at', now()->getTimestamp());
        $this->watch->entered($request, $person);
        $person->forceFill(['last_sign_in_at' => now()])->save();
        $this->history->record('person.signed-in', 'person', $person->id, $person->name);

        return redirect()->intended('/home');
    }

    /** @return list<string> The people who passed the step before, for ten minutes */
    private function waiting(Request $request, string $step): array
    {
        $waiting = $request->session()->get("sign-in.{$step}");

        return is_array($waiting) && $waiting['until'] > now()->getTimestamp() ? $waiting['ids'] : [];
    }

    private function addressKey(Request $request): string
    {
        return 'sign-in-address:'.sha1((string) $request->ip());
    }

    private function addressIsCalm(Request $request, string $field): void
    {
        if (RateLimiter::tooManyAttempts($this->addressKey($request), 300)) {
            throw ValidationException::withMessages([$field => 'farmer.signin.wait']);
        }
    }

    /** @param array<string, mixed> $more */
    private function page(Request $request, string $step, array $more = []): Response
    {
        $open = $this->languages->open('farmer');
        $wanted = $request->attributes->get('language', 'en');

        return Inertia::render('SignIn', [
            'step' => $step,
            'pack' => $this->languages->pack(in_array($wanted, $open, true) ? $wanted : 'en', 'farmer'),
            'choices' => array_intersect_key(Languages::NAMES, array_flip($open)),
            ...$more,
        ]);
    }
}
