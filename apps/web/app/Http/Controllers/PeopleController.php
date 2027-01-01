<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Platform\History\HistoryEntry;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use App\Platform\People\People;
use App\Platform\People\PeopleException;
use App\Platform\People\PersonPhones;
use App\Platform\People\Phone;
use App\Platform\People\Role;
use App\Platform\People\Roles;
use App\Platform\SignIn\SecondStep;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PeopleController
{
    public function __construct(private readonly People $people, private readonly Access $access, private readonly Roles $roles) {}

    public function index(Request $request): Response
    {
        $me = $request->user();
        $search = trim((string) $request->query('search'));
        $role = $this->roles->find((string) $request->query('role'));
        $area = $request->query('area') === null ? null : Area::find((string) $request->query('area'));
        $paths = $this->access->where($me, 'people.see');
        $nation = in_array(Area::nation()->path, $paths, true);

        $page = User::query()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $phone = Phone::clean($search);
                $query->where(fn (Builder $q) => $phone === null
                    ? $q->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%')->orWhere('email', mb_strtolower($search))
                    : $q->where('phone', $phone));
            })
            // The whole nation also sees people without a role. Others see only people with work in their own area.
            ->when(! $nation || $role !== null || $area !== null, fn (Builder $query) => $query->whereHas('assignments', function ($query) use ($paths, $role, $area): void {
                $query->now()->when($role !== null, fn ($q) => $q->where('role', $role->key))
                    ->whereHas('area', function ($query) use ($paths, $area): void {
                        Area::below($query, $paths);
                        $query->when($area !== null, fn ($q) => $q->where('areas.path', 'like', $area->path.'%'));
                    });
            }))
            // Farmers have their own list from sprint 4, made for millions.
            ->when($role?->key !== 'farmer', fn (Builder $query) => $query->where('is_staff', true))
            ->with(['assignments' => fn ($query) => $query->now()->with('area')])
            ->orderBy('name')->orderBy('id')->cursorPaginate(25)->withQueryString();

        return Inertia::render('hq/People', [
            'people' => array_map(fn (User $one) => [
                'id' => $one->id, 'name' => $one->name, 'blocked' => $one->blocked_at !== null, 'owner' => $one->is_owner,
                'roles' => $one->assignments->map(fn (Assignment $a) => ['name' => $this->roles->find($a->role)?->name, 'product' => $this->roles->find($a->role)?->product, 'area' => $a->area->name])->values(),
            ], $page->items()),
            'next' => $page->nextPageUrl(),
            'previous' => $page->previousPageUrl(),
            'search' => $search,
            'role' => $role?->key,
            'area' => $area === null ? null : ['id' => $area->id, 'name' => $area->name],
            'roles' => array_values(array_map(fn (Role $one) => ['key' => $one->key, 'name' => $one->name], $this->roles->all())),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('hq/PersonNew', $this->choices($request->user()));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'phone' => 'nullable|string|max:30', 'email' => 'nullable|email|max:255|required_without:phone',
            'role' => 'required|string', 'area' => 'required|uuid', 'until' => 'nullable|date|after_or_equal:today',
        ], [
            'name.*' => 'Write the name.', 'email.required_without' => 'Write a phone number or an email.', 'email.*' => 'This is not an email.',
            'role.*' => 'Choose a role.', 'area.*' => 'Choose an area.', 'until.*' => 'Choose a day that is still to come.',
        ]);
        $phone = filled($data['phone'] ?? null) ? Phone::clean($data['phone']) : null;
        if (filled($data['phone'] ?? null) && $phone === null) {
            throw ValidationException::withMessages(['phone' => 'This is not a phone number. Write it like 082 123 4567.']);
        }
        $email = filled($data['email'] ?? null) ? mb_strtolower($data['email']) : null;
        if ($email !== null && User::where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Somebody with this email is here already. Search for them in the list.']);
        }
        [$role, $area] = $this->roleAndArea($data);
        $person = $this->rule('role', fn () => $this->people->add(
            $request->user(), ['name' => trim($data['name']), 'phone' => $phone, 'email' => $email],
            $role, $area, isset($data['until']) ? Carbon::parse($data['until']) : null,
        ));

        return redirect("/hq/people/{$person->id}")->with('notice', "{$person->name} is added")
            ->with('invite', $email === null ? null : $this->people->invite($person));
    }

    public function show(Request $request, User $person): Response
    {
        $me = $request->user();
        abort_unless($this->people->canSee($me, $person), 404);
        $manage = $this->people->canManage($me, $person);

        return Inertia::render('hq/Person', [
            ...$this->choices($me),
            'person' => [
                'id' => $person->id, 'name' => $person->name, 'phone' => $person->phone, 'email' => $person->email,
                'owner' => $person->is_owner, 'blocked' => $person->blocked_reason, 'isBlocked' => $person->blocked_at !== null,
                'secondStep' => $person->second_step_at !== null, 'needsSecondStep' => $this->access->needsSecondStep($person),
                'lastSignIn' => $person->last_sign_in_at?->toIso8601String(), 'me' => $me->is($person),
                'sharesPhone' => $person->phone !== null && User::where('phone', $person->phone)->whereKeyNot($person->id)->exists(),
            ],
            'assignments' => $this->access->of($person)->map(fn (Assignment $one) => [
                'id' => $one->id, 'role' => $this->roles->find($one->role)?->toPage(), 'until' => $one->ends_on?->toDateString(),
                'line' => $one->area->line()->pluck('name')->slice(1)->values()->whenEmpty(fn () => collect([$one->area->name])),
                'canTake' => ! $me->is($person) && ($role = $this->roles->find($one->role)) !== null && $this->people->canGive($me, $role, $one->area),
            ])->values(),
            'phones' => app(PersonPhones::class)->of($person),
            'canManage' => $manage,
            'canGive' => $this->access->may($me, 'people.manage') && ! $me->is($person) && (! $person->is_owner || $me->is_owner),
            'invite' => $request->session()->get('invite'),
            'history' => $this->access->may($me, 'history.see') || $manage
                ? HistoryEntry::query()->where('subject_type', 'person')->where('subject_id', $person->id)->orderByDesc('happened_at')->limit(8)->get()
                    ->map(fn (HistoryEntry $entry) => [
                        'id' => $entry->id, 'at' => $entry->happened_at->toIso8601String(), 'who' => $entry->actor_name, 'action' => $entry->action,
                        'subject' => $entry->subject_name, 'reason' => $entry->reason, 'details' => $entry->after ?? $entry->before,
                    ]) : null,
        ]);
    }

    public function give(Request $request, User $person): RedirectResponse
    {
        abort_unless($this->people->canSee($request->user(), $person), 404);
        $data = $request->validate(['role' => 'required|string', 'area' => 'required|uuid', 'until' => 'nullable|date|after_or_equal:today'],
            ['role.*' => 'Choose a role.', 'area.*' => 'Choose an area.', 'until.*' => 'Choose a day that is still to come.']);
        [$role, $area] = $this->roleAndArea($data);
        $this->rule('role', fn () => $this->people->give($request->user(), $person, $role, $area, isset($data['until']) ? Carbon::parse($data['until']) : null));

        return back()->with('notice', "{$person->name} is {$role->name} in {$area->name}");
    }

    public function take(Request $request, User $person, Assignment $assignment): RedirectResponse
    {
        abort_unless($assignment->user_id === $person->id && $this->people->canSee($request->user(), $person), 404);
        $this->rule('role', fn () => $this->people->take($request->user(), $assignment));

        // Without a role the person may now be outside of the own area.
        return ($this->people->canSee($request->user(), $person) ? back() : redirect('/hq/people'))->with('notice', 'The role is taken away');
    }

    public function update(Request $request, User $person, SecondStep $second): RedirectResponse
    {
        abort_unless($this->people->canManage($request->user(), $person), 403);
        $data = $request->validate([
            'do' => 'required|in:block,unblock,invite,second-step-off',
            'reason' => 'required_if:do,block,second-step-off|nullable|string|max:300',
        ], ['reason.*' => 'Write the reason. It stays in the change history.']);

        if ($data['do'] === 'invite') {
            abort_if($person->email === null, 404);

            return back()->with('invite', $this->people->invite($person));
        }
        match ($data['do']) {
            'block' => $this->people->block($person, $data['reason']),
            'unblock' => $this->people->unblock($person),
            default => $second->turnOff($person, $data['reason']),
        };

        return back()->with('notice', match ($data['do']) {
            'block' => "{$person->name} is blocked and signed out",
            'unblock' => "{$person->name} can sign in again",
            default => "{$person->name} sets up the second step again at the next sign-in",
        });
    }

    /** @return array<string, mixed> The roles this person may give somewhere, and the areas to start from */
    private function choices(User $me): array
    {
        $start = Area::whereIn('path', $this->access->where($me, 'people.manage'))->orderByRaw('length(path)')->get();

        return [
            'roles' => array_values(array_map(fn (Role $role) => $role->toPage(), array_filter($this->roles->all(), function (Role $role) use ($me, $start): bool {
                if ($role->key === 'platform-hq' || $role->isNational()) {
                    return $this->people->canGive($me, $role, Area::nation());
                }

                // A ward manager cannot make another ward manager, and cannot give a role for a whole region.
                return $start->contains(fn (Area $area) => $area->level !== 'ward' || $role->level === 'ward' && ! in_array('people.manage', $role->abilities, true));
            }))),
            'starts' => $start->map(fn (Area $area) => ['id' => $area->id, 'name' => $area->name, 'level' => $area->level]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{Role, Area}
     */
    private function roleAndArea(array $data): array
    {
        $role = $this->roles->find($data['role']) ?? throw ValidationException::withMessages(['role' => 'Choose a role.']);
        $area = Area::find($data['area']) ?? throw ValidationException::withMessages(['area' => 'Choose an area.']);

        return [$role, $area];
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T
     */
    private function rule(string $field, Closure $do): mixed
    {
        try {
            return $do();
        } catch (PeopleException $no) {
            throw ValidationException::withMessages([$field => $no->getMessage()]);
        }
    }
}
