<?php

namespace App\Platform\Safety;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;

/** Notices what a person would want to know: a sign-in from a new place, or somebody who tries many passwords. */
class SignInWatch
{
    private const COOKIE = 'been-here';

    /** People on one computer. Who signed in the longest time ago is forgotten first. */
    private const MOST = 12;

    public function __construct(private readonly History $history, private readonly Settings $settings) {}

    /** After the last step. The cookie is locked by the program, and holds only prints. */
    public function entered(Request $request, User $person): void
    {
        $mark = substr(hash_hmac('sha256', $person->id, (string) config('app.key')), 0, 20);
        $here = array_values(array_filter(explode('.', (string) $request->cookie(self::COOKIE)), fn (string $one): bool => $one !== ''));
        $new = ! in_array($mark, $here, true);
        Cookie::queue(Cookie::make(self::COOKIE, implode('.', array_slice([$mark, ...array_diff($here, [$mark])], 0, self::MOST)), 60 * 24 * 365));
        // The very first sign-in is new for sure, and needs no letter.
        // After the main key changed nobody has a known cookie any more, and a letter to everybody would only frighten.
        $changed = $this->settings->get('key.changed-at');
        if (! $new || $person->last_sign_in_at === null || (is_string($changed) && $person->last_sign_in_at->lt($changed))) {
            return;
        }
        $this->history->record('person.new-browser', 'person', $person->id, $person->name);
        SafetyLetter::to($person, 'new');
    }

    /** One time in an hour for each person. Who types an email that nobody has gets the same answer, and nothing is written down. */
    public function triedTooOften(?User $person): void
    {
        if ($person !== null && Cache::add("tried:{$person->id}", true, 3600)) {
            $this->history->record('person.tries', 'person', $person->id, $person->name);
            SafetyLetter::to($person, 'tries');
        }
        // For the page Health: many at once is an attack on everybody, and not one person who forgot a password.
        $key = 'watch.tries:'.now()->format('YmdH');
        Cache::add($key, 0, 7200);
        Cache::increment($key);
    }
}
