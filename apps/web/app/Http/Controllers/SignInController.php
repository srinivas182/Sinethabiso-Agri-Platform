<?php

namespace App\Http\Controllers;

use App\Platform\History\History;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Email and password for the first owner. Sprint 3 adds codes by SMS and WhatsApp, and a second step. */
class SignInController
{
    public function show(): Response
    {
        return Inertia::render('SignIn');
    }

    public function store(Request $request, History $history): RedirectResponse
    {
        $data = $request->validate(
            ['email' => 'required|email|max:255', 'password' => 'required|string|max:255'],
            ['email.*' => 'Write your email, like naledi@example.com.', 'password.*' => 'Write your password.'],
        );
        $email = mb_strtolower($data['email']);
        // One limit for this person from this place, and a wider one for the person from anywhere.
        $limits = ['sign-in:'.sha1($email.'|'.$request->ip()) => 5, 'sign-in:'.sha1($email) => 20];

        foreach ($limits as $key => $tries) {
            if (RateLimiter::tooManyAttempts($key, $tries)) {
                $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
                throw ValidationException::withMessages([
                    'email' => "Too many tries. Wait {$minutes} ".($minutes === 1 ? 'minute' : 'minutes').' and try again.',
                ]);
            }
        }
        if (! Auth::attempt(['email' => $email, 'password' => $data['password']])) {
            foreach (array_keys($limits) as $key) {
                RateLimiter::hit($key, 300);
            }
            throw ValidationException::withMessages(['email' => 'The email or the password is not right.']);
        }

        foreach (array_keys($limits) as $key) {
            RateLimiter::clear($key);
        }
        $request->session()->regenerate();
        $user = $request->user();
        $user->forceFill(['last_sign_in_at' => now()])->save();
        $history->record('person.signed-in', 'person', $user->id, $user->name);

        return redirect()->intended('/hq');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/sign-in');
    }
}
