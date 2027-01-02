<?php

namespace Modules\Partners;

use Illuminate\Support\Facades\DB;
use Modules\Market\Moved;

/** Writes down what partners must hear, and sends what is due. */
class Outbox
{
    public function __construct(private readonly Shapes $shapes) {}

    public function write(Moved $moved): void
    {
        $hooks = Hook::query()->whereNull('off_at')->whereHas('partner', fn ($query) => $query->where('buyer_id', $moved->order->buyer_id)->whereNull('stopped_at'))->get()->filter(fn (Hook $one): bool => in_array($moved->step, $one->steps, true));
        if ($hooks->isEmpty()) {
            return;
        }
        $body = ['order' => $this->shapes->order($moved->order->refresh()->load(['lines', 'income', 'buyer.area', 'place.area'])), ...$moved->more];
        foreach ($hooks as $hook) {
            $send = Send::create(['hook_id' => $hook->id, 'step' => $moved->step, 'about' => $moved->order->number, 'body' => $body, 'next_at' => now()]);
            Sending::dispatch($send->id)->afterCommit();
        }
    }

    /** What waits for another try, and what was lost with a server. */
    public function due(): void
    {
        foreach (DB::table('partner_sends')->whereNotNull('next_at')->where('next_at', '<=', now())->orderBy('next_at')->limit(2000)->pluck('id') as $id) {
            Sending::dispatch((string) $id);
        }
    }

    public function again(Send $send): void
    {
        $send->update(['next_at' => now(), 'tries' => 0, 'done_at' => null]);
        Sending::dispatch($send->id);
    }

    public function eraseOld(): void
    {
        DB::table('partner_sends')->whereNull('next_at')->where('created_at', '<', now()->subDays(30))->delete();
        DB::table('partner_once')->where('created_at', '<', now()->subDays(7))->delete();
        DB::table('partner_calls')->where('created_at', '<', now()->subDays(30))->delete();
    }
}
