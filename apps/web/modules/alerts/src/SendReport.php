<?php

namespace Modules\Alerts;

use App\Models\User;
use App\Platform\Mail\Mail;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** One letter to one person. */
class SendReport implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 600, 3600, 7200];

    public function __construct(private readonly string $order, private readonly string $day) {}

    public function handle(Mail $mail, Letters $letters, Access $access): void
    {
        $order = DB::table('report_orders')->where('id', $this->order)->first();
        if ($order === null || ! $mail->ready() || ($order->last_on !== null && $order->last_on >= $this->day)) {
            return;
        }
        $person = User::whereNull('blocked_at')->find($order->user_id);
        $area = Area::find($order->area_id);
        // Somebody who works there no more gets no more letters.
        if ($person?->email === null || $area === null || ! $access->may($person, 'reports.see', $area)) {
            DB::table('report_orders')->where('id', $order->id)->delete();

            return;
        }
        $letter = $letters->of($area, $person, $order->every);
        $mail->send($person->email, $person->name, $letter['title'], $letter['html'], $letter['text']);
        DB::table('report_orders')->where('id', $order->id)->update(['last_on' => $this->day]);
    }
}
