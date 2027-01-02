<?php

namespace Modules\Support;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Access;
use App\Platform\People\Assignment;
use App\Platform\People\Phone;
use App\Platform\People\Roles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Farmers\Farmer;

/**
 * Help by phone. A helper finds nobody by a name, sees nothing before the person proved who is calling and said yes,
 * never sees money or a farm, and never does something in the name of the person.
 */
class Desk
{
    /** The questions. The helper types what the person says, and hears only "right" or "wrong". */
    public const QUESTIONS = ['card' => 'Which number stands on your farmer card?', 'born' => 'In which year were you born?', 'area' => 'In which ward or area are you?'];

    public function __construct(private readonly History $history, private readonly Access $access, private readonly Roles $roles, private readonly ModuleManager $modules) {}

    /** @param array{name: string, phone: string, about: string, words: string|null} $data */
    public function ask(?User $me, array $data): Call
    {
        $phone = Phone::clean($data['phone']) ?? throw new Wrong('This is no phone number.');
        $farmer = $me === null ? null : Farmer::query()->where('user_id', $me->id)->value('id');
        $open = Call::query()->where('phone', $phone)->where('state', '<>', 'done')->first();
        if ($open !== null) {
            return $open;
        }

        return Call::create(['number' => 'C-'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 7)), 'person_id' => $me?->id, 'farmer_id' => $farmer, 'name' => $data['name'], 'phone' => $phone, 'about' => $data['about'], 'words' => $data['words']]);
    }

    /** Two helpers never call the same person. */
    public function take(User $by, Call $call): void
    {
        if (Call::whereKey($call->id)->where('state', 'open')->update(['state' => 'busy', 'by_id' => $by->id, 'by' => $by->name, 'updated_at' => now()]) === 0) {
            throw new Wrong('Somebody else took this call.');
        }
    }

    public function giveBack(User $by, Call $call): void
    {
        Call::whereKey($call->id)->where('state', 'busy')->where('by_id', $by->id)->update(['state' => 'open', 'by_id' => null, 'by' => null, 'updated_at' => now()]);
    }

    public function finish(User $by, Call $call, string $answer): void
    {
        DB::transaction(function () use ($by, $call, $answer): void {
            if (Call::whereKey($call->id)->where('state', 'busy')->where('by_id', $by->id)->update(['state' => 'done', 'answer' => $answer, 'done_at' => now(), 'updated_at' => now()]) === 0) {
                throw new Wrong('Take the call first.');
            }
            $this->history->record('support.done', 'call', $call->id, $call->number, actor: $by);
        });
    }

    /**
     * By a whole phone number or a whole card number, never by a name.
     *
     * @return list<array{id: string, name: string, role: string, questions: array<string, string>}>
     */
    public function find(User $by, string $words): array
    {
        if (! RateLimiter::attempt("support-find:{$by->id}", 60, fn (): bool => true, 3600)) {
            throw new Wrong('You looked for many people in this hour. Wait a moment.');
        }
        $phone = Phone::clean($words);
        $card = strtoupper(trim($words));
        $people = User::query()->where(fn ($query) => $query->when($phone !== null, fn ($some) => $some->orWhere('phone', $phone))->orWhereIn('id', Farmer::query()->here()->where('number', $card)->select('user_id')))->where('is_owner', false)->limit(6)->get();

        return array_values($people->map(fn (User $one): array => [
            'id' => $one->id,
            // Enough to know that it is the one on the phone, and no more.
            'name' => mb_substr($one->name, 0, 1).'…',
            'role' => $this->roleOf($one), 'questions' => $this->questionsFor($one, $phone !== null),
        ])->all());
    }

    /** The person answered, and said yes. */
    public function look(User $by, User $person, string $question, string $answer, string $why): Look
    {
        if ($by->is($person) || $person->is_owner) {
            throw new Wrong('You cannot open this person.');
        }
        if (! isset($this->questionsFor($person, true)[$question])) {
            throw new Wrong('Choose another question.');
        }
        $key = "support-prove:{$person->id}";
        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw new Wrong('Three answers were wrong. Nobody can open this person for an hour.');
        }
        if (! $this->right($person, $question, $answer)) {
            RateLimiter::hit($key, 3600);
            $this->history->record('support.wrong', 'person', $person->id, $person->name, actor: $by);
            throw new Wrong('This is not right. Ask the person again.');
        }

        return DB::transaction(function () use ($by, $person, $question, $why): Look {
            $look = Look::create(['agent_id' => $by->id, 'agent' => $by->name, 'person_id' => $person->id, 'why' => $why, 'asked' => $question, 'until' => now()->addMinutes(Look::MINUTES), 'created_at' => now()]);
            $this->history->record('support.looked', 'person', $person->id, $person->name, reason: $why, actor: $by);

            return $look;
        });
    }

    /** @return array<string, mixed> Only what explains why something does not work */
    public function facts(Look $look): array
    {
        $person = $look->person;
        $farmer = Farmer::query()->here()->where('user_id', $person->id)->first();
        $phones = $this->modules->isOn('field-app') ? DB::table('devices')->where('user_id', $person->id)->whereNull('erased_at')->orderByDesc('signed_in_at')->limit(5)->get(['id', 'name', 'seen_at', 'signed_in_at', 'app_version', 'erase_at'])->all() : [];
        $sms = $farmer === null || ! $this->modules->isOn('messages') ? [] : DB::table('message_lines')->where('farmer_id', $farmer->id)->where('day', '>', today()->subDays(30)->toDateString())->orderByDesc('day')->limit(5)->get(['day', 'state'])->all();

        return [
            'name' => $person->name, 'role' => $this->roleOf($person), 'language' => $person->language, 'phoneEnd' => $person->phone === null ? null : substr($person->phone, -3),
            'blocked' => $person->blocked_at !== null, 'signedIn' => $person->last_sign_in_at?->toIso8601String(), 'second' => $person->second_step_at !== null,
            'messages' => $farmer === null ? null : ($farmer->answers['messages'] ?? null), 'farmer' => $farmer?->id,
            'phones' => array_map(fn (object $one): array => ['id' => $one->id, 'name' => $one->name, 'seen' => $one->seen_at ?? $one->signed_in_at, 'version' => $one->app_version, 'closing' => $one->erase_at !== null], $phones),
            'sms' => array_map(fn (object $one): array => ['day' => $one->day, 'state' => $one->state], $sms),
        ];
    }

    /** A lost phone: it erases itself, and everybody who signed in with it is out. */
    public function closePhone(User $by, Look $look, string $device): void
    {
        DB::transaction(function () use ($by, $look, $device): void {
            $name = DB::table('devices')->where('id', $device)->where('user_id', $look->person_id)->value('name') ?? throw new Wrong('This phone is not there any more.');
            DB::table('devices')->where('id', $device)->update(['erase_at' => now(), 'updated_at' => now()]);
            $this->history->record('device.erase', 'person', $look->person_id, $look->person->name, after: ['phone' => $name], actor: $by);
        });
    }

    public function signOut(User $by, Look $look): void
    {
        DB::transaction(function () use ($by, $look): void {
            $look->person->forceFill(['signed_out_at' => now()])->save();
            $this->history->record('support.signed-out', 'person', $look->person_id, $look->person->name, actor: $by);
        });
    }

    /** @return array<string, string> */
    private function questionsFor(User $person, bool $byPhone): array
    {
        $farmer = Farmer::query()->here()->where('user_id', $person->id)->first(['id', 'born']);

        return array_filter(self::QUESTIONS, fn (string $key): bool => match ($key) {
            'card' => $byPhone && $farmer !== null, 'born' => $farmer?->born !== null,
            // The name of a ward is easy to guess for a farmer, so it is only for staff.
            default => $farmer === null && $this->access->of($person)->isNotEmpty(),
        }, ARRAY_FILTER_USE_KEY);
    }

    private function right(User $person, string $question, string $answer): bool
    {
        $clean = fn (string $one): string => (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($one));
        $farmer = Farmer::query()->here()->where('user_id', $person->id)->first();

        return match ($question) {
            'card' => $farmer !== null && hash_equals($clean($farmer->number), $clean($answer)),
            'born' => $farmer?->born !== null && $clean($answer) === (string) $farmer->born,
            default => $this->access->of($person)->contains(fn (Assignment $one): bool => $clean($one->area->name) === $clean($answer)),
        };
    }

    private function roleOf(User $person): string
    {
        $roles = $this->access->of($person);

        return $roles->isEmpty() ? 'No role' : (string) $this->roles->find($roles->first()->role)?->name;
    }
}
