<?php

namespace Modules\Alerts;

use App\Platform\Mail\Mail;
use App\Platform\Modules\ModuleManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\Messages\Messages;

/** Decides who gets a letter or an SMS, and gives each person an own small job. One letter for all that is new, never one for each. */
class TellPeople implements ShouldQueue
{
    use Queueable;

    /** @param 'now'|'day' $when */
    public function __construct(private readonly string $when) {}

    public function handle(ModuleManager $modules, Mail $mail): void
    {
        if (! $modules->isOn('alerts')) {
            return;
        }
        $sms = $modules->isOn('messages') && app(Messages::class)->post() !== null;
        if (! $sms && ! $mail->ready()) {
            return;
        }
        // "now": only bad things. "day": once each morning, what is open and was not read.
        DB::table('alerts')->join('users', 'users.id', '=', 'alerts.user_id')->leftJoin('alert_choices', 'alert_choices.user_id', '=', 'alerts.user_id')
            ->whereNull('gone_at')->whereNull('seen_at')->whereNull('told_at')->whereNull('users.blocked_at')
            ->when($this->when === 'now', fn ($query) => $query->where('tone', 'bad')->where(fn ($some) => $some->where('alert_choices.email', 'now')->orWhere('alert_choices.sms', true)),
                fn ($query) => $query->whereRaw("coalesce(alert_choices.email, 'day') <> 'no'"))
            ->distinct()->orderBy('alerts.user_id')->select('alerts.user_id')->chunk(500, fn ($rows) => $rows->each(fn (object $one) => TellOne::dispatch($one->user_id, $this->when)));
    }
}
