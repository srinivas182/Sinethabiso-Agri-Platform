<?php

namespace App\Platform\History;

use App\Models\User;
use App\Platform\Brand\Brand;
use App\Platform\Mail\Mail;
use App\Platform\People\Assignment;
use App\Platform\People\Role;
use App\Platform\People\Roles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Once a week the last number of the change history goes to the people who control. In their mailbox nobody here can change it. */
class SendSum implements ShouldQueue
{
    use Queueable;

    public function handle(Seals $seals, Mail $mail, Roles $roles, Brand $brand): void
    {
        $state = $seals->state();
        if ($state['sum'] === null || ! $mail->ready()) {
            return;
        }
        $keys = array_keys(array_filter($roles->all(), fn (Role $one): bool => in_array('audit.write', $one->abilities, true) || in_array('privacy.manage', $one->abilities, true)));
        $people = User::query()->whereNull('blocked_at')->whereNotNull('email')->whereIn('id', Assignment::query()->now()->whereIn('role', $keys)->select('user_id'))->limit(50)->get();
        $name = $brand->get()['name'];
        $code = implode(' ', str_split(substr($state['sum'], 0, 32), 4));
        $words = "This number proves the change history of {$name} up to today: {$code}. It covers ".number_format($state['lines'], 0, '', ' ').' lines. Keep this letter. On the page Change history you can write the number in, and see if everything before it is still the same.';
        foreach ($people as $one) {
            $mail->send((string) $one->email, $one->name, "{$name}: the number of this week", '<p style="font:18px/1.5 sans-serif">'.e($words).'</p><p><a href="'.e(url('/hq/history')).'">'.e(url('/hq/history')).'</a></p>', $words."\n\n".url('/hq/history'));
        }
    }
}
