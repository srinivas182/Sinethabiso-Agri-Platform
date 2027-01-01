<?php

namespace Modules\Visits;

use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;

class VisitsController
{
    public function __construct(private readonly Rounds $rounds, private readonly Access $access) {}

    public function index(Request $request): Response
    {
        $paths = $this->access->where($request->user(), 'farmers.see');
        $help = $request->query('show') === 'help';
        $visits = Visit::query()->with('farmer')->where(fn ($query) => Area::below($query, $paths, 'visits.area_path'))->where('visited_on', '>', today()->subDays(90)->toDateString())
            ->when($help, fn ($query) => $query->where('state', 'help'))->orderByDesc('visited_on')->orderByDesc('id')->cursorPaginate(30)->withQueryString();

        return Inertia::render('visits/Index', [
            'visits' => array_map(fn (Visit $one) => [...$one->toPage(), 'farmer' => ['id' => $one->farmer->id, 'name' => $one->farmer->name, 'face' => $one->farmer->face]], $visits->items()),
            'next' => $visits->nextPageUrl(), 'help' => $help,
        ]);
    }

    public function store(Request $request, Farmer $farmer): RedirectResponse
    {
        abort_unless($this->access->may($request->user(), 'farmers.write', $farmer->area), 404);
        $data = $request->validate([...Rounds::visitRules(), 'day' => 'nullable|date_format:Y-m-d|before_or_equal:tomorrow'], ['day.*' => 'Choose the day again.', ...Rounds::SAY]);
        // After midnight the day of the phone is ahead of the clock here. Then it is now.
        $at = isset($data['day']) && $data['day'] < today()->toDateString() ? today()->parse($data['day'])->setTime(12, 0) : now();
        try {
            $this->rounds->visit($request->user(), $farmer, $data, $at);
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['state' => $wrong->getMessage()]);
        }

        return back()->with('notice', 'The visit is saved.');
    }
}
