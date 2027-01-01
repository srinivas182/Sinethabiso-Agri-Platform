<?php

namespace Modules\Training;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;

class AdviceController
{
    public function __construct(private readonly Access $access, private readonly History $history) {}

    public function index(Request $request): Response
    {
        $paths = $this->access->where($request->user(), 'lessons.manage');

        return Inertia::render('training/Advice', [
            'advice' => Advice::query()->where(fn ($query) => Area::below($query, $paths, 'advice.area_path'))->with('area')->orderByRaw('published_at IS NULL, created_at, id')->limit(300)->get()->map(fn (Advice $one) => $one->toPage()),
            'lessons' => Lesson::query()->orderBy('created_at')->limit(200)->get()->map(fn (Lesson $one) => ['id' => $one->id, 'name' => $one->name()]),
            // Down to the regions. A ward is found by its name in the search of areas, a whole nation of wards is no list.
            'areas' => Area::query()->whereIn('level', ['nation', 'province', 'region'])->whereNull('closed_at')->where(fn ($query) => Area::below($query, $paths, 'areas.path'))->orderByRaw('length(path), name')->limit(500)->get()
                ->map(fn (Area $one) => ['id' => $one->id, 'name' => $one->name, 'level' => $one->level]),
            'kinds' => Farmer::FARMS, 'names' => Languages::NAMES, 'month' => now()->month, 'person' => $request->user()->name,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Advice);
    }

    public function update(Request $request, Advice $advice): RedirectResponse
    {
        $this->mustManage($request->user(), $advice->area);

        return $this->save($request, $advice);
    }

    public function open(Request $request, Advice $advice): RedirectResponse
    {
        $this->mustManage($request->user(), $advice->area);
        $data = $request->validate(['open' => 'required|boolean', 'checkedBy' => 'required_if:open,true|nullable|string|max:120'], ['checkedBy.*' => 'Write who checked this.']);
        DB::transaction(function () use ($advice, $data): void {
            $advice->update(['published_at' => $data['open'] ? now() : null, 'checked_by' => $data['checkedBy'] ?? $advice->checked_by]);
            $this->history->record($data['open'] ? 'advice.opened' : 'advice.closed', 'advice', $advice->id, mb_substr($advice->text['en'], 0, 60), after: $data['open'] ? ['checked by' => $data['checkedBy']] : null);
        });

        return back()->with('notice', $data['open'] ? 'Farmers see this now' : 'This advice is hidden');
    }

    private function save(Request $request, Advice $advice): RedirectResponse
    {
        $data = $request->validate([
            'picture' => 'required|string|alpha_dash|max:30', 'text' => 'required|array:'.implode(',', array_keys(Languages::NAMES)), 'text.en' => 'required|string|max:160', 'text.*' => 'nullable|string|max:200',
            'farms' => 'array', 'farms.*' => [Rule::in(Farmer::FARMS)], 'months' => 'array', 'months.*' => 'integer|between:1,12|distinct', 'area' => 'required|uuid', 'lesson' => 'nullable|exists:lessons,id',
        ], ['text.en.required' => 'Write one or two short sentences.', 'text.*.max' => 'Use fewer words.', 'area.*' => 'Choose where.', '*.*' => 'Look at this answer again.']);
        $area = Area::findOrFail($data['area']);
        $this->mustManage($request->user(), $area);
        DB::transaction(function () use ($advice, $data, $area): void {
            $new = ! $advice->exists;
            $advice->fill([
                'picture' => $data['picture'], 'text' => array_map('trim', array_filter($data['text'], 'filled')), 'farms' => array_values($data['farms'] ?? []),
                'months' => array_map('intval', array_values($data['months'] ?? [])), 'area_id' => $area->id, 'area_path' => $area->path, 'lesson_id' => $data['lesson'] ?? null,
            ])->save();
            $this->history->record($new ? 'advice.added' : 'advice.changed', 'advice', $advice->id, mb_substr($advice->text['en'], 0, 60));
        });

        return back()->with('notice', $advice->published_at === null ? 'Saved as a draft' : 'The advice is saved');
    }

    private function mustManage(User $me, Area $area): void
    {
        abort_unless($this->access->may($me, 'lessons.manage', $area), 404);
    }
}
