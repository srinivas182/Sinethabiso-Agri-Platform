<?php

namespace Modules\Alerts;

use App\Models\User;
use App\Platform\Field\WardParts;
use App\Platform\Mail\Mail;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Dashboards\CountWard;
use Modules\Dashboards\Measures;

class ReportsController
{
    private const MANY = 60;

    public function __construct(private readonly Reports $reports, private readonly Access $access) {}

    public function index(Request $request, Mail $mail): Response
    {
        $me = $request->user();
        $paths = $this->access->where($me, 'reports.see');
        $week = Reports::week()->toDateString();
        $this->reports->since();
        $wards = fn (): Builder => DB::table('areas')->where('level', 'ward')->whereNull('closed_at')->where('areas.created_at', '<', Reports::week()->addWeek())->where(function (Builder $query) use ($paths): void {
            $query->whereRaw('false');
            foreach ($paths as $path) {
                $query->orWhere('areas.path', 'like', $path.'%');
            }
        })->leftJoin('ward_reports', fn ($join) => $join->on('ward_reports.area_id', '=', 'areas.id')->where('ward_reports.week', $week));
        $counts = $wards()->selectRaw('count(*) AS wards, count(ward_reports.id) AS sent, count(*) FILTER (WHERE ward_reports.id IS NOT NULL AND read_at IS NULL) AS new')->first();
        // First who did not send, then what nobody read.
        $rows = $wards()->orderByRaw('(ward_reports.id IS NOT NULL), (read_at IS NOT NULL), length(areas.name), areas.name')->limit(self::MANY)->get(['areas.id', 'areas.name', 'ward_reports.id as report', 'state', 'good', 'need', 'made_by', 'read_by']);
        $managers = Assignment::query()->now()->whereIn('area_id', $rows->whereNull('report')->pluck('id'))->where('role', 'ward-manager')->with('user')->get()->keyBy('area_id');
        $top = Area::query()->where('path', collect($paths)->sortBy(fn (string $one): int => strlen($one))->first() ?? '')->first();

        return Inertia::render('reports/Index', [
            'week' => $week, 'counts' => ['wards' => (int) $counts?->wards, 'sent' => (int) $counts?->sent, 'new' => (int) $counts?->new],
            'wards' => $rows->map(fn (object $one): array => [
                'id' => $one->id, 'name' => $one->name, 'report' => $one->report, 'state' => $one->state, 'need' => $one->need, 'good' => $one->good, 'by' => $one->made_by, 'readBy' => $one->read_by,
                'manager' => $one->report === null && isset($managers[$one->id]) ? ['name' => $managers[$one->id]->user->name, 'phone' => $managers[$one->id]->user->phone] : null, 'mine' => $one->report === null && $this->leads($me, $one->id),
            ]),
            'kept' => DB::table('kept_reports')->join('areas', 'areas.id', '=', 'kept_reports.area_id')->whereIn('kept_reports.area_path', $top === null ? [] : [$top->path])->orderByDesc('to_on')->orderBy('every')->limit(16)->get(['kept_reports.id', 'every', 'from_on', 'to_on', 'areas.name']),
            'orders' => DB::table('report_orders')->where('user_id', $me->id)->pluck('every'), 'area' => $top === null || $top->level === 'ward' ? null : ['id' => $top->id, 'name' => $top->name],
            'mail' => ['ready' => $mail->ready(), 'address' => $me->email],
        ]);
    }

