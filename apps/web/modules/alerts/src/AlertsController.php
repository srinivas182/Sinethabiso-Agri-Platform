<?php

namespace Modules\Alerts;

use App\Platform\Mail\Mail;
use App\Platform\Modules\ModuleManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Messages\Messages;

/** Everybody sees only the own alerts. */
class AlertsController
{
    public function index(Request $request, Mail $mail, ModuleManager $modules): Response
    {
        $me = $request->user();
        $open = Alert::query()->openFor($me)->orderBy('tone')->orderByDesc('created_at')->limit(100)->get();
        $choice = DB::table('alert_choices')->where('user_id', $me->id)->first();
        $page = Inertia::render('alerts/Index', [
            'open' => $open->map(fn (Alert $one) => $one->toPage()), 'solved' => Alert::query()->where('user_id', $me->id)->where('gone_at', '>', now()->subDays(7))->orderByDesc('gone_at')->limit(10)->get()->map(fn (Alert $one) => $one->toPage()),
            'choice' => ['email' => $choice->email ?? 'day', 'sms' => (bool) ($choice->sms ?? false)],
            'ways' => ['email' => $me->email !== null, 'phone' => $me->phone !== null, 'mailReady' => $mail->ready(), 'smsReady' => $modules->isOn('messages') && app(Messages::class)->post() !== null],
        ]);
        // Opened is seen. The page that is made now still shows what was new.
        Alert::whereKey($open->whereNull('seen_at')->modelKeys())->update(['seen_at' => now()]);

        return $page;
    }

    public function choose(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|in:now,day,no', 'sms' => 'required|boolean']);
        DB::table('alert_choices')->upsert(['user_id' => $request->user()->id, 'email' => $data['email'], 'sms' => (bool) $data['sms']], ['user_id'], ['email', 'sms']);

        return back()->with('notice', 'Saved');
    }
}
