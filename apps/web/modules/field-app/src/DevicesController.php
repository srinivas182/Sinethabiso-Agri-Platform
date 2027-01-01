<?php

namespace Modules\FieldApp;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\People;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** A phone was lost: the person, or a manager, presses one button. */
class DevicesController
{
    public function erase(Request $request, User $person, Device $device, People $people, History $history): RedirectResponse
    {
        abort_unless($device->user_id === $person->id, 404);
        abort_unless($request->user()->is($person) || $people->canManage($request->user(), $person), 403);
        DB::transaction(function () use ($device, $person, $history): void {
            $device->update(['erase_at' => now()]);
            $history->record('device.erase', 'person', $person->id, $person->name, after: ['phone' => $device->name]);
        });

        return back()->with('notice', 'The phone is closed. It erases itself when it is online again');
    }

    /** @return list<array<string, mixed>> */
    public static function of(User $person): array
    {
        return Device::where('user_id', $person->id)->where(fn ($query) => $query->whereNull('erased_at')->orWhere('erased_at', '>', now()->subDays(30)))
            ->orderByDesc('signed_in_at')->limit(10)->get()->map(fn (Device $one) => [
                'id' => $one->id, 'name' => $one->name, 'seen' => ($one->seen_at ?? $one->signed_in_at)->toIso8601String(),
                'state' => $one->erased_at !== null ? 'erased' : ($one->erase_at !== null ? 'closing' : 'on'),
            ])->values()->all();
    }
}
