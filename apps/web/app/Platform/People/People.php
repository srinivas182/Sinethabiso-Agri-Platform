<?php

namespace App\Platform\People;

use App\Models\User;
use App\Platform\History\History;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Adds people, gives and takes roles, blocks. Every rule about who may give what is here. */
class People
{
    public function __construct(
        private readonly Access $access,
        private readonly Roles $roles,
        private readonly History $history,
    ) {}

    /** @param array{name: string, phone: string|null, email: string|null} $data */
    public function add(User $by, array $data, Role $role, Area $area, ?Carbon $endsOn = null): User
    {
        return DB::transaction(function () use ($by, $data, $role, $area, $endsOn): User {
            $person = User::create($data);
            $this->history->record('person.added', 'person', $person->id, $person->name);
            $this->give($by, $person, $role, $area, $endsOn);

            return $person;
        });
    }

    public function give(User $by, User $person, Role $role, Area $area, ?Carbon $endsOn = null): Assignment
    {
        if ($by->is($person)) {
            throw new PeopleException('Nobody can change their own roles. Ask another person.');
        }
        if (! $this->canGive($by, $role, $area)) {
            throw new PeopleException("You cannot give the role {$role->name} in {$area->name}.");
        }
        if ($area->closed_at !== null) {
            throw new PeopleException("{$area->name} is closed.");
        }
        if (! $role->fits($area)) {
            throw new PeopleException("{$role->name} is a role for a whole {$role->level}.");
        }

        return DB::transaction(function () use ($by, $person, $role, $area, $endsOn): Assignment {
            // Two managers at the same moment must not build a forbidden pair together.
            User::whereKey($person->id)->lockForUpdate()->first();
            $this->access->forget($person);
            $this->mustFitTogether($person, $role);

            $assignment = Assignment::updateOrCreate(
                ['user_id' => $person->id, 'role' => $role->key, 'area_id' => $area->id],
                ['ends_on' => $endsOn, 'made_by' => $by->id],
            );
            $this->history->record('role.given', 'person', $person->id, $person->name,
                after: ['role' => $role->name, 'area' => $area->name, 'until' => $endsOn?->toDateString()]);
            $this->access->forget($person);

            return $assignment;
        });
    }

    public function take(User $by, Assignment $assignment): void
    {
        $person = $assignment->user;
        $role = $this->roles->find($assignment->role);
        if ($by->is($person)) {
            throw new PeopleException('Nobody can change their own roles. Ask another person.');
        }
        if ($role === null || ! $this->canGive($by, $role, $assignment->area)) {
            throw new PeopleException('You cannot take this role away.');
        }
        DB::transaction(function () use ($assignment, $person, $role): void {
            $assignment->delete();
            $this->history->record('role.taken', 'person', $person->id, $person->name, before: ['role' => $role->name, 'area' => $assignment->area->name]);
        });
        $this->access->forget($person);
    }

    /** Roles with money, rules or control are given by a person who may manage people in the whole nation. Platform HQ only by an owner. */
    public function canGive(User $by, Role $role, Area $area): bool
    {
        if ($role->key === 'platform-hq') {
            return $by->is_owner;
        }
        if ($role->isNational()) {
            return $this->access->may($by, 'people.manage', Area::nation());
        }
        if (! $this->access->may($by, 'people.manage', $area)) {
            return false;
        }

        // A manager adds people who work below, never a second manager of the own area.
        return ! in_array('people.manage', $role->abilities, true) || $this->managesAbove($by, $area);
    }

    /** May this person change the other one: every role of the other lies in the own area. */
    public function canManage(User $by, User $person): bool
    {
        if ($by->is($person) || ($person->is_owner && ! $by->is_owner)) {
            return false;
        }
        $roles = $this->access->of($person);
        if ($roles->isEmpty()) {
            return $this->access->may($by, 'people.manage', Area::nation());
        }

        return $roles->every(fn (Assignment $one) => ($role = $this->roles->find($one->role)) !== null && $this->canGive($by, $role, $one->area));
    }

    public function canSee(User $by, User $person): bool
    {
        if ($by->is($person) || $this->access->may($by, 'people.see', Area::nation())) {
            return true;
        }

        return ! $person->is_owner
            && $this->access->of($person)->contains(fn (Assignment $one) => $this->access->may($by, 'people.see', $one->area));
    }

    public function block(User $person, string $reason): void
    {
        DB::transaction(function () use ($person, $reason): void {
            $person->forceFill(['blocked_at' => now(), 'blocked_reason' => $reason, 'signed_out_at' => now(), 'invite_hash' => null])->save();
            $this->history->record('person.blocked', 'person', $person->id, $person->name, reason: $reason);
        });
    }

    public function unblock(User $person): void
    {
        DB::transaction(function () use ($person): void {
            $person->forceFill(['blocked_at' => null, 'blocked_reason' => null])->save();
            $this->history->record('person.unblocked', 'person', $person->id, $person->name);
        });
    }

    /** A link that works once, for seven days. Only its hash is kept. */
    public function invite(User $person): string
    {
        $token = Str::random(48);
        DB::transaction(function () use ($person, $token): void {
            $person->forceFill(['invite_hash' => hash('sha256', $token), 'invite_until' => now()->addDays(7)])->save();
            $this->history->record('person.invited', 'person', $person->id, $person->name);
        });

        return url("/welcome/{$token}");
    }

    private function managesAbove(User $by, Area $area): bool
    {
        foreach ($this->access->where($by, 'people.manage') as $path) {
            if ($area->path !== $path && $area->isIn($path) || $path === Area::nation()->path) {
                return true;
            }
        }

        return false;
    }

    private function mustFitTogether(User $person, Role $role): void
    {
        $others = $this->access->of($person)->pluck('role')->reject(fn (string $key) => $key === $role->key)->unique();
        foreach (Roles::ALONE as $alone) {
            if ($others->isNotEmpty() && ($role->key === $alone || $others->contains($alone))) {
                throw new PeopleException("{$this->roles->find($alone)?->name} looks at the work of others, so this person can have no other role.");
            }
        }
        $clash = Roles::clash([...$this->access->abilities($person), ...$role->abilities]);
        if ($clash !== null) {
            throw new PeopleException($clash);
        }
    }
}
