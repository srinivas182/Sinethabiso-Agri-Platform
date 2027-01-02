<?php

namespace Modules\Privacy;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\Privacy\PersonData;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Farmers\Farmer;
use Throwable;

/** What a person may ask about the own data, and how we answer. A lawyer must check the days and the words before the start. */
class Rights
{
    /** The regulations of April 2025 give 30 days for correcting and erasing, and PAIA gives 30 days for seeing. */
    public const DAYS = 30;

    /** So long a farmer can still say: no, stay. */
    public const WAIT = 7;

    public function __construct(private readonly PersonData $data, private readonly History $history) {}

    public function ask(User $by, Farmer $farmer, string $kind, ?string $words, string $channel, ?string $id = null): Ask
    {
        if (! in_array($kind, Ask::KINDS, true)) {
            throw new Wrong('Choose what you want.');
        }
        if (in_array($kind, ['correct', 'stop'], true) && trim((string) $words) === '') {
            throw new Wrong($kind === 'correct' ? 'Write what is wrong.' : 'Write what we must stop.');
        }
        $known = $id === null ? null : Ask::find($id);
        if ($known !== null) {
            return $known;
        }
        try {
            return DB::transaction(function () use ($by, $farmer, $kind, $words, $channel, $id): Ask {
                $ask = new Ask(['number' => self::number('P'), 'farmer_id' => $farmer->id, 'card' => $farmer->number, 'area_id' => $farmer->area_id, 'area_path' => $farmer->area_path, 'kind' => $kind, 'words' => $words === null ? null : mb_substr(trim($words), 0, 500), 'channel' => $channel,
                    'asked_by_id' => $by->id, 'asked_by' => $by->id === $farmer->user_id ? 'The farmer' : $by->name, 'due_on' => today()->addDays(self::DAYS)]);
                if ($id !== null) {
                    $ask->id = $id;
                }
                $ask->save();
                $this->history->record('privacy.asked', 'privacy', $ask->id, $ask->number, after: ['what' => $kind], actor: $by);

                return $ask;
            });
        } catch (UniqueConstraintViolationException) {
            return Ask::where('farmer_id', $farmer->id)->where('kind', $kind)->whereIn('state', ['open', 'agreed'])->firstOrFail();
        }
    }

    public function done(User $by, Ask $ask, string $answer): void
    {
        $this->close($by, $ask, 'done', $answer);
    }

    /** A "no" needs a reason that the farmer can read, and the address of the regulator stands below it. */
    public function refuse(User $by, Ask $ask, string $why): void
    {
        $this->close($by, $ask, 'refused', $why);
    }

    /** The farmer wants to stay. Only the farmer, or the office when the farmer says so. */
    public function takeBack(User $by, Ask $ask): void
    {
        $this->close($by, $ask, 'taken', null);
    }

    /** Agreed today, erased a week later. Until then nothing is gone. */
    public function agreeToErase(User $by, Ask $ask): void
    {
        $farmer = Farmer::query()->findOrFail($ask->farmer_id);
        $wait = $this->data->reasonsToWait($farmer->id);
        if ($wait !== []) {
            throw new Wrong($wait[0]);
        }
        if ($by->id === $ask->asked_by_id && $by->id !== $farmer->user_id) {
            throw new Wrong('You wrote this request. Somebody else must agree.');
        }
        DB::transaction(function () use ($by, $ask): void {
            $fresh = Ask::whereKey($ask->id)->lockForUpdate()->firstOrFail();
            if ($fresh->state !== 'open' || $fresh->kind !== 'erase') {
                throw new Wrong('Somebody answered this already.');
            }
            $ask->update(['state' => 'agreed', 'erase_on' => today()->addDays(self::WAIT), 'done_by' => $by->name]);
            $this->history->record('privacy.agreed', 'privacy', $ask->id, $ask->number, after: ['erased on' => $ask->erase_on?->toDateString()], actor: $by);
        });
    }

    /** Every night. One farmer after the other, so that a problem with one stops nobody else. */
    public function eraseWhoWaited(): int
    {
        $n = 0;
        foreach (Ask::query()->where('state', 'agreed')->where('erase_on', '<=', today())->orderBy('erase_on')->limit(1000)->pluck('id') as $id) {
            try {
                $n += (int) $this->erase($id);
            } catch (Throwable $problem) {
                Log::error('A farmer could not be erased', ['request' => $id, 'why' => $problem->getMessage()]);
            }
        }

        return $n;
    }

    private function erase(string $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $ask = Ask::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($ask->state !== 'agreed') {
                return false;
            }
            $wait = $this->data->reasonsToWait($ask->farmer_id);
            if ($wait !== []) {
                // Something new came in the week, like a slip that is not paid. A person looks again.
                $ask->update(['state' => 'open', 'erase_on' => null, 'answer' => $wait[0], 'done_by' => null]);

                return false;
            }
            // Doubles of the same farmer go with it.
            foreach ([$ask->farmer_id, ...Farmer::query()->where('merged_into', $ask->farmer_id)->pluck('id')->all()] as $farmer) {
                $this->data->erase($farmer);
            }
            Ask::where('farmer_id', $ask->farmer_id)->update(['words' => null]);
            Ask::where('farmer_id', $ask->farmer_id)->whereKeyNot($ask->id)->whereIn('state', ['open', 'agreed'])->update(['state' => 'taken', 'done_at' => now()]);
            $ask->update(['state' => 'done', 'done_at' => now(), 'answer' => null]);
            $this->history->record('privacy.erased', 'privacy', $ask->id, $ask->number);

            return true;
        });
    }

    private function close(User $by, Ask $ask, string $state, ?string $answer): void
    {
        DB::transaction(function () use ($by, $ask, $state, $answer): void {
            $fresh = Ask::whereKey($ask->id)->lockForUpdate()->firstOrFail();
            if (! $fresh->isOpen() || ($state === 'done' && $fresh->kind === 'erase')) {
                throw new Wrong('Somebody answered this already.');
            }
            $ask->update(['state' => $state, 'answer' => $answer, 'erase_on' => null, 'done_by' => $by->id === $ask->asked_by_id && $ask->asked_by === 'The farmer' ? 'The farmer' : $by->name, 'done_at' => now()]);
            $this->history->record("privacy.{$state}", 'privacy', $ask->id, $ask->number, actor: $by);
        });
    }

    /** Short enough to read on the phone. */
    public static function number(string $letter): string
    {
        $letters = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

        return $letter.'-'.implode('', array_map(fn (): string => $letters[random_int(0, strlen($letters) - 1)], range(1, 7)));
    }
}
