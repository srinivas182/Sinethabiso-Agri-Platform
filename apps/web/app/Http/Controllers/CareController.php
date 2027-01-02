<?php

namespace App\Http\Controllers;

use App\Platform\Care\Care;
use App\Platform\History\History;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Updates and backups, for the customer: what runs, what comes, and if the backup can be read. */
class CareController
{
    public function show(Care $care): Response
    {
        return Inertia::render('hq/Care', ['version' => config('tshala.version'), 'build' => config('tshala.build'), 'note' => (object) $care->noted(), 'wish' => $care->wish(), 'go' => $care->go(), 'most' => Care::MOST_DAYS]);
    }

    /** At which hour, not now, or at once. */
    public function want(Request $request, Care $care, History $history): RedirectResponse
    {
        $data = $request->validate(['what' => 'required|in:hour,hold,now', 'hour' => 'required_if:what,hour|integer|between:0,23', 'days' => 'required_if:what,hold|integer|between:0,'.Care::MOST_DAYS], ['hour.*' => 'Choose an hour.', 'days.*' => 'An update can wait for '.Care::MOST_DAYS.' days.']);
        $until = $data['what'] === 'hold' && (int) $data['days'] > 0 ? now()->timezone((string) config('tshala.zone'))->addDays((int) $data['days'])->toDateString() : null;
        DB::transaction(function () use ($data, $until, $care, $history): void {
            $care->want(match ($data['what']) {
                'hour' => ['from' => (int) $data['hour']],
                'hold' => ['hold' => $until, 'now' => false],
                default => ['now' => true, 'hold' => null],
            });
            $history->record('care.wish', 'care', 'updates', 'the updates', after: match ($data['what']) {
                'hour' => ['hour' => (int) $data['hour']],
                'hold' => ['not before' => $until ?? 'now'],
                default => ['now' => true],
            });
        });

        return back()->with('notice', match ($data['what']) {
            'hour' => 'Updates come at this hour',
            'hold' => $until === null ? 'Updates come again' : 'Updates wait',
            default => 'It starts in a few minutes',
        });
    }
}
