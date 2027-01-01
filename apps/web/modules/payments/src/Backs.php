<?php

namespace Modules\Payments;

use App\Models\User;
use App\Platform\History\History;
use Illuminate\Support\Facades\DB;
use Modules\Farmers\Farmer;

/** Things that a farmer pays back. Nothing is ever taken off without her own yes. */
class Backs
{
    /** At least the half of each payment stays with the farmer. */
    public const MOST = 50;

    public function __construct(private readonly History $history) {}

    /** @param array{what: string, rand: float|string, part: int|string} $data */
    public function ask(User $by, Farmer $farmer, array $data): PayBack
    {
        return DB::transaction(function () use ($by, $farmer, $data): PayBack {
            $cents = (int) round((float) $data['rand'] * 100);
            // All parts together never take more than the half.
            $taken = (int) PayBack::query()->where('farmer_id', $farmer->id)->whereIn('state', ['asks', 'agreed'])->sum('part');
            if ($taken + (int) $data['part'] > self::MOST) {
                throw new Wrong('At least half of each payment stays with the farmer. Take a smaller part.');
            }
            $back = PayBack::create(['farmer_id' => $farmer->id, 'area_path' => $farmer->area_path, 'what' => trim($data['what']), 'cents' => $cents, 'left' => $cents, 'part' => (int) $data['part'], 'by_name' => $by->name]);
            $this->note('pay-back.asked', $by, $farmer, $back);

            return $back;
        });
    }

    /** The farmer on her own page, or her signature on the phone of the officer. */
    public function say(User $by, PayBack $back, bool $yes, string $proof, ?string $sign = null): void
    {
        DB::transaction(function () use ($by, $back, $yes, $proof, $sign): void {
            $back = PayBack::with('farmer')->whereKey($back->id)->lockForUpdate()->firstOrFail();
            if ($back->state !== 'asks') {
                throw new Wrong('This was answered already.');
            }
            $back->update(['state' => $yes ? 'agreed' : 'refused', 'proof' => $proof, 'sign' => $sign, 'agreed_at' => $yes ? now() : null]);
            $this->note($yes ? 'pay-back.agreed' : 'pay-back.refused', $by, $back->farmer, $back);
        });
    }

    public function stop(User $by, PayBack $back): void
    {
        DB::transaction(function () use ($by, $back): void {
            $back = PayBack::with('farmer')->whereKey($back->id)->lockForUpdate()->firstOrFail();
            if (! in_array($back->state, ['asks', 'agreed'], true)) {
                throw new Wrong('This is finished already.');
            }
            $back->update(['state' => 'stopped']);
            $this->note('pay-back.stopped', $by, $back->farmer, $back);
        });
    }

    private function note(string $action, User $by, Farmer $farmer, PayBack $back): void
    {
        $this->history->record($action, 'farmer', $farmer->id, $farmer->number, after: ['what' => $back->what, 'rand' => round($back->cents / 100, 2), 'part' => $back->part], actor: $by);
        DB::table('farmers')->where('id', $farmer->id)->update(['updated_at' => now()]);
    }
}