    /** The week of one ward: to write, or to read. */
    public function week(Request $request, Area $area): Response
    {
        $me = $this->mine($request->user(), $area);
        $week = preg_match('/^\d{4}-\d\d-\d\d$/', (string) $request->query('week')) === 1 ? Carbon::parse((string) $request->query('week'))->startOfWeek(Carbon::MONDAY) : Reports::week();
        $report = WardReport::where('area_id', $area->id)->where('week', $week->toDateString())->first();
        $leads = $report === null && $week->eq(Reports::week()) && $this->leads($me, $area->id);
        $numbers = $report !== null ? $report->numbers : json_decode((string) DB::table('ward_weeks')->where('area_id', $area->id)->where('week', $week->toDateString())->value('numbers'), true);
        $numbers ??= $week->eq(Reports::week()) ? CountWard::count($area, app(WardParts::class)) : [];
        $before = json_decode((string) DB::table('ward_weeks')->where('area_id', $area->id)->where('week', $week->copy()->subWeek()->toDateString())->value('numbers'), true) ?? [];
        $old = Measures::of($before);

        return Inertia::render('reports/Week', [
            'ward' => ['id' => $area->id, 'name' => $area->name], 'week' => $week->toDateString(), 'report' => $report?->toPage(), 'numbers' => $numbers, 'before' => $before, 'measures' => Measures::forPage(),
            'values' => array_map(fn (array $one, string $key) => ['key' => $key, 'value' => $one['value'], 'state' => $one['state'], 'before' => $old[$key]['value'] ?? null], Measures::of($numbers), array_keys(Measures::ALL)),
            'weeks' => WardReport::where('area_id', $area->id)->orderByDesc('week')->limit(8)->get()->map(fn (WardReport $one) => $one->toPage()),
            'can' => ['send' => $leads, 'read' => $report !== null && $report->read_at === null && $this->above($me, $area)],
        ]);
    }

    public function send(Request $request, Area $area): RedirectResponse
    {
        $me = $this->mine($request->user(), $area);
        abort_unless($this->leads($me, $area->id), 403);
        $data = $request->validate(['good' => 'nullable|string|max:500', 'need' => 'nullable|string|max:500'], ['*.*' => 'Write it shorter.']);
        $this->try(fn () => $this->reports->send($me, $area, $data['good'] ?? null, $data['need'] ?? null));

        return back()->with('notice', 'The week is sent');
    }

    public function read(Request $request, WardReport $report): RedirectResponse
    {
        $me = $this->mine($request->user(), $report->load('area')->area);
        abort_unless($this->above($me, $report->area), 403);
        $data = $request->validate(['answer' => 'nullable|string|max:500'], ['*.*' => 'Write it shorter.']);
        $this->try(fn () => $this->reports->read($me, $report, $data['answer'] ?? null));

        return back()->with('notice', "{$report->made_by} sees that you read it");
    }

    public function kept(Request $request, string $kept): Response
    {
        $row = DB::table('kept_reports')->where('id', $kept)->first();
        abort_if($row === null, 404);
        $this->mine($request->user(), Area::findOrFail($row->area_id));

        return Inertia::render('wards/Report', [...json_decode($row->page, true), 'line' => [], 'can' => ['jobs' => false, 'goals' => false], 'made' => Carbon::parse($row->created_at)->toIso8601String(), 'kept' => ['every' => $row->every, 'from' => $row->from_on, 'to' => $row->to_on]]);
    }

    public function order(Request $request, Area $area): RedirectResponse
    {
        $me = $this->mine($request->user(), $area);
        $data = $request->validate(['every' => 'required|in:week,month,quarter', 'on' => 'required|boolean']);
        if ($data['on'] && $me->email === null) {
            throw ValidationException::withMessages(['every' => 'We have no email address of you. Ask who manages the people.']);
        }
        $one = ['user_id' => $me->id, 'area_id' => $area->id, 'every' => $data['every']];
        $data['on'] ? DB::table('report_orders')->insertOrIgnore([...$one, 'id' => (string) str()->uuid7()]) : DB::table('report_orders')->where($one)->delete();

        return back()->with('notice', $data['on'] ? 'You get it by email' : 'You get no more of it');
    }

    /** The letter as it will look. */
    public function look(Request $request, Area $area, Letters $letters): \Illuminate\Http\Response
    {
        $me = $this->mine($request->user(), $area);
        abort_if($area->level === 'ward', 404);

        return response($letters->of($area, $me, 'week')['html']);
    }

    /** Who leads this ward, and nobody above: the report says what the ward says. */
    private function leads(User $me, string $ward): bool
    {
        return $this->access->of($me)->contains(fn (Assignment $one): bool => $one->area_id === $ward && $one->role === 'ward-manager');
    }

    private function above(User $me, Area $ward): bool
    {
        return array_filter($this->access->where($me, 'jobs.give'), fn (string $path): bool => $path !== $ward->path && str_starts_with($ward->path, $path)) !== [];
    }

    private function mine(User $me, Area $area): User
    {
        abort_unless($this->access->may($me, 'reports.see', $area), 404);

        return $me;
    }

    private function try(callable $do): void
    {
        try {
            $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['report' => $wrong->getMessage()]);
        }
    }
}
