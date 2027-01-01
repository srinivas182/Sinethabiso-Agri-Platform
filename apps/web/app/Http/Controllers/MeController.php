<?php

namespace App\Http\Controllers;

use App\Platform\History\History;
use App\Platform\History\HistoryEntry;
use App\Platform\Languages\Languages;
use App\Platform\People\PersonPhones;
use App\Platform\People\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MeController
{
    public function show(Request $request, PersonPhones $phones): Response
    {
        $me = $request->user();

        return Inertia::render('Me', [
            'person' => [
                'name' => $me->name, 'email' => $me->email, 'phone' => $me->phone === null ? null : Phone::hidden($me->phone),
                'language' => $me->language, 'secondStep' => $me->second_step_at !== null, 'spare' => count($me->second_step_spare ?? []),
            ],
            'id' => $me->id,
            'phones' => $phones->of($me),
            'languages' => Languages::NAMES,
            'visits' => HistoryEntry::query()->where('actor_id', $me->id)->where('action', 'person.signed-in')
                ->orderByDesc('happened_at')->limit(5)->get()
                ->map(fn (HistoryEntry $entry) => ['id' => $entry->id, 'at' => $entry->happened_at->toIso8601String(), 'from' => $entry->ip_address]),
        ]);
    }

    public function signOutElsewhere(Request $request, History $history): RedirectResponse
    {
        $me = $request->user();
        $me->forceFill(['signed_out_at' => now()])->save();
        $request->session()->put('signed_in_at', now()->getTimestamp() + 1);
        $history->record('person.signed-out-elsewhere', 'person', $me->id, $me->name);

        return back()->with('notice', 'You are signed out everywhere else');
    }
}
