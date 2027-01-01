<?php

namespace Modules\Farmers;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Everything that changes a farmer. The change history gets the number of the farmer and never the name,
 * because the history stays for ever and a farmer may ask to be forgotten.
 */
class Farmers
{
    public function __construct(
        private readonly History $history,
        private readonly Languages $languages,
        private readonly Access $access,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, bool>  $answers
     */
    public function add(User $by, Area $ward, array $data, array $answers = []): Farmer
    {
        return DB::transaction(function () use ($by, $ward, $data, $answers): Farmer {
            $farmer = new Farmer([...$this->withHash(array_diff_key($data, ['id' => 1])), 'number' => $this->newNumber(), 'area_id' => $ward->id, 'area_path' => $ward->path, 'added_by' => $by->id]);
            // A phone without network made the id itself.
            $farmer->id = $data['id'] ?? $farmer->newUniqueId();
            $farmer->save();
            $this->history->record('farmer.added', 'farmer', $farmer->id, $farmer->number, after: ['ward' => $ward->name], actor: $by);
            foreach ($answers as $purpose => $answer) {
                $this->answer($by, $farmer, Purpose::from($purpose), $answer);
            }
            $this->letSignIn($farmer);

            return $farmer;
        });
    }

    /** @param array<string, mixed> $data */
    public function change(Farmer $farmer, array $data): void
    {
        $farmer->fill($this->withHash($data));
        $changed = array_values(array_diff(array_keys($farmer->getDirty()), ['id_hash', 'updated_at']));
        if ($changed === []) {
            return;
        }
        DB::transaction(function () use ($farmer, $changed): void {
            $farmer->save();
            $this->letSignIn($farmer);
            // Only which answers changed, not what they were.
            $this->history->record('farmer.changed', 'farmer', $farmer->id, $farmer->number, after: ['changed' => $changed]);
        });
    }

    /** Without a person the farmer answered alone, by SMS. Every answer is a new line with the exact words that were asked. A "no" erases what it is about, at once. */
    public function answer(?User $by, Farmer $farmer, Purpose $purpose, bool $answer, ?string $words = null, ?Carbon $at = null): void
    {
        $pack = $this->languages->pack($farmer->language, 'farmer');
        $photo = null;
        DB::transaction(function () use ($by, $farmer, $purpose, $answer, $words, $at, $pack, &$photo): void {
            Consent::create([
                'farmer_id' => $farmer->id, 'purpose' => $purpose, 'answer' => $answer,
                'words' => $words ?? $pack['texts'][$purpose->text()], 'language' => $farmer->language,
                'asked_by' => $by?->id, 'asked_by_name' => $by->name ?? 'The farmer, by SMS', 'answered_at' => $at ?? now(),
            ]);
            $farmer->answers = [...$farmer->answers, $purpose->value => $answer];
            if (! $answer && $purpose === Purpose::Photo) {
                $photo = $farmer->photo_path;
                $farmer->photo_path = null;
            }
            if (! $answer && $purpose === Purpose::Place) {
                $farmer->latitude = $farmer->longitude = null;
            }
            $farmer->save();
            $this->history->record($answer ? 'farmer.said-yes' : 'farmer.said-no', 'farmer', $farmer->id, $farmer->number, after: ['question' => $purpose->value], actor: $by);
        });
        if ($photo !== null) {
            Storage::delete($photo);
        }
    }

    public function keepPhoto(Farmer $farmer, string $path): void
    {
        $old = $farmer->photo_path;
        DB::transaction(function () use ($farmer, $path): void {
            $farmer->update(['photo_path' => $path]);
            $this->history->record('farmer.changed', 'farmer', $farmer->id, $farmer->number, after: ['changed' => ['photo']]);
        });
        if ($old !== null) {
            Storage::delete($old);
        }
    }

    /**
     * People who may be the same person, the most likely first.
     *
     * @return Collection<int, Farmer>
     */
    public function doubles(string $name, ?string $phone, ?string $idHash, Area $ward, ?string $not = null): Collection
    {
        // The same region: a farmer may have been added in the ward next door.
        $near = (string) $ward->parent?->path;

        return Farmer::query()->here()->when($not !== null, fn ($query) => $query->whereKeyNot($not))
            ->where(fn ($query) => $query
                ->when($idHash !== null, fn ($q) => $q->orWhere('id_hash', $idHash))
                ->when($phone !== null, fn ($q) => $q->orWhere(fn ($same) => $same->where('phone', $phone)->whereRaw('similarity(name, ?) > 0.3', [$name])))
                ->orWhere(fn ($alike) => $alike->whereRaw('name % ?', [$name])->whereRaw('similarity(name, ?) > 0.55', [$name])->where('area_path', 'like', $near.'%')))
            ->with('area')
            ->orderByRaw('(id_hash IS NOT DISTINCT FROM ? AND id_hash IS NOT NULL) DESC, similarity(name, ?) DESC', [$idHash, $name])
            ->limit(5)->get();
    }

    /** Two records of one person become one. What the kept one does not have yet comes from the other. */
    public function merge(Farmer $keep, Farmer $double): void
    {
        DB::transaction(function () use ($keep, $double): void {
            [$keep, $double] = [Farmer::whereKey($keep->id)->lockForUpdate()->firstOrFail(), Farmer::whereKey($double->id)->lockForUpdate()->firstOrFail()];
            $fill = [];
            foreach (['phone', 'id_number', 'id_hash', 'born', 'sex', 'adults', 'children'] as $field) {
                if ($keep->{$field} === null && $double->{$field} !== null) {
                    $fill[$field] = $double->{$field};
                }
            }
            $account = $double->user_id;
            $double->update(['merged_into' => $keep->id, 'user_id' => null]);
            if ($keep->user_id === null) {
                $fill['user_id'] = $account;
            } elseif ($account !== null) {
                // One person needs one account. The account of somebody who works here stays.
                User::whereKey($account)->where('is_staff', false)->where('is_owner', false)->delete();
            }
            $keep->update([...$fill, 'farms' => array_values(array_unique([...$keep->farms, ...$double->farms]))]);
            // Photo, place and answers never move: the farmer gave them for that record.
            Document::where('farmer_id', $double->id)->update(['farmer_id' => $keep->id]);
            event(new FarmerMerged($keep, $double));
            $this->history->record('farmer.merged', 'farmer', $keep->id, $keep->number, after: ['double' => $double->number]);
        });
    }

    public function leave(Farmer $farmer, bool $left, ?string $reason): void
    {
        DB::transaction(function () use ($farmer, $left, $reason): void {
            $farmer->update(['left_at' => $left ? now() : null]);
            $this->history->record($left ? 'farmer.left' : 'farmer.returned', 'farmer', $farmer->id, $farmer->number, reason: $reason);
        });
    }

    /** A farmer with a phone gets an account, so that she can sign in with the number. */
    private function letSignIn(Farmer $farmer): void
    {
        if ($farmer->phone === null) {
            return;
        }
        $user = $farmer->user_id === null ? null : User::find($farmer->user_id);
        if ($user === null) {
            // Somebody who works here may be a farmer too: same phone, same name.
            $user = User::where('phone', $farmer->phone)->whereRaw('lower(name) = lower(?)', [$farmer->name])->first()
                ?? User::create(['name' => $farmer->name, 'phone' => $farmer->phone, 'language' => $farmer->language]);
            if (Farmer::where('user_id', $user->id)->whereKeyNot($farmer->id)->exists()) {
                return;
            }
            Assignment::firstOrCreate(['user_id' => $user->id, 'role' => 'farmer', 'area_id' => $farmer->area_id]);
            $this->access->forget($user);
            $farmer->update(['user_id' => $user->id]);
        } elseif (! $user->is_staff) {
            // The account of a person who works here is changed on the People page, not here.
            $user->update(['name' => $farmer->name, 'phone' => $farmer->phone, 'language' => $farmer->language]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withHash(array $data): array
    {
        return array_key_exists('id_number', $data)
            ? [...$data, 'id_hash' => $data['id_number'] === null ? null : IdNumber::hash($data['id_number'])] : $data;
    }

    /** Without 0, O, 1, I, L: they are mixed up when somebody reads them on the phone. */
    private function newNumber(): string
    {
        $letters = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        do {
            $number = 'T';
            foreach (range(1, 8) as $place) {
                $number .= ($place % 4 === 1 ? '-' : '').$letters[random_int(0, strlen($letters) - 1)];
            }
        } while (Farmer::where('number', $number)->exists());

        return $number;
    }
}
