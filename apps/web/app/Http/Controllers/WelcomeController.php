<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Platform\History\History;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** The first visit of an invited person: they choose a password. Also used when somebody forgot it. */
class WelcomeController
{
    public function show(string $token): Response
    {
        $person = $this->find($token);

        return Inertia::render('Welcome', ['name' => $person?->name, 'email' => $person?->email, 'address' => "/welcome/{$token}"]);
    }

    public function store(Request $request, string $token, History $history): RedirectResponse
    {
        $password = $request->validate(
            ['password' => ['required', 'string', 'max:255', Password::min(12)]],
            ['password.*' => 'Use 12 letters or more. Four words together are easy to remember.'],
        )['password'];

        $done = DB::transaction(function () use ($token, $password, $history): bool {
            $person = $this->find($token, lock: true);
            if ($person === null) {
                return false;
            }
            $person->forceFill(['password' => $password, 'invite_hash' => null, 'invite_until' => null, 'signed_out_at' => now()])->save();
            $history->record('person.password', 'person', $person->id, $person->name, actor: $person);

            return true;
        });

        return $done ? redirect('/sign-in?with=email')->with('notice', 'Your password is saved. Sign in now') : redirect("/welcome/{$token}");
    }

    private function find(string $token, bool $lock = false): ?User
    {
        $query = User::where('invite_hash', hash('sha256', $token))->where('invite_until', '>', now())->whereNull('blocked_at');

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }
}
