<?php

namespace App\Platform\SignIn;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/** Six numbers by SMS. They work once, for ten minutes, and five wrong tries end them. */
class PhoneCodes
{
    private const MINUTES = 10;

    /** Too many messages were asked for this number. Null when it is fine. */
    public function wait(string $phone): ?int
    {
        foreach ([$this->key('send', $phone) => [3, 600], $this->key('send-day', $phone) => [10, 86400]] as $key => [$most, $seconds]) {
            if (RateLimiter::tooManyAttempts($key, $most)) {
                return (int) ceil(RateLimiter::availableIn($key) / 60);
            }
        }

        return null;
    }

    /** Only a number we know costs a message. The visitor cannot see the difference. */
    public function send(string $phone): ?string
    {
        RateLimiter::hit($this->key('send', $phone), 600);
        RateLimiter::hit($this->key('send-day', $phone), 86400);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        if (! User::where('phone', $phone)->whereNull('blocked_at')->exists()) {
            return null;
        }
        Cache::put($this->key('code', $phone), $this->hash($phone, $code), self::MINUTES * 60);
        RateLimiter::clear($this->key('tries', $phone));
        SendCode::dispatch($phone, $code);

        return $code;
    }

    /**
     * For somebody who is not here yet. Every message costs money, so there are limits for one address and for the whole day.
     *
     * @return string|null Null when there were too many
     */
    public function sendNew(string $phone, string $address, int $aDay = 500): ?string
    {
        $limits = ['phone-new:'.hash('sha256', $address) => [20, 3600], 'phone-new-all' => [$aDay, 86400]];
        foreach ($limits as $key => [$most, $seconds]) {
            if (RateLimiter::tooManyAttempts($key, $most)) {
                return null;
            }
        }
        foreach ($limits as $key => [$most, $seconds]) {
            RateLimiter::hit($key, $seconds);
        }
        RateLimiter::hit($this->key('send', $phone), 600);
        RateLimiter::hit($this->key('send-day', $phone), 86400);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->key('code', $phone), $this->hash($phone, $code), self::MINUTES * 60);
        RateLimiter::clear($this->key('tries', $phone));
        SendCode::dispatch($phone, $code);

        return $code;
    }

    public function check(string $phone, string $code): bool
    {
        $tries = $this->key('tries', $phone);
        // Counted before looking, so that many guesses at the same moment do not help.
        if (RateLimiter::hit($tries, self::MINUTES * 60) > 5) {
            Cache::forget($this->key('code', $phone));

            return false;
        }
        $saved = Cache::get($this->key('code', $phone));
        if (! is_string($saved) || ! hash_equals($saved, $this->hash($phone, $code))) {
            return false;
        }

        // Whoever takes it away first signs in. A second use finds nothing.
        return Cache::pull($this->key('code', $phone)) !== null;
    }

    private function hash(string $phone, string $code): string
    {
        return hash_hmac('sha256', $phone.$code, (string) config('app.key'));
    }

    private function key(string $what, string $phone): string
    {
        return "phone-{$what}:".hash('sha256', $phone);
    }
}
