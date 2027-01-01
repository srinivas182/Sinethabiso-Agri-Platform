<?php

namespace Modules\Alerts;

use App\Models\User;
use App\Platform\Brand\Brand;
use App\Platform\Mail\Mail;
use App\Platform\Modules\ModuleManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Modules\Messages\Hours;
use Modules\Messages\Messages;

class TellOne implements ShouldQueue
{
    use Queueable;

    /** SMS to one person in a day. */
    private const SMS = 3;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 600, 3600];

    /** @param 'now'|'day' $when */
    public function __construct(private readonly string $user, private readonly string $when) {}

    public function handle(Mail $mail, Brand $brand, ModuleManager $modules): void
    {
        $person = User::whereNull('blocked_at')->find($this->user);
        if ($person === null) {
            return;
        }
        $choice = DB::table('alert_choices')->where('user_id', $person->id)->first();
        $list = Alert::query()->openFor($person)->whereNull('seen_at')->whereNull('told_at')->when($this->when === 'now', fn ($query) => $query->where('tone', 'bad'))->orderBy('tone')->orderByDesc('created_at')->limit(30)->get();
        if ($list->isEmpty()) {
            return;
        }
        $told = false;
        $email = $choice->email ?? 'day';
        if ($person->email !== null && $mail->ready() && ($email === 'now' || ($email === 'day' && $this->when === 'day'))) {
            $name = $brand->get()['name'];
            $title = $list->count() === 1 ? $list[0]->title : "{$list->count()} things need you";
            $mail->send($person->email, $person->name, $title, View::file(__DIR__.'/../views/alerts.blade.php', ['person' => $person, 'list' => $list, 'brand' => $name, 'url' => url('/hq/alerts')])->render(),
                implode("\n", $list->map(fn (Alert $one): string => "- {$one->title} {$one->text}")->all())."\n\n".url('/hq/alerts'));
            $told = true;
        }
        // An SMS is only for what cannot wait, and only for who asked for it.
        if ($this->when === 'now' && ($choice->sms ?? false) && $person->phone !== null && $modules->isOn('messages') && app(Hours::class)->open(now())) {
            $post = app(Messages::class)->post();
            if ($post !== null && RateLimiter::attempt("alert-sms:{$person->id}", self::SMS, fn () => true, 86400)) {
                $more = $list->count() - 1;
                $post->send([['words' => $brand->get()['name'].': '.$list[0]->title.($more > 0 ? " And {$more} more." : '').' '.url('/hq/alerts'), 'to' => [$person->phone]]], crc32($list[0]->id) & 0x7FFFFFFF);
                $told = true;
            }
        }
        if ($told) {
            Alert::whereKey($list->modelKeys())->update(['told_at' => now()]);
        }
    }
}
