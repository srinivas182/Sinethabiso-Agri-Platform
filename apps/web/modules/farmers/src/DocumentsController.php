<?php

namespace Modules\Farmers;

use App\Platform\History\History;
use App\Platform\People\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Papers of a farmer. Only people who may change this farmer can open them, and every look is written down. */
class DocumentsController
{
    public function __construct(private readonly Access $access, private readonly History $history) {}

    public function store(Request $request, Farmer $farmer, Pictures $pictures): RedirectResponse
    {
        $this->must($request, $farmer);
        $data = $request->validate(['kind' => ['required', Rule::in(array_keys(Document::KINDS))], 'file' => 'required|file|max:12288'],
            ['file.*' => 'Use a photo or a PDF of at most 12 MB.', 'kind.*' => 'Choose what it is.']);
        $file = $request->file('file');
        if ($file->getMimeType() === 'application/pdf') {
            $path = 'papers/'.Str::uuid7().'.pdf';
            Storage::put($path, $file->getContent());
        } else {
            $path = $pictures->keep($file, 'papers', 2000) ?? throw ValidationException::withMessages(['file' => 'Use a photo or a PDF of at most 12 MB.']);
        }
        DB::transaction(function () use ($farmer, $data, $path, $request): void {
            Document::create(['farmer_id' => $farmer->id, 'kind' => $data['kind'], 'path' => $path, 'type' => str_ends_with($path, '.pdf') ? 'application/pdf' : 'image/jpeg', 'size' => Storage::size($path), 'added_by' => $request->user()->id]);
            $this->history->record('farmer.paper-added', 'farmer', $farmer->id, $farmer->number, after: ['kind' => $data['kind']]);
        });

        return back()->with('notice', 'The paper is saved');
    }

    public function show(Request $request, Farmer $farmer, Document $document): StreamedResponse
    {
        $this->must($request, $farmer);
        abort_unless($document->farmer_id === $farmer->id && Storage::exists($document->path), 404);
        $this->history->record('farmer.paper-seen', 'farmer', $farmer->id, $farmer->number, after: ['kind' => $document->kind]);
        $name = $farmer->number.'-'.$document->kind.($document->type === 'application/pdf' ? '.pdf' : '.jpg');

        // A PDF is saved, not opened: it can hold a program.
        return Storage::response($document->path, $name, ['Content-Type' => $document->type, 'Cache-Control' => 'private, no-store'], $document->type === 'application/pdf' ? 'attachment' : 'inline');
    }

    public function destroy(Request $request, Farmer $farmer, Document $document): RedirectResponse
    {
        $this->must($request, $farmer);
        abort_unless($document->farmer_id === $farmer->id, 404);
        DB::transaction(function () use ($farmer, $document): void {
            $document->delete();
            $this->history->record('farmer.paper-erased', 'farmer', $farmer->id, $farmer->number, after: ['kind' => $document->kind]);
        });
        Storage::delete($document->path);

        return back()->with('notice', 'The paper is erased');
    }

    private function must(Request $request, Farmer $farmer): void
    {
        abort_unless($this->access->may($request->user(), 'farmers.write', $farmer->area), 404);
    }
}
