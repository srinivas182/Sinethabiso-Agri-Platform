<?php

namespace Modules\ChangeHistory;

use App\Platform\History\History;
use App\Platform\History\HistoryEntry;
use App\Platform\History\SealHistory;
use App\Platform\History\Seals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChangeHistoryController
{
    public function __construct(private readonly Seals $seals) {}

    public function index(Request $request): Response
    {
        $entries = HistoryEntry::query()
            ->orderByDesc('happened_at')->orderByDesc('id')
            // A bookmark (cursor) instead of page numbers: as fast on page 1,000 as on page 1.
            ->cursorPaginate(25);

        return Inertia::render('hq/History', [
            'entries' => array_map(fn (HistoryEntry $entry) => [
                'id' => $entry->id,
                'at' => $entry->happened_at->toIso8601String(),
                'who' => $entry->actor_name,
                'action' => $entry->action,
                'subject' => $entry->subject_name,
                'reason' => $entry->reason,
            ], $entries->items()),
            'older' => $entries->nextPageUrl(),
            'newer' => $entries->previousPageUrl(),
            'proof' => $this->seals->state(),
            'today' => today()->toDateString(),
            'known' => $request->session()->get('known'),
        ]);
    }

    /** Reads all lines again, in the background. */
    public function check(History $history): RedirectResponse
    {
        $history->record('history.checked', 'history', 'all', 'Change history');
        SealHistory::dispatch(true);

        return back()->with('notice', 'It reads every line again. Look here in a minute');
    }

    /** Somebody wrote down a number some time ago. Is it still part of the chain? */
    public function known(Request $request): RedirectResponse
    {
        $sum = $request->validate(['sum' => 'required|string|max:100'], ['sum.*' => 'Write the number that you kept.'])['sum'];
        $at = $this->seals->known($sum);

        return back()->with('known', ['ok' => $at !== null, 'at' => $at]);
    }

    public function export(Request $request, History $history): StreamedResponse
    {
        $data = $request->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from'], ['*.*' => 'Choose the first and the last day.']);
        $zone = (string) config('tshala.zone');
        $from = Carbon::parse($data['from'], $zone)->startOfDay()->utc();
        $to = Carbon::parse($data['to'], $zone)->endOfDay()->utc()->min($from->copy()->addDays(31));
        $history->record('history.export', 'history', 'all', 'Change history', after: ['from' => $data['from'], 'to' => $data['to']]);

        return response()->streamDownload(function () use ($from, $to): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($this->seals->lines($from, $to) as $line) {
                fputcsv($out, $line, escape: '');
            }
            fclose($out);
        }, "change-history-{$data['from']}-{$data['to']}.csv", ['Content-Type' => 'text/csv; charset=utf-8']);
    }
}
