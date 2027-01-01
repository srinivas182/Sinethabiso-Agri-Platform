<?php

namespace Modules\Payments;

use App\Models\User;
use App\Platform\People\Access;
use Illuminate\Support\Str;
use Modules\Farmers\Farmer;

/** What the field app sends: where the money goes, a yes with a signature, and a question. */
class PhoneMoney
{
    public function __construct(private readonly Ways $ways, private readonly Backs $backs, private readonly Runs $runs, private readonly Access $access) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function do(string $about, User $me, array $data): array
    {
        [$clean, $wrong] = Answers::check($about, $data);
        if ($clean === null) {
            return $this->refused((string) $wrong);
        }
        $id = fn (string $key): ?string => Str::isUuid($data[$key] ?? null) ? $data[$key] : null;
        $farmer = Farmer::with('area')->find($id('farmer'));
        if ($farmer?->merged_into !== null) {
            $farmer = Farmer::with('area')->find($farmer->merged_into);
        }
        if ($farmer === null || ! $this->access->may($me, 'farmers.write', $farmer->area)) {
            return $this->refused('This farmer is not in your ward any more.');
        }
        try {
            if ($about === 'way') {
                if (PayWay::whereKey($id('id'))->exists()) {
                    return $this->refused('This was sent before.');
                }
                $this->ways->ask($me, $farmer, ['kind' => $clean['kind'], 'bank' => $clean['bank'] ?? null, 'number' => $clean['number'], 'holder' => $clean['holder'] ?? null, 'id' => $id('id')]);
            } elseif ($about === 'say') {
                $back = PayBack::where('farmer_id', $farmer->id)->find($id('back'));
                if ($back === null) {
                    return $this->refused('This is not there any more.');
                }
                if ($clean['yes'] && ($clean['sign'] ?? '') === '') {
                    return $this->refused('The farmer signs for a yes.');
                }
                $this->backs->say($me, $back, (bool) $clean['yes'], 'sign', $clean['sign'] ?? null);
            } else {
                $payment = Payment::numbered((string) ($data['payment'] ?? ''));
                if ($payment === null || $payment->farmer_id !== $farmer->id) {
                    return $this->refused('This payment is not there any more.');
                }
                $this->runs->question($me, $payment, $clean['words'] ?? 'The farmer says that this is not right');
            }
        } catch (Wrong $wrong) {
            return $this->refused($wrong->getMessage());
        }

        return ['status' => 'done'];
    }

    /** @return array{status: string, message: string} */
    private function refused(string $message): array
    {
        return ['status' => 'refused', 'message' => $message];
    }
}
