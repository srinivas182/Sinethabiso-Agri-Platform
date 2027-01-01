<?php

namespace Modules\Dashboards;

use App\Models\User;
use App\Platform\Field\FieldParts;
use App\Platform\Field\Produce;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;

/**
 * From the nation down to one farm, for who leads and does not work with farmers every day.
 * The farm is a number with everything that was written down. The name opens with a reason, and that is written down too.
 */
class FarmsController
{
    /** The name stays open for an hour. */
    private const OPEN = 3600;

    public function __construct(private readonly Access $access, private readonly FieldParts $parts, private readonly History $history) {}

    public function index(Request $request, Area $area): Response
    {
        $me = $this->mine($request, $area);
        abort_if($area->level !== 'ward', 404);
        $search = strtoupper(trim((string) $request->query('search')));
        $page = Farmer::query()->here()->in([$area->path])->when($search !== '', fn ($query) => $query->where('number', 'like', '%'.addcslashes($search, '%_\\').'%'))->orderBy('number')->cursorPaginate(30)->withQueryString();

        return Inertia::render('wards/Farms', [
            'ward' => ['id' => $area->id, 'name' => $area->name], 'line' => $this->line($me, $area), 'search' => $search, 'next' => $page->nextPageUrl(), 'previous' => $page->previousPageUrl(),
            'farms' => array_map(fn (Farmer $one): array => ['id' => $one->id, 'number' => $one->number, 'farms' => $one->farms, 'since' => $one->created_at->toDateString(), 'last' => $one->updated_at->toDateString()], $page->items()),
        ]);
    }

    public function show(Request $request, Farmer $farmer): Response|RedirectResponse
    {
        $me = $this->mine($request, $farmer->load('area')->area);
        abort_if($farmer->merged_into !== null, 404);
        if ($this->access->may($me, 'farmers.see', $farmer->area)) {
            return redirect("/hq/farmers/{$farmer->id}");
        }
        $open = (int) $request->session()->get("farm.{$farmer->id}", 0) > now()->getTimestamp();
        $parts = $this->parts->cardsOf($farmer->id, $request->user());

        return Inertia::render('wards/Farm', [
            'farm' => [
                'id' => $farmer->id, 'number' => $farmer->number, 'name' => $open ? $farmer->name : null, 'phone' => $open ? $farmer->phone : null, 'farms' => $farmer->farms, 'since' => $farmer->created_at->toDateString(), 'left' => $farmer->left_at?->toDateString(),
                'home' => ($farmer->adults ?? 0) + ($farmer->children ?? 0), 'answers' => count($farmer->answers),
            ],
            'line' => [...$this->line($me, $farmer->area), ['id' => $farmer->area->id, 'name' => $farmer->area->name]],
            'names' => (object) $this->names(),
            // Free words may hold a name, so they stay with the people of the ward.
            'parts' => (object) $this->quiet(array_intersect_key($parts, array_flip(['farm', 'animals', 'slips', 'visits', 'lessons']))),
        ]);
    }

    public function name(Request $request, Farmer $farmer): RedirectResponse
    {
        $this->mine($request, $farmer->load('area')->area);
        $data = $request->validate(['why' => 'required|string|min:5|max:200'], ['why.*' => 'Write why you need the name.']);
        DB::transaction(fn () => $this->history->record('farmer.name-seen', 'farmer', $farmer->id, $farmer->number, reason: $data['why']));
        $request->session()->put("farm.{$farmer->id}", now()->getTimestamp() + self::OPEN);

        return back();
    }

    /** @return array<string, array{name: string, picture: string}> Plants and animals by their id */
    private function names(): array
    {
        $all = [];
        foreach (app(Produce::class)->all() as $one) {
            [$kind, $id] = explode(':', $one['key']);
            if ($kind !== 'eggs') {
                $all[$id] = ['name' => $one['name']['en'], 'picture' => $one['picture']];
            }
        }

        return $all;
    }

    /**
     * @param  array<array-key, mixed>  $all
     * @return array<array-key, mixed>
     */
    private function quiet(array $all): array
    {
        foreach ($all as $key => $one) {
            if (in_array($key, ['note', 'answer', 'words', 'photo', 'shape'], true)) {
                $all[$key] = null;
            } elseif (is_array($one)) {
                $all[$key] = $this->quiet($one);
            }
        }

        return $all;
    }

    private function mine(Request $request, Area $area): User
    {
        $me = $request->user();
        abort_unless($this->access->may($me, 'jobs.give', $area) && $this->access->may($me, 'reports.see', $area), 404);

        return $me;
    }

    /** @return list<array{id: string, name: string}> */
    private function line(User $me, Area $area): array
    {
        return array_values($area->line()->filter(fn (Area $one): bool => $one->id !== $area->id && $this->access->may($me, 'reports.see', $one))->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name])->all());
    }
}
