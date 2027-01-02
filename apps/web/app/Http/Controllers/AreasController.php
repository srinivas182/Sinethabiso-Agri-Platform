<?php

namespace App\Http\Controllers;

use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AreasController
{
    private const PROVINCES = ['Eastern Cape', 'Free State', 'Gauteng', 'KwaZulu-Natal', 'Limpopo', 'Mpumalanga', 'North West', 'Northern Cape', 'Western Cape'];

    public function __construct(private readonly History $history, private readonly Access $access) {}

    public function show(?Area $area = null): Response
    {
        $area = $area?->exists ? $area : Area::nation();
        $below = Area::where('parent_id', $area->id)->orderByRaw('closed_at IS NOT NULL')->orderByRaw('length(name), name')->limit(500)->get();
        $counts = Area::whereIn('parent_id', $below->modelKeys())->whereNull('closed_at')->groupBy('parent_id')->selectRaw('parent_id, count(*) as n')->pluck('n', 'parent_id');
        $people = Assignment::query()->now()->whereIn('area_id', $below->modelKeys())->where('role', '!=', 'farmer')->groupBy('area_id')->selectRaw('area_id, count(*) as n')->pluck('n', 'area_id');

        return Inertia::render('hq/Areas', [
            'area' => $this->toPage($area),
            'line' => $area->line()->map(fn (Area $one) => $this->toPage($one)),
            'below' => $below->map(fn (Area $one) => [...$this->toPage($one), 'inside' => (int) ($counts[$one->id] ?? 0), 'people' => (int) ($people[$one->id] ?? 0)]),
            'levelBelow' => $area->levelBelow(),
            'suggestions' => $area->level === 'nation' && $below->isEmpty() && config('tshala.phone_country') === '27' ? self::PROVINCES : [],
        ]);
    }

    /** Many names at once, one on each line. What is there already is skipped. */
    public function store(Request $request, Area $area): RedirectResponse
    {
        abort_if($area->levelBelow() === null || $area->closed_at !== null, 404);
        $text = $request->validate(['names' => 'required|string|max:60000'], ['names.*' => 'Write one name or more.'])['names'];
        $names = collect(preg_split('/\R/u', $text) ?: [])->map(fn (string $name) => trim((string) preg_replace('/\s+/u', ' ', $name)))
            ->filter()->unique(fn (string $name) => mb_strtolower($name))->values();
        if ($names->isEmpty()) {
            throw ValidationException::withMessages(['names' => 'Write one name or more.']);
        }
        if ($names->count() > 500) {
            throw ValidationException::withMessages(['names' => 'Add at most 500 at a time.']);
        }
        $long = $names->first(fn (string $name) => mb_strlen($name) > 120);
        if ($long !== null) {
            throw ValidationException::withMessages(['names' => 'This name is too long: '.mb_substr($long, 0, 40).'…']);
        }

        $added = DB::transaction(function () use ($area, $names): int {
            Area::whereKey($area->id)->lockForUpdate()->first();
            $there = Area::where('parent_id', $area->id)->pluck('name')->map(fn (string $name) => mb_strtolower($name))->flip();
            $new = $names->reject(fn (string $name) => $there->has(mb_strtolower($name)));
            foreach ($new as $name) {
                $area->addBelow($name);
            }
            if ($new->isNotEmpty()) {
                $this->history->record('area.added', 'area', $area->id, $area->name, after: ['added' => $new->values()->all()]);
            }

            return $new->count();
        });
        $skipped = $names->count() - $added;

        return back()->with('notice', ($added === 1 ? '1 area added' : "{$added} areas added").($skipped > 0 ? ('. '.($skipped === 1 ? 'One was' : "{$skipped} were").' there already') : ''));
    }

    public function update(Request $request, Area $area): RedirectResponse
    {
        $data = $request->validate(['name' => 'sometimes|required|string|max:120', 'closed' => 'sometimes|boolean'], ['name.*' => 'Write a name.']);
        if (isset($data['name']) && trim($data['name']) !== $area->name) {
            $name = trim($data['name']);
            if (Area::where('parent_id', $area->parent_id)->whereKeyNot($area->id)->whereRaw('lower(name) = lower(?)', [$name])->exists()) {
                throw ValidationException::withMessages(['name' => "There is already a \"{$name}\" here."]);
            }
            DB::transaction(function () use ($area, $name): void {
                $this->history->record('area.renamed', 'area', $area->id, $name, ['name' => $area->name], ['name' => $name]);
                $area->update(['name' => $name]);
            });
        }
        if (isset($data['closed'])) {
            $this->close($area, (bool) $data['closed']);
        }

        return back()->with('notice', 'Saved');
    }

    /** The small lists of the area chooser, one level at a time. */
    public function choose(Request $request): JsonResponse
    {
        $area = $request->query('in') === null ? Area::nation() : Area::findOrFail((string) $request->query('in'));
        abort_unless($this->access->may($request->user(), 'people.see') || $this->access->may($request->user(), 'farmers.see') || $this->access->may($request->user(), 'market.write'), 403);

        return response()->json([
            'line' => $area->line()->map(fn (Area $one) => $this->toPage($one)),
            'below' => Area::where('parent_id', $area->id)->whereNull('closed_at')->orderByRaw('length(name), name')->limit(500)->get()->map(fn (Area $one) => $this->toPage($one)),
        ]);
    }

    private function close(Area $area, bool $closed): void
    {
        abort_if($area->level === 'nation', 404);
        if ($closed && Area::where('path', 'like', $area->path.'%')->whereKeyNot($area->id)->whereNull('closed_at')->exists()) {
            throw ValidationException::withMessages(['closed' => 'Close the areas inside first.']);
        }
        if ($closed && Assignment::query()->now()->where('area_id', $area->id)->exists()) {
            throw ValidationException::withMessages(['closed' => 'People still work here. Give them another area first.']);
        }
        if (! $closed && $area->parent?->closed_at !== null) {
            throw ValidationException::withMessages(['closed' => "Open {$area->parent->name} first."]);
        }
        DB::transaction(function () use ($area, $closed): void {
            $area->update(['closed_at' => $closed ? now() : null]);
            $this->history->record($closed ? 'area.closed' : 'area.opened', 'area', $area->id, $area->name);
        });
    }

    /** @return array<string, mixed> */
    private function toPage(Area $area): array
    {
        return ['id' => $area->id, 'name' => $area->name, 'level' => $area->level, 'closed' => $area->closed_at !== null];
    }
}
