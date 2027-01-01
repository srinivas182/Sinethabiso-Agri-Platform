<?php

namespace Modules\Crops;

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

/** Growing times and sprays. A person who knows farming opens a crop, and the name is kept. */
class CatalogueController
{
    public function __construct(private readonly History $history) {}

    public function index(Request $request): Response
    {
        return Inertia::render('crops/Catalogue', [
            'crops' => Crop::query()->orderByRaw('published_at IS NULL, created_at, id')->get()->map(fn (Crop $one) => $one->toPage()),
            'sprays' => DB::table('sprays')->whereNull('closed_at')->orderBy('name')->get(['id', 'name', 'wait_days AS wait']),
            'kinds' => Farmer::FARMS, 'names' => Languages::NAMES, 'person' => $request->user()->name,
        ]);
    }

    public function start(StartContent $content): RedirectResponse
    {
        $added = $content->add();

        return back()->with('notice', $added === 0 ? 'Everything was here already' : 'Added as drafts. Ask somebody who knows farming to read them');
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Crop);
    }

    public function update(Request $request, Crop $crop): RedirectResponse
    {
        return $this->save($request, $crop);
    }

    public function open(Request $request, Crop $crop): RedirectResponse
    {
        $data = $request->validate(['open' => 'required|boolean', 'checkedBy' => 'required_if:open,true|nullable|string|max:120'], ['checkedBy.*' => 'Write who checked this.']);
        DB::transaction(function () use ($crop, $data): void {
            $crop->update(['published_at' => $data['open'] ? now() : null, 'checked_by' => $data['checkedBy'] ?? $crop->checked_by]);
            $this->history->record($data['open'] ? 'crop.opened' : 'crop.closed', 'crop', $crop->id, $crop->name['en'], after: $data['open'] ? ['checked by' => $data['checkedBy']] : null);
        });
        CountHarvest::dispatch();

        return back()->with('notice', $data['open'] ? 'Farmers can plant this now' : 'Nobody can choose this now. What grows stays');
    }

    public function spray(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:80', 'wait' => 'required|integer|between:0,365'], ['name.*' => 'Write the name on the bottle.', 'wait.*' => 'Write the waiting days on the bottle.']);
        DB::transaction(function () use ($data): void {
            DB::table('sprays')->upsert([['id' => (string) Str::uuid7(), 'name' => trim($data['name']), 'wait_days' => $data['wait'], 'closed_at' => null, 'created_at' => now(), 'updated_at' => now()]], ['name'], ['wait_days', 'closed_at', 'updated_at']);
            $this->history->record('spray.saved', 'spray', trim($data['name']), trim($data['name']), after: ['waiting days' => (int) $data['wait']]);
        });

        return back()->with('notice', 'The spray is saved');
    }

    public function closeSpray(string $spray): RedirectResponse
    {
        DB::transaction(function () use ($spray): void {
            $name = DB::table('sprays')->where('id', $spray)->value('name') ?? abort(404);
            DB::table('sprays')->where('id', $spray)->update(['closed_at' => now(), 'updated_at' => now()]);
            $this->history->record('spray.closed', 'spray', $name, $name);
        });

        return back()->with('notice', 'The spray is gone from the list');
    }

    private function save(Request $request, Crop $crop): RedirectResponse
    {
        $data = $request->validate([
            'picture' => 'required|string|alpha_dash|max:30', 'name' => 'required|array:'.implode(',', array_keys(Languages::NAMES)), 'name.en' => 'required|string|max:60', 'name.*' => 'nullable|string|max:60',
            'farm' => ['required', Rule::in(Farmer::FARMS)], 'kind' => 'required|in:crop,tree', 'kgPerPlant' => 'nullable|numeric|between:0.001,2000', 'months' => 'array', 'months.*' => 'integer|between:1,12|distinct',
            'days' => 'required_if:kind,crop|nullable|integer|between:5,1000', 'weeks' => 'required_if:kind,crop|nullable|integer|between:1,104',
            'harvestMonths' => 'required_if:kind,tree|array', 'harvestMonths.*' => 'integer|between:1,12|distinct', 'fullAfterYears' => 'required_if:kind,tree|nullable|integer|between:1,30',
        ], [
            'name.en.required' => 'Write the name.', 'days.*' => 'Write the days until the first harvest.', 'weeks.*' => 'Write for how many weeks it gives.',
            'harvestMonths.required_if' => 'Choose the months of the harvest.', 'fullAfterYears.*' => 'Write after how many years.', 'kgPerPlant.*' => 'Write kg, like 0.5.', '*.*' => 'Look at this answer again.',
        ]);
        $tree = $data['kind'] === 'tree';
        $numbers = fn (string $key): array => array_map('intval', array_values($data[$key] ?? []));
        DB::transaction(function () use ($crop, $data, $tree, $numbers): void {
            $new = ! $crop->exists;
            $crop->fill([
                'picture' => $data['picture'], 'name' => array_map('trim', array_filter($data['name'], 'filled')), 'farm' => $data['farm'], 'kind' => $data['kind'], 'kg_per_plant' => $data['kgPerPlant'] ?? null, 'months' => $numbers('months'),
                'days' => $tree ? null : $data['days'], 'weeks' => $tree ? null : $data['weeks'], 'harvest_months' => $tree ? $numbers('harvestMonths') : [], 'full_after_years' => $tree ? $data['fullAfterYears'] : null,
            ])->save();
            $this->history->record($new ? 'crop.added' : 'crop.changed', 'crop', $crop->id, $crop->name['en']);
        });
        CountHarvest::dispatch();

        return back()->with('notice', $crop->published_at === null ? 'Saved as a draft' : 'The crop is saved');
    }
}
