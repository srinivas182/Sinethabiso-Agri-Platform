<?php

namespace Modules\Landing;

use App\Platform\History\History;
use App\Platform\Languages\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DemoRequestsController
{
    public function index(Request $request): Response
    {
        $status = in_array($request->query('status'), DemoRequest::STATUSES, true) ? $request->query('status') : 'new';
        $page = DemoRequest::where('status', $status)->orderBy('created_at', $status === 'new' ? 'asc' : 'desc')->orderBy('id')
            ->cursorPaginate(25)->withQueryString();

        return Inertia::render('hq/DemoRequests', [
            'status' => $status,
            'waiting' => DemoRequest::where('status', 'new')->count(),
            'requests' => array_map(fn (DemoRequest $one) => [
                'id' => $one->id, 'name' => $one->name, 'organisation' => $one->organisation, 'contact' => $one->contact,
                'size' => $one->size, 'language' => Languages::NAMES[$one->language] ?? $one->language,
                'status' => $one->status, 'at' => $one->created_at->toIso8601String(),
            ], $page->items()),
            'next' => $page->nextPageUrl(),
            'previous' => $page->previousPageUrl(),
        ]);
    }

    public function update(Request $request, DemoRequest $demoRequest, History $history): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(DemoRequest::STATUSES)]])['status'];
        $before = $demoRequest->status;
        $demoRequest->update(['status' => $status]);
        // No name or number here: the history cannot be erased, and the form promises that they can be.
        $history->record('demo-request.'.$status, 'demo-request', $demoRequest->id, 'a demo request', ['status' => $before], ['status' => $status]);

        return back()->with('notice', ['new' => 'Back with the new ones', 'called' => 'Marked as called', 'done' => 'Marked as done'][$status]);
    }
}
