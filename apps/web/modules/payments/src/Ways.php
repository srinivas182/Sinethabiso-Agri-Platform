<?php

namespace Modules\Payments;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Access;
use App\Platform\People\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Farmers\Farmer;
use Modules\Messages;

/**
 * Where the money goes. A thief changes the account first, so a change needs a second person, waits some days,
 * and the farmer hears about it on the phone that we know.
 */
class Ways
{
    /** key => [name, branch code for all branches] The service that pays checks them again. */
    public const BANKS = [
        'absa' => ['Absa', '632005'], 'africanbank' => ['African Bank', '430000'], 'capitec' => ['Capitec', '470010'], 'discovery' => ['Discovery Bank', '679000'], 'fnb' => ['FNB', '250655'],
        'nedbank' => ['Nedbank', '198765'], 'standard' => ['Standard Bank', '051001'], 'tyme' => ['TymeBank', '678910'],
    ];

    /** So many days somebody can say "this was not me". */
    public const WAIT = 3;

    /** From so many farmers with one account on, a person looks twice. */
    public const SHARED = 3;

    public function __construct(private readonly History $history, private readonly Access $access, private readonly ModuleManager $modules) {}

    /** @param array{kind: string, bank?: string|null, number: string, holder?: string|null, id?: string|null} $data */
    public function ask(User $by, Farmer $farmer, array $data): PayWay
    {
        $number = $data['kind'] === 'bank' ? (string) preg_replace('/\D/', '', $data['number']) : Phone::clean($data['number']);
        if ($number === null || ($data['kind'] === 'bank' && preg_match('/^\d{7,13}$/', $number) !== 1)) {
            throw new Wrong($data['kind'] === 'bank' ? 'The number of an account has 7 to 13 digits.' : 'This is not a phone number.');
        }

        return DB::transaction(function () use ($by, $farmer, $data, $number): PayWay {
            // The newest question counts.
            PayWay::query()->where('farmer_id', $farmer->id)->where('state', 'asks')->update(['state' => 'old', 'updated_at' => now()]);
            $way = PayWay::create([
                ...(isset($data['id']) ? ['id' => $data['id']] : []), 'farmer_id' => $farmer->id, 'area_id' => $farmer->area_id, 'area_path' => $farmer->area_path, 'kind' => $data['kind'],
                'details' => ['number' => $number, ...($data['kind'] === 'bank' ? ['bank' => $data['bank'] ?? '', 'holder' => $data['holder'] ?? $farmer->name] : [])],
                'last' => substr($number, -4), 'hash' => self::print($data['kind'], ['number' => $number, 'bank' => $data['bank'] ?? '']), 'asked_by_id' => $by->id, 'asked_by' => $by->name, 'by_farmer' => $farmer->user_id === $by->id,
            ]);
            $this->note('pay-way.asked', $by, $farmer, $way);

            return $way;
        });
    }

    /** @param array<string, string> $details */
    public static function print(string $kind, array $details, ?string $key = null): string
    {
        return hash_hmac('sha256', $kind.($kind === 'bank' ? $details['bank'] ?? '' : '').$details['number'], $key ?? (string) config('app.key'));
    }

    /** How many other farmers have the same account. A family is normal, and a whole ward is not. */
    public function others(PayWay $way): int
    {
        return (int) DB::table('pay_ways')->where('hash', $way->hash)->where('farmer_id', '!=', $way->farmer_id)->whereIn('state', ['asks', 'agreed'])->distinct()->count('farmer_id');
    }

    public function decide(User $by, PayWay $way, bool $yes, ?string $why): void
    {
        $change = DB::transaction(function () use ($by, $way, $yes, $why): bool {
            $way = PayWay::with('farmer.area')->whereKey($way->id)->lockForUpdate()->firstOrFail();
            match (true) {
                $way->state !== 'asks' => throw new Wrong('Somebody decided already.'),
                $way->asked_by_id === $by->id || $this->access->sameSide($by, $way->asked_by_id, 'jobs.give', $way->farmer->area) => throw new Wrong('You wrote this yourself. Another person looks at it.'),
                $way->farmer->user_id === $by->id => throw new Wrong('This is your own money. Another person looks at it.'),
                default => null,
            };
            $before = $this->of($way->farmer_id) !== null;
            $way->update(['state' => $yes ? 'agreed' : 'refused', 'agreed_by' => $this->access->signature($by, 'jobs.give', $way->farmer->area), 'why' => $yes ? null : $why, 'from_on' => $yes ? today()->addDays($before ? self::WAIT : 0) : null]);
            $this->note($yes ? 'pay-way.agreed' : 'pay-way.refused', $by, $way->farmer, $way, $why);

            return $yes && $before;
        });
        if ($change) {
            $this->tell($way->refresh());
        }
    }

    /** "This was not me." One touch of the farmer, and the old way stays. */
    public function stop(User $by, PayWay $way): void
    {
        DB::transaction(function () use ($by, $way): void {
            $way = PayWay::with('farmer')->whereKey($way->id)->lockForUpdate()->firstOrFail();
            if (! in_array($way->state, ['asks', 'agreed'], true)) {
                throw new Wrong('This is not in use any more.');
            }
            $way->update(['state' => 'stopped']);
            $this->note('pay-way.stopped', $by, $way->farmer, $way);
        });
    }

    /** The way that is good today. */
    public function of(string $farmer): ?PayWay
    {
        return PayWay::query()->where('farmer_id', $farmer)->where('state', 'agreed')->where('from_on', '<=', today()->toDateString())->orderByDesc('from_on')->orderByDesc('created_at')->first();
    }

    public function mayDecide(User $me, PayWay $way): bool
    {
        return $way->state === 'asks' && $way->asked_by_id !== $me->id && $way->farmer->user_id !== $me->id && ($this->access->may($me, 'payments.prepare') || ($this->access->may($me, 'jobs.give', $way->farmer->area) && ! $this->access->sameSide($me, $way->asked_by_id, 'jobs.give', $way->farmer->area)));
    }

    private function tell(PayWay $way): void
    {
        if (! $this->modules->isOn('messages') || $way->from_on === null) {
            return;
        }
        $messages = app(Messages\Messages::class);
        try {
            $messages->write(null, $way->farmer->area, ['topic' => 'other', 'farms' => [], 'texts' => ['en' => str_replace('[day]', $way->from_on->isoFormat('D MMMM'), $messages->words('sms.pay-way'))], 'urgent' => false, 'at' => null], "payway:{$way->id}");
        } catch (Messages\Wrong $wrong) {
            Log::info('No message about a new way to pay', ['way' => $way->id, 'why' => $wrong->getMessage()]);
        }
    }

    /** What the double has belongs to the same person, and a person looks again where the money goes. */
    public function merge(Farmer $from, Farmer $to): void
    {
        PayWay::query()->where('farmer_id', $from->id)->update(['farmer_id' => $to->id, 'area_id' => $to->area_id, 'area_path' => $to->area_path, 'state' => 'old']);
        DB::table('pay_backs')->where('farmer_id', $from->id)->update(['farmer_id' => $to->id, 'area_path' => $to->area_path]);
        DB::table('payments')->where('farmer_id', $from->id)->update(['farmer_id' => $to->id]);
    }

    private function note(string $action, User $by, Farmer $farmer, PayWay $way, ?string $why = null): void
    {
        $this->history->record($action, 'farmer', $farmer->id, $farmer->number, after: ['way' => $way->kind, 'ends with' => $way->last], reason: $why, actor: $by);
        DB::table('farmers')->where('id', $farmer->id)->update(['updated_at' => now()]);
    }
}
