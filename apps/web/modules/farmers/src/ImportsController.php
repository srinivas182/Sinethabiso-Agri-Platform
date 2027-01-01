<?php

namespace Modules\Farmers;

use App\Models\User;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** First we look at the list and say what we found. Nothing is added before the person says yes. */
class ImportsController
{
    public function __construct(private readonly Access $access) {}

    public function create(Request $request): Response
    {
        return Inertia::render('farmers/List', [
            'starts' => Area::whereIn('path', $this->access->where($request->user(), 'farmers.write'))->whereNull('closed_at')->orderByRaw('length(path)')->get()
                ->map(fn (Area $area) => ['id' => $area->id, 'name' => $area->name, 'level' => $area->level]),
            'most' => ListReader::MOST,
        ]);
    }

    public function store(Request $request, ListReader $reader): RedirectResponse
    {
        $data = $request->validate(['area' => 'required|uuid', 'list' => 'required|file|max:10240'], ['area.*' => 'Choose where these farmers are.', 'list.*' => 'Choose a CSV file of at most 10 MB.']);
        $area = Area::find($data['area']);
        if ($area === null || ! $this->access->may($request->user(), 'farmers.write', $area)) {
            throw ValidationException::withMessages(['area' => 'Choose an area where you work.']);
        }
        $file = $request->file('list');
        if (! str_starts_with((string) $file->getMimeType(), 'text/')) {
            throw ValidationException::withMessages(['list' => 'This is not a CSV file. In Excel choose "Save as", then "CSV".']);
        }
        $path = 'lists/'.Str::uuid7().'.csv';
        Storage::put($path, $file->getContent());
        $found = $reader->read($path, $area);
        if ($found['error'] !== null) {
            Storage::delete($path);
            throw ValidationException::withMessages(['list' => $found['error']]);
        }
        $import = Import::create([
            'area_id' => $area->id, 'added_by' => $request->user()->id, 'path' => $path,
            'rows' => $found['rows'], 'good' => count($found['good']), 'problems' => array_slice($found['problems'], 0, 200),
        ]);

        return redirect("/hq/farmers/list/{$import->id}");
    }

    public function show(Request $request, Import $import): Response
    {
        $this->must($request->user(), $import);

        return Inertia::render('farmers/ListResult', ['list' => [
            'id' => $import->id, 'area' => $import->area->name, 'status' => $import->status, 'rows' => $import->rows, 'good' => $import->good,
            'bad' => $import->rows - $import->good, 'added' => $import->added, 'doubles' => $import->doubles, 'problems' => $import->problems,
        ]]);
    }

    public function start(Request $request, Import $import): RedirectResponse
    {
        $this->must($request->user(), $import);
        // Two presses on the button start it once.
        if ($import->good > 0 && Import::whereKey($import->id)->where('status', 'checked')->update(['status' => 'working']) === 1) {
            RunImport::dispatch($import->id);
        }

        return back();
    }

    private function must(User $me, Import $import): void
    {
        abort_unless($import->added_by === $me->id && $this->access->may($me, 'farmers.write', $import->area), 404);
    }
}
