<?php

namespace App\Http\Controllers;

use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Assignment;
use App\Platform\People\Role;
use App\Platform\People\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RolesController
{
    public function __construct(private readonly Roles $roles, private readonly Access $access, private readonly History $history) {}

    public function index(): Response
    {
        $people = Assignment::query()->now()->groupBy('role')->selectRaw('role, count(distinct user_id) as n')->pluck('n', 'role');

        return Inertia::render('hq/Roles', [
            'roles' => array_values(array_map(fn (Role $role) => [...$role->toPage(), 'people' => (int) ($people[$role->key] ?? 0)], $this->roles->all())),
            'abilities' => Roles::ABILITIES,
            'locked' => Roles::LOCKED,
        ]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        $role = $this->roles->find($key) ?? abort(404);
        $me = $request->user();
        if ($this->access->of($me)->contains('role', $key)) {
            throw ValidationException::withMessages(['abilities' => 'You have this role yourself. Ask another person to change it.']);
        }
        $data = $request->validate(['standard' => 'boolean', 'abilities' => 'array', 'abilities.*' => ['string', Rule::in(array_keys(Roles::ABILITIES))]]);
        $wanted = ($data['standard'] ?? false) ? $role->standard : array_values(array_intersect(array_keys(Roles::ABILITIES), $data['abilities'] ?? []));
        $moved = [...array_diff($wanted, $role->abilities), ...array_diff($role->abilities, $wanted)];
        if (! ($data['standard'] ?? false) && array_intersect($moved, Roles::LOCKED) !== []) {
            throw ValidationException::withMessages(['abilities' => 'This one is fixed.']);
        }
        if ($wanted === []) {
            throw ValidationException::withMessages(['abilities' => 'A role must be able to do something.']);
        }
        $clash = Roles::clash($wanted) ?? $this->clashOfPeople($key, $wanted);
        if ($clash !== null) {
            throw ValidationException::withMessages(['abilities' => $clash]);
        }
        $words = fn (array $keys) => array_values(array_map(fn (string $one) => Roles::ABILITIES[$one][1], $keys));
        DB::transaction(function () use ($key, $role, $wanted, $words): void {
            $this->roles->change($key, array_diff($wanted, $role->standard) === [] && array_diff($role->standard, $wanted) === [] ? null : $wanted);
            $this->history->record('role.changed', 'role', $key, $role->name, ['may' => $words($role->abilities)], ['may' => $words($wanted)]);
        });

        return back()->with('notice', "{$role->name} is changed");
    }

    /**
     * People who hold this role and another one must not get a forbidden pair through the back door.
     *
     * @param  list<string>  $wanted
     */
    private function clashOfPeople(string $key, array $wanted): ?string
    {
        $others = Assignment::query()->now()->where('role', '!=', $key)
            ->whereIn('user_id', Assignment::query()->now()->where('role', $key)->select('user_id'))->distinct()->pluck('role');
        foreach ($others as $other) {
            $role = $this->roles->find($other);
            $clash = $role === null ? null : Roles::clash([...$wanted, ...$role->abilities]);
            if ($clash !== null) {
                return "{$clash} Somebody is {$role->name} too.";
            }
        }

        return null;
    }
}
