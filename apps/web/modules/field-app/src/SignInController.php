<?php

namespace Modules\FieldApp;

use App\Models\User;
use App\Platform\Field\FieldParts;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Phone;
use App\Platform\SignIn\PhoneCodes;
use App\Platform\SignIn\SecondStep;
use App\Platform\SignIn\SendCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The same steps as on the website. Between two steps the phone holds a ticket that lives ten minutes. */
class SignInController
{
    public function __construct(
        private readonly PhoneCodes $codes,
        private readonly SecondStep $second,
        private readonly Access $access,
        private readonly History $history,
        private readonly FieldParts $parts,
    ) {}

    public function askCode(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        if (! SendCode::canSend() && app()->isProduction()) {
            $this->no('phone', 'farmer.signin.no-sms');
        }
        $address = 'sign-in-address:'.sha1((string) $request->ip());
        if (RateLimiter::tooManyAttempts($address, 300) || $this->codes->wait($phone) !== null) {
            $this->no('phone', 'farmer.signin.wait');
        }
        RateLimiter::hit($address, 300);
        $code = $this->codes->send($phone);

        return response()->json(['phone' => Phone::hidden($phone), 'demoCode' => app()->isProduction() || SendCode::canSend() ? null : $code]);
    }

    public function checkCode(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        if (! $this->codes->check($phone, (string) preg_replace('/\D/', '', (string) $request->input('code')))) {
            $this->no('code', 'farmer.signin.code.problem');
        }
        $people = User::where('phone', $phone)->whereNull('blocked_at')->orderBy('name')->limit(12)->get()
            ->filter(fn (User $one) => array_intersect($this->parts->rights(), $this->access->abilities($one)) !== [])->values();
        if ($people->isEmpty()) {
            $this->no('code', 'This app is for people who visit farmers. Use the website instead.');
        }

        return $people->count() === 1 ? $this->next($request, $people->sole()) : response()->json([
            'step' => 'who', 'ticket' => $this->ticket('who', $people->modelKeys()),
            'people' => $people->map(fn (User $one) => ['id' => $one->id, 'name' => $one->name]),
        ]);
    }

    public function who(Request $request): JsonResponse
    {
        $ids = $this->open($request, 'who');
        $id = (string) $request->input('id');
        if (! in_array($id, $ids, true)) {
            $this->no('ticket', 'farmer.signin.wait');
        }
        Cache::forget($this->key('who', (string) $request->input('ticket')));

        return $this->next($request, User::findOrFail($id));
    }

    public function secondStep(Request $request): JsonResponse
    {
        $ids = $this->open($request, 'second');
        $person = $ids === [] ? null : User::whereKey($ids)->whereNull('blocked_at')->first();
        if ($person === null) {
            $this->no('ticket', 'farmer.signin.wait');
        }
        $key = 'second-step:'.$person->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->no('code', 'farmer.signin.wait');
        }
        RateLimiter::hit($key, 300);
        if (! $this->second->check($person, (string) $request->input('code'))) {
            $this->no('code', 'farmer.signin.code.problem');
        }
        RateLimiter::clear($key);
        Cache::forget($this->key('second', (string) $request->input('ticket')));

        return $this->enter($request, $person);
    }

    public function destroy(Request $request): JsonResponse
    {
        $request->attributes->get('device')->delete();

        return response()->json(['bye' => true]);
    }

    private function next(Request $request, User $person): JsonResponse
    {
        if ($person->second_step_at !== null) {
            return response()->json(['step' => 'second', 'ticket' => $this->ticket('second', [$person->id])]);
        }
        if (config('tshala.second_step') && $this->access->needsSecondStep($person)) {
            $this->no('code', 'Your role needs a second step. Set it up on the website first, then come back.');
        }

        return $this->enter($request, $person);
    }

    private function enter(Request $request, User $person): JsonResponse
    {
        $token = Str::random(64);
        $name = trim(mb_substr((string) $request->input('device'), 0, 80)) ?: 'Phone';
        DB::transaction(function () use ($person, $token, $name): void {
            $device = Device::create(['user_id' => $person->id, 'name' => $name, 'token_hash' => hash('sha256', $token), 'signed_in_at' => now()->addSecond()]);
            $person->forceFill(['last_sign_in_at' => now()])->save();
            $this->history->record('device.added', 'person', $person->id, $person->name, after: ['phone' => $device->name], actor: $person);
        });

        return response()->json(['step' => 'done', 'token' => $token, 'id' => $person->id, 'name' => $person->name]);
    }

    /** @param array<int, string> $ids */
    private function ticket(string $step, array $ids): string
    {
        $ticket = Str::random(40);
        Cache::put($this->key($step, $ticket), array_values($ids), 600);

        return $ticket;
    }

    /** @return list<string> */
    private function open(Request $request, string $step): array
    {
        return Cache::get($this->key($step, (string) $request->input('ticket')), []);
    }

    private function key(string $step, string $ticket): string
    {
        return "app-sign-in:{$step}:".hash('sha256', $ticket);
    }

    private function phone(Request $request): string
    {
        return Phone::clean((string) $request->input('phone')) ?? $this->no('phone', 'farmer.signin.phone.problem');
    }

    private function no(string $field, string $text): never
    {
        throw ValidationException::withMessages([$field => $text]);
    }
}
