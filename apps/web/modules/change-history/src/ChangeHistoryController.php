<?php

namespace Modules\ChangeHistory;

use App\Platform\History\HistoryEntry;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChangeHistoryController
{
    public function __invoke(Request $request): Response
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
        ]);
    }
}
