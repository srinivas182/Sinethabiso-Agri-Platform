<?php

namespace App\Platform\Safety;

use App\Models\User;
use App\Platform\Brand\Brand;
use App\Platform\Mail\Mail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A short letter to one person about the own account. */
class SafetyLetter implements ShouldQueue
{
    use Queueable;

    private const WORDS = [
        'new' => ['Somebody signed in to your account', 'Your account was used on a computer or phone that we do not know. Was it you? Then all is well. Was it not you? Open your page and press "Sign out everywhere else", and tell your manager.'],
        'tries' => ['Somebody tries to open your account', 'Somebody typed a wrong password many times. They did not get in. If it was not you, choose a new password and turn on the second step.'],
    ];

    public function __construct(private readonly string $person, private readonly string $what) {}

    public static function to(User $person, string $what): void
    {
        if ($person->email !== null) {
            self::dispatch($person->id, $what);
        }
    }

    public function handle(Mail $mail, Brand $brand): void
    {
        $person = User::find($this->person);
        if ($person?->email === null || ! $mail->ready()) {
            return;
        }
        [$title, $text] = self::WORDS[$this->what];
        $mail->send($person->email, $person->name, $title.' ('.$brand->get()['name'].')', '<p style="font:18px/1.5 sans-serif">'.e($text).'</p><p><a href="'.e(url('/me')).'">'.e(url('/me')).'</a></p>', $text."\n\n".url('/me'));
    }
}
