<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use App\Platform\People\People;
use Illuminate\Support\Facades\DB;

/** Buyers who come by themselves, and the people and doors of a buyer. */
class Joining
{
    /** What we ask for a new buyer. A second person agrees to it. */
    public const START = 200_000;

    /** Nobody answered, or the answer was no: after so many days everything about them goes. */
    private const DAYS = 90;

    public function __construct(private readonly History $history, private readonly People $people, private readonly Buyers $buyers, private readonly Access $access) {}

    /** @param array{name: string, kind: string, person: string, phone: string, address: string, area: string, charity?: string|null} $data The phone was checked */
    public function join(array $data): User
    {
        $area = Area::query()->whereNull('closed_at')->findOrFail($data['area']);

        return DB::transaction(function () use ($data, $area): User {
            // Two touches on the button must not make two shops.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["join:{$data['phone']}"]);
            $known = User::query()->where('phone', $data['phone'])->whereIn('id', DB::table('buyer_people')->select('user_id'))->first();
            if ($known !== null) {
                return $known;
            }
            $person = $this->person($data['person'], $data['phone'], null);
            $buyer = Buyer::create(['name' => trim($data['name']), 'kind' => $data['kind'], 'phone' => $data['phone'], 'address' => trim($data['address']), 'area_id' => $area->id, 'area_path' => $area->path, 'state' => 'asks', 'joined' => true, 'charity' => $data['charity'] ?? null, 'by_name' => $person->name]);
            $buyer->people()->attach($person->id, ['boss' => true]);
            $this->history->record('buyer.joined', 'buyer', $buyer->id, $buyer->name, after: ['kind' => $data['kind'], 'area' => $area->name], actor: $person);

            return $person;
        });
    }

    public function decide(User $by, Buyer $buyer, bool $yes, ?string $why): void
    {
        DB::transaction(function () use ($by, $buyer, $yes, $why): void {
            $one = Buyer::whereKey($buyer->id)->lockForUpdate()->firstOrFail();
            if ($one->state !== 'asks') {
                throw new Wrong('Somebody decided already.');
            }
            $one->update(['state' => $yes ? 'open' : 'refused']);
            $this->history->record($yes ? 'buyer.welcomed' : 'buyer.refused', 'buyer', $one->id, $one->name, reason: $why, actor: $by);
            if ($yes) {
                $this->buyers->askLimit($by, $one, self::START);
            }
        });
    }

    /** Somebody else who orders for the same shop. */
    public function addPerson(User $by, Buyer $buyer, string $name, string $phone): string
    {
        return DB::transaction(function () use ($by, $buyer, $name, $phone): string {
            Buyer::whereKey($buyer->id)->lockForUpdate()->firstOrFail();
            if ($buyer->people()->count() >= 20) {
                throw new Wrong('These are 20 people already.');
            }
            if ($buyer->people()->where('phone', $phone)->exists()) {
                throw new Wrong('This phone is on the list already.');
            }
            $person = $this->person($name, $phone, $by);
            $buyer->people()->attach($person->id, ['boss' => false]);
            $this->history->record('buyer.person', 'buyer', $buyer->id, $buyer->name, after: ['person' => $person->name], actor: $by);

            return $this->people->invite($person);
        });
    }

    public function dropPerson(User $by, Buyer $buyer, User $person): void
    {
        DB::transaction(function () use ($by, $buyer, $person): void {
            $one = $buyer->people()->whereKey($person->id)->first() ?? throw new Wrong('This person is not on the list any more.');
            if ($one->is($by)) {
                throw new Wrong('Somebody else must take you off the list.');
            }
            $buyer->people()->detach($person->id);
            Assignment::query()->where('user_id', $person->id)->where('role', 'buyer')->delete();
            $person->forceFill(['invite_hash' => null])->save();
            $this->access->forget($person);
            $this->history->record('buyer.person-gone', 'buyer', $buyer->id, $buyer->name, before: ['person' => $person->name], actor: $by);
        });
    }

    /** @param array{name: string, address: string, area: string} $data */
    public function addPlace(User $by, Buyer $buyer, array $data): Place
    {
        $area = Area::query()->whereNull('closed_at')->findOrFail($data['area']);

        return DB::transaction(function () use ($by, $buyer, $data, $area): Place {
            if ($buyer->places()->count() >= 200) {
                throw new Wrong('These are 200 places already.');
            }
            $place = Place::create(['buyer_id' => $buyer->id, 'name' => trim($data['name']), 'address' => trim($data['address']), 'area_id' => $area->id, 'area_path' => $area->path]);
            $this->history->record('buyer.place', 'buyer', $buyer->id, $buyer->name, after: ['place' => $place->name, 'area' => $area->name], actor: $by);

            return $place;
        });
    }

    public function closePlace(User $by, Place $place): void
    {
        DB::transaction(function () use ($by, $place): void {
            $place->update(['closed_at' => now()]);
            Contract::query()->where('place_id', $place->id)->whereIn('state', ['wanted', 'asks', 'offered', 'agreed'])->exists() && throw new Wrong('A contract still goes to this place.');
            $this->history->record('buyer.place-gone', 'buyer', $place->buyer_id, $place->name, actor: $by);
        });
    }

    /** Who never became a buyer does not stay in our list. */
    public function eraseOld(): int
    {
        $n = 0;
        foreach (Buyer::query()->whereIn('state', ['asks', 'refused'])->where('joined', true)->where('created_at', '<', now()->subDays(self::DAYS))->with('people')->lazyById(100) as $buyer) {
            DB::transaction(function () use ($buyer, &$n): void {
                $people = $buyer->people;
                $buyer->delete();
                foreach ($people as $person) {
                    Assignment::query()->where('user_id', $person->id)->where('role', 'buyer')->delete();
                    // The same phone can belong to a farmer or a clerk too. Only who was nothing else goes.
                    if (! Assignment::query()->where('user_id', $person->id)->exists()) {
                        $person->delete();
                    }
                }
                $n++;
            });
        }

        return $n;
    }

    private function person(string $name, string $phone, ?User $by): User
    {
        $person = User::create(['name' => trim($name), 'phone' => $phone]);
        Assignment::create(['user_id' => $person->id, 'role' => 'buyer', 'area_id' => Area::nation()->id, 'made_by' => $by?->id]);

        return $person;
    }
}
