<?php

namespace App\Http\Controllers;

use App\Platform\SignIn\SecondStep;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The person scans a picture one time, and proves that it works. */
class SecondStepController
{
    public function __construct(private readonly SecondStep $second) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $spare = $request->session()->get('spare-codes');
        if ($spare !== null) {
            return Inertia::render('SecondStep', ['spare' => $spare]);
        }
        if ($request->user()->second_step_at !== null) {
            return redirect('/me');
        }
        // The same picture after a wrong number, or the app on the phone would not fit any more.
        $kept = $request->session()->get('second-step-secret');
        $secret = $kept === null ? $this->second->newSecret() : Crypt::decryptString($kept);
        $request->session()->put('second-step-secret', Crypt::encryptString($secret));

        return Inertia::render('SecondStep', [
            'picture' => $this->second->picture($request->user(), $secret),
            'secret' => trim(chunk_split($secret, 4, ' ')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $kept = $request->session()->get('second-step-secret');
        if ($kept === null || $request->user()->second_step_at !== null) {
            return redirect('/second-step');
        }
        $secret = Crypt::decryptString($kept);
        $code = (string) preg_replace('/\D/', '', (string) $request->input('code'));
        if (strlen($code) !== 6 || ! $this->second->fits($secret, $code)) {
            throw ValidationException::withMessages(['code' => 'These numbers are not right. Wait for the next ones in the app.']);
        }
        $request->session()->forget('second-step-secret');

        return redirect('/second-step')->with('spare-codes', $this->second->turnOn($request->user(), $secret));
    }
}
