<?php

namespace Modules\Dashboards;

use App\Models\User;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** From the nation down to one ward: the same page on each level, a sheet to print, and a wall for a meeting. */
class TodayController
{
    public function __construct(private readonly Access $access, private readonly Level $level, private readonly ModuleManager $modules) {}

    /** Everybody starts at the widest area that is theirs. */
    public function home(Request $request): RedirectResponse
    {
        $paths = $this->access->where($request->user(), 'reports.see');
        usort($paths, fn (string $one, string $other): int => strlen($one) <=> strlen($other));
        $area = Area::where('path', $paths[0] ?? '')->firstOrFail();

        return redirect($area->level === 'ward' ? "/hq/wards/{$area->id}" : "/hq/today/{$area->id}");
    }

    public function show(Request $request, Area $area): Response|RedirectResponse
    {
        if ($area->level === 'ward') {
            return redirect("/hq/wards/{$area->id}");
        }

        return Inertia::render('wards/Today', $this->page($request, $area));
    }

    /** One sheet of paper, or a PDF from the browser. Without the name of any farmer. */
    public function report(Request $request, Area $area): Response
    {
        return Inertia::render('wards/Report', [...$this->page($request, $area), 'made' => now()->toIso8601String()]);
    }

    /** The areas below as a list for a spreadsheet. */
    public function table(Request $request, Area $area): StreamedResponse
    {
        $page = $this->page($request, $area);
        // A name that starts with = or + would be a formula in a spreadsheet.
        $safe = fn (mixed $one): string => preg_match('/^[=+\-@\t\r]/', (string) $one) === 1 && ! is_numeric($one) ? "'".$one : (string) $one;

        return response()->streamDownload(function () use ($page, $safe): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\u{FEFF}");
            $keys = array_column($page['measures'], 'name', 'key');
            fputcsv($out, ['Name', 'State', 'Farmers', 'Field officers', 'Wards', ...array_map(fn (string $one): string => "{$one} %", array_values($keys))], escape: '');
            foreach ($page['children'] as $one) {
                fputcsv($out, array_map($safe, [$one['name'], ['bad' => 'Needs help', 'watch' => 'Watch', 'good' => 'Good', 'none' => 'Too small to compare'][$one['state']], $one['farmers'], $one['officers'], $one['wards'], ...array_map(fn (string $key) => $one['measures'][$key][0] ?? '', array_keys($keys))]), escape: '');
            }
            fclose($out);
        }, str($area->name)->slug().'-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Large, for a screen in a meeting room. It looks for news by itself. */
    public function wall(Request $request, Area $area): Response
    {
        return Inertia::render('wards/Wall', $this->page($request, $area));
    }

    /** @return array<string, mixed> */
    private function page(Request $request, Area $area): array
    {
        $me = $request->user();
        abort_unless($area->level !== 'ward' && $this->access->may($me, 'reports.see', $area), 404);

        return [
            'area' => ['id' => $area->id, 'name' => $area->name, 'level' => $area->level], 'line' => $this->line($me, $area), ...$this->level->of($area),
            'can' => ['jobs' => $this->modules->isOn('visits') && $this->access->may($me, 'jobs.give', $area), 'goals' => $this->access->may($me, 'goals.manage', $area)],
        ];
    }

    /** @return list<array{id: string, name: string}> */
    private function line(User $me, Area $area): array
    {
        return array_values($area->line()->filter(fn (Area $one) => $one->id !== $area->id && $this->access->may($me, 'reports.see', $one))->map(fn (Area $one) => ['id' => $one->id, 'name' => $one->name])->all());
    }
}
