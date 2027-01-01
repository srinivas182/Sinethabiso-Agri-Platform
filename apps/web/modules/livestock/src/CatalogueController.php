<?php

namespace Modules\Livestock;

use App\Platform\History\History;
use App\Platform\Languages\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;

/** What we expect from each kind, vaccine plans and medicines. A person who knows animals opens a kind, and the name is kept. */
class CatalogueController
{
    public function __construct(private readonly History $history) {}

    public function index(Request $request): Response
    {
        return Inertia::render('animals/Catalogue', [
            'kinds' => Kind::query()->orderByRaw('published_at IS NULL, created_at, id')->get()->map(fn (Kind $one) => $one->toPage()),
            'medicines' => DB::table('medicines')->whereNull('closed_at')->orderBy('name')->get(['id', 'name', 'wait_eggs AS waitEggs', 'wait_meat AS waitMeat']),
            'farms' => Farmer::FARMS, 'names' => Languages::NAMES, 'person' => $request->user()->name,
        ]);
    }

    public function start(StartContent $content): RedirectResponse
    {
        $added = $content->add();

        return back()->with('notice', $added === 0 ? 'Everything was here already' : 'Added as drafts. Ask somebody who knows animals to read them');
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Kind);
    }

    public function update(Request $request, Kind $kind): RedirectResponse
    {
        return $this->save($request, $kind);
    }

    public function open(Request $request, Kind $kind): RedirectResponse
    {
        $data = $request->validate(['open' => 'required|boolean', 'checkedBy' => 'required_if:open,true|nullable|string|max:120'], ['checkedBy.*' => 'Write who checked this.']);
        DB::transaction(function () use ($kind, $data): void {
            $kind->update(['published_at' => $data['open'] ? now() : null, 'checked_by' => $data['checkedBy'] ?? $kind->checked_by]);
            $this->history->record($data['open'] ? 'kind.opened' : 'kind.closed', 'animal-kind', $kind->id, $kind->name['en'], after: $data['open'] ? ['checked by' => $data['checkedBy']] : null);
        });
        CountAnimals::dispatch();

        return back()->with('notice', $data['open'] ? 'Farmers can use this now' : 'Nobody can choose this now. What is there stays');
    }

    public function medicine(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:80', 'waitEggs' => 'required|integer|between:0,365', 'waitMeat' => 'required|integer|between:0,365'], ['name.*' => 'Write the name on the label.', 'waitEggs.*' => 'Write the waiting days for eggs.', 'waitMeat.*' => 'Write the waiting days for meat.']);
        DB::transaction(function () use ($data): void {
            $name = trim($data['name']);
            DB::table('medicines')->upsert([['id' => (string) Str::uuid7(), 'name' => $name, 'wait_eggs' => $data['waitEggs'], 'wait_meat' => $data['waitMeat'], 'closed_at' => null, 'created_at' => now(), 'updated_at' => now()]], ['name'], ['wait_eggs', 'wait_meat', 'closed_at', 'updated_at']);
            $this->history->record('medicine.saved', 'medicine', $name, $name, after: ['days for eggs' => (int) $data['waitEggs'], 'days for meat' => (int) $data['waitMeat']]);
        });

        return back()->with('notice', 'The medicine is saved');
    }

    public function closeMedicine(string $medicine): RedirectResponse
    {
        DB::transaction(function () use ($medicine): void {
            $name = DB::table('medicines')->where('id', $medicine)->value('name') ?? abort(404);
            DB::table('medicines')->where('id', $medicine)->update(['closed_at' => now(), 'updated_at' => now()]);
            $this->history->record('medicine.closed', 'medicine', $name, $name);
        });

        return back()->with('notice', 'The medicine is gone from the list');
    }

    private function save(Request $request, Kind $kind): RedirectResponse
    {
        $data = $request->validate([
            'picture' => 'required|string|alpha_dash|max:30', 'name' => 'required|array:'.implode(',', array_keys(Languages::NAMES)), 'name.en' => 'required|string|max:60', 'name.*' => 'nullable|string|max:60',
            'farm' => ['required', Rule::in(Farmer::FARMS)], 'type' => ['required', Rule::in(Kind::TYPES)], 'deathsLimit' => 'required|numeric|between:0.1,50',
            'layFrom' => 'required_if:type,eggs|nullable|integer|between:1,100', 'layUntil' => 'required_if:type,eggs|nullable|integer|between:1,500|gt:layFrom', 'layBest' => 'required_if:type,eggs|nullable|integer|between:1,100', 'layLast' => 'required_if:type,eggs|nullable|integer|between:0,100|lte:layBest',
            'readyWeeks' => 'required_unless:type,eggs|nullable|integer|between:1,300', 'kgEach' => 'required_unless:type,eggs|nullable|numeric|between:0.01,100',
            'plan' => 'array|max:20', 'plan.*.day' => 'required|integer|between:0,2000', 'plan.*.name' => 'required|string|max:80',
        ], [
            'name.en.required' => 'Write the name.', 'layFrom.*' => 'Write from which week they lay.', 'layUntil.*' => 'Write until which week they lay.', 'layBest.*' => 'Write the eggs from 100 hens, up to 100.', 'layLast.*' => 'Write fewer eggs than on the best day.',
            'readyWeeks.*' => 'Write after how many weeks.', 'kgEach.*' => 'Write kg, like 1.5.', 'deathsLimit.*' => 'Write a number, like 2.', 'plan.*.day.*' => 'Write the day of life.', 'plan.*.name.*' => 'Write the name of the vaccine.', '*.*' => 'Look at this answer again.',
        ]);
        $eggs = $data['type'] === 'eggs';
        DB::transaction(function () use ($kind, $data, $eggs): void {
            $new = ! $kind->exists;
            $plan = array_map(fn (array $one): array => ['day' => (int) $one['day'], 'name' => trim($one['name'])], array_values($data['plan'] ?? []));
            usort($plan, fn (array $a, array $b): int => $a['day'] <=> $b['day']);
            $kind->fill([
                'picture' => $data['picture'], 'name' => array_map('trim', array_filter($data['name'], 'filled')), 'farm' => $data['farm'], 'type' => $data['type'], 'deaths_limit' => $data['deathsLimit'], 'plan' => $plan,
                'lay_from' => $eggs ? $data['layFrom'] : null, 'lay_until' => $eggs ? $data['layUntil'] : null, 'lay_best' => $eggs ? $data['layBest'] : null, 'lay_last' => $eggs ? $data['layLast'] : null,
                'ready_weeks' => $eggs ? null : $data['readyWeeks'], 'kg_each' => $eggs ? null : $data['kgEach'],
            ])->save();
            $this->history->record($new ? 'kind.added' : 'kind.changed', 'animal-kind', $kind->id, $kind->name['en']);
        });
        CountAnimals::dispatch();

        return back()->with('notice', $kind->published_at === null ? 'Saved as a draft' : 'Saved');
    }
}
