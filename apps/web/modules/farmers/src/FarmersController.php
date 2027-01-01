<?php

namespace Modules\Farmers;

use App\Models\User;
use App\Platform\Field\FieldParts;
use App\Platform\History\HistoryEntry;
use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Phone;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FarmersController
{
    private const MANY = 300;

    public function __construct(
        private readonly Farmers $farmers,
        private readonly Access $access,
        private readonly Languages $languages,
        private readonly Pictures $pictures,
    ) {}

    public function index(Request $request): Response
    {
        $me = $request->user();
        $search = trim((string) $request->query('search'));
        $area = $request->query('area') === null ? null : Area::find((string) $request->query('area'));
        $farms = in_array($request->query('farms'), Farmer::FARMS, true) ? $request->query('farms') : null;
        $show = in_array($request->query('show'), ['ask', 'left'], true) ? $request->query('show') : null;

        $many = false;
        $query = Farmer::query()->in($this->access->where($me, 'farmers.see'))->whereNull('merged_into')
            ->when($show === 'left', fn (Builder $query) => $query->whereNotNull('left_at'), fn (Builder $query) => $query->whereNull('left_at'))
            ->when($show === 'ask', fn (Builder $query) => $query->whereRaw("NOT jsonb_exists_all(answers, ARRAY['photo','place','messages','share'])"))
            ->when($search !== '', fn (Builder $query) => $this->search($query, $search))
            ->when($area !== null, fn (Builder $query) => $query->where('area_path', 'like', $area->path.'%'))
            ->when($farms !== null, fn (Builder $query) => $query->whereRaw('farms @> ?::jsonb', [json_encode([$farms])]));
        if ($search !== '') {
            // A common name fits a hundred thousand farmers. Sorting them all takes seconds and helps nobody,
            // so we stop early and ask for more letters.
            $ids = $query->limit(self::MANY + 1)->pluck('id');
            $many = $ids->count() > self::MANY;
            $query = Farmer::query()->whereKey($ids->all());
        }
        $page = $query->with('area')->orderBy('name')->orderBy('id')->cursorPaginate(24)->withQueryString();

        return Inertia::render('farmers/Index', [
            'farmers' => array_map(fn (Farmer $one) => $this->small($one), $page->items()),
            'next' => $many ? null : $page->nextPageUrl(),
            'previous' => $many ? null : $page->previousPageUrl(),
            'many' => $many,
            'search' => $search,
            'area' => $area === null ? null : ['id' => $area->id, 'name' => $area->name],
            'farms' => $farms,
            'show' => $show,
            'kinds' => Farmer::FARMS,
        ]);
    }

    public function create(Request $request): Response
    {
        $starts = $this->starts($request->user());
        $open = $this->languages->open('farmer');

        return Inertia::render('farmers/New', [
            'starts' => $starts,
            'kinds' => Farmer::FARMS,
            'faces' => Farmer::FACES,
            'choices' => array_intersect_key(Languages::NAMES, array_flip($open)),
            'packs' => array_combine($open, array_map(fn (string $language) => $this->languages->pack($language, 'farmer'), $open)),
        ]);
    }

    /** Asked before the long questions, so that nobody answers them twice. */
    public function doubles(Request $request): JsonResponse
    {
        $data = $this->basics($request);
        $found = $this->farmers->doubles($data['name'], $data['phone'], $data['id_number'] === null ? null : IdNumber::hash($data['id_number']), $data['ward']);
        $paths = $this->access->where($request->user(), 'farmers.see');

        return response()->json(['doubles' => $found
            // A record in another area is only named as a number: this person may not see that farmer.
            ->map(fn (Farmer $one) => $this->mayIn($one->area_path, $paths)
                ? [...$this->small($one), 'sameId' => $data['id_number'] !== null && $one->id_hash === IdNumber::hash($data['id_number'])] : null)
            ->filter()->values()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $basics = $this->basics($request);
        $more = $request->validate([
            'language' => ['required', Rule::in($this->languages->open('farmer'))],
            'farms' => 'array', 'farms.*' => [Rule::in(Farmer::FARMS)],
            'adults' => 'nullable|integer|min:0|max:50', 'children' => 'nullable|integer|min:0|max:50',
            'born' => 'nullable|integer|min:1900|max:'.now()->year, 'sex' => 'nullable|in:woman,man',
            'face' => 'integer|min:0|max:'.(Farmer::FACES - 1),
            'answers' => 'array', 'answers.*' => 'boolean',
            'latitude' => 'nullable|numeric|between:-90,90|required_with:longitude', 'longitude' => 'nullable|numeric|between:-180,180|required_with:latitude',
            'photo' => 'nullable|file|max:12288',
        ], ['photo.*' => 'This photo cannot be used. Take it again.', '*.*' => 'Look at this answer again.']);
        $answers = array_map('boolval', array_intersect_key($more['answers'] ?? [], array_flip(array_column(Purpose::cases(), 'value'))));
        $ward = $basics['ward'];
        $double = $basics['id_number'] === null ? null : Farmer::whereNull('merged_into')->where('id_hash', IdNumber::hash($basics['id_number']))->exists();
        if ($double) {
            throw ValidationException::withMessages(['id_number' => 'A farmer with this ID number is here already.']);
        }
        unset($basics['ward']);
        $place = ($answers['place'] ?? false) && isset($more['latitude']);
        // Checked before anything is saved, so that a bad photo does not leave half a farmer.
        $photo = ($answers['photo'] ?? false) && $request->file('photo') instanceof UploadedFile ? $this->photo($request->file('photo')) : null;

        $farmer = $this->farmers->add($request->user(), $ward, [
            ...$basics, 'language' => $more['language'], 'farms' => array_values(array_unique($more['farms'] ?? [])),
            'adults' => $more['adults'] ?? null, 'children' => $more['children'] ?? null, 'born' => $more['born'] ?? null, 'sex' => $more['sex'] ?? null,
            'face' => $more['face'] ?? 0, 'latitude' => $place ? $more['latitude'] : null, 'longitude' => $place ? $more['longitude'] : null, 'photo_path' => $photo,
        ], $answers);

        return redirect("/hq/farmers/{$farmer->id}")->with('notice', "{$farmer->name} is added");
    }

    public function show(Request $request, Farmer $farmer): Response|RedirectResponse
    {
        if ($farmer->merged_into !== null) {
            return redirect("/hq/farmers/{$farmer->merged_into}");
        }
        $this->mustSee($request->user(), $farmer);
        $write = $this->mayWrite($request->user(), $farmer);
        $paths = $this->access->where($request->user(), 'farmers.see');

        return Inertia::render('farmers/Show', [
            'farmer' => [
                ...$this->small($farmer),
                'line' => $farmer->area->line()->pluck('name')->slice(1)->values(),
                'phone' => $farmer->phone, 'language' => $farmer->language, 'languageName' => Languages::NAMES[$farmer->language] ?? $farmer->language,
                // Never the whole number on a screen. The last three are enough to compare with a card.
                'idEnd' => $farmer->id_number === null ? null : substr($farmer->id_number, -3),
                'born' => $farmer->born, 'sex' => $farmer->sex, 'adults' => $farmer->adults, 'children' => $farmer->children,
                'place' => $farmer->latitude === null ? null : ['latitude' => (float) $farmer->latitude, 'longitude' => (float) $farmer->longitude],
                'signsIn' => $farmer->user_id !== null, 'since' => $farmer->created_at->toIso8601String(), 'left' => $farmer->left_at?->toIso8601String(),
            ],
            'answers' => (object) $farmer->answers,
            'purposes' => array_column(Purpose::cases(), 'value'),
            'consents' => $farmer->consents()->orderByDesc('answered_at')->orderByDesc('id')->limit(12)->get()->map(fn (Consent $one) => [
                'id' => $one->id, 'purpose' => $one->purpose->value, 'answer' => $one->answer, 'words' => $one->words, 'by' => $one->asked_by_name, 'at' => $one->answered_at->toIso8601String(),
            ]),
            'documents' => $farmer->documents()->latest()->get()->map(fn (Document $one) => ['id' => $one->id, 'kind' => Document::KINDS[$one->kind] ?? $one->kind, 'picture' => $one->type === 'image/jpeg', 'at' => $one->created_at->toIso8601String()]),
            // What other modules know about this farmer, by the name of the module.
            'parts' => (object) app(FieldParts::class)->cardsOf($farmer->id, $request->user()),
            'documentKinds' => Document::KINDS,
            'pack' => $this->languages->pack($farmer->language, 'farmer'),
            'canWrite' => $write,
            'kinds' => Farmer::FARMS,
            'faces' => Farmer::FACES,
            'languages' => array_intersect_key(Languages::NAMES, array_flip($this->languages->open('farmer'))),
            // Looked for after the page is there, so that the page itself is fast.
            'doubles' => Inertia::defer(fn () => $write ? $this->farmers->doubles($farmer->name, $farmer->phone, $farmer->id_hash, $farmer->area, $farmer->id)
                ->filter(fn (Farmer $one) => $this->mayIn($one->area_path, $paths))->map(fn (Farmer $one) => $this->small($one))->values() : []),
            'history' => HistoryEntry::query()->where('subject_type', 'farmer')->where('subject_id', $farmer->id)->orderByDesc('happened_at')->limit(8)->get()
                ->map(fn (HistoryEntry $entry) => ['id' => $entry->id, 'at' => $entry->happened_at->toIso8601String(), 'who' => $entry->actor_name, 'action' => $entry->action, 'subject' => $farmer->name, 'reason' => $entry->reason]),
        ]);
    }

    public function update(Request $request, Farmer $farmer): RedirectResponse
    {
        $this->mustWrite($request->user(), $farmer);
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:120', 'phone' => 'sometimes|nullable|string|max:30', 'id_number' => 'sometimes|nullable|string|max:20',
            'language' => ['sometimes', Rule::in($this->languages->open('farmer'))], 'farms' => 'sometimes|array', 'farms.*' => [Rule::in(Farmer::FARMS)],
            'adults' => 'sometimes|nullable|integer|min:0|max:50', 'children' => 'sometimes|nullable|integer|min:0|max:50',
            'born' => 'sometimes|nullable|integer|min:1900|max:'.now()->year, 'sex' => 'sometimes|nullable|in:woman,man',
            'face' => 'sometimes|integer|min:0|max:'.(Farmer::FACES - 1),
        ], ['name.*' => 'Write the name.', 'born.*' => 'Write a year like 1972.', '*.*' => 'Look at this answer again.']);
        foreach (['phone' => $this->phone(...), 'id_number' => $this->idNumber(...)] as $field => $clean) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $clean($data[$field]);
            }
        }
        // An empty ID field on the page means "not changed": the page never knew the number.
        if (($data['id_number'] ?? null) === null) {
            unset($data['id_number']);
        } elseif (Farmer::whereNull('merged_into')->whereKeyNot($farmer->id)->where('id_hash', IdNumber::hash($data['id_number']))->exists()) {
            throw ValidationException::withMessages(['id_number' => 'Another farmer has this ID number.']);
        }
        $this->farmers->change($farmer, $data);

        return back()->with('notice', 'Saved');
    }

    public function answer(Request $request, Farmer $farmer): RedirectResponse
    {
        $this->mustWrite($request->user(), $farmer);
        $data = $request->validate(['purpose' => ['required', Rule::enum(Purpose::class)], 'answer' => 'required|boolean']);
        $this->farmers->answer($request->user(), $farmer, Purpose::from($data['purpose']), (bool) $data['answer']);

        return back()->with('notice', $data['answer'] ? 'Yes is written down' : 'No is written down');
    }

    public function keepPhoto(Request $request, Farmer $farmer): RedirectResponse
    {
        $this->mustWrite($request->user(), $farmer);
        $request->validate(['photo' => 'required|file|max:12288'], ['photo.*' => 'This photo cannot be used. Take it again.']);
        if ($farmer->said(Purpose::Photo) !== true) {
            throw ValidationException::withMessages(['photo' => 'Ask first: may we keep a photo?']);
        }
        $this->farmers->keepPhoto($farmer, $this->photo($request->file('photo')));

        return back()->with('notice', 'The photo is saved');
    }

    public function keepPlace(Request $request, Farmer $farmer): RedirectResponse
    {
        $this->mustWrite($request->user(), $farmer);
        $place = $request->validate(['latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180']);
        if ($farmer->said(Purpose::Place) !== true) {
            throw ValidationException::withMessages(['place' => 'Ask first: may we keep the place?']);
        }
        $this->farmers->change($farmer, $place);

        return back()->with('notice', 'The place is saved');
    }

    public function photoOf(Request $request, Farmer $farmer): StreamedResponse
    {
        $this->mustSee($request->user(), $farmer);
        abort_if($farmer->photo_path === null || ! Storage::exists($farmer->photo_path), 404);

        return Storage::response($farmer->photo_path, 'farmer.jpg', ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=3600']);
    }

    public function leave(Request $request, Farmer $farmer): RedirectResponse
    {
        $this->mustWrite($request->user(), $farmer);
        $data = $request->validate(['left' => 'required|boolean', 'reason' => 'required_if:left,true|nullable|string|max:300'], ['reason.*' => 'Write the reason.']);
        $this->farmers->leave($farmer, (bool) $data['left'], $data['reason'] ?? null);

        return back()->with('notice', $data['left'] ? "{$farmer->name} left the programme" : "{$farmer->name} is back");
    }

    public function merge(Request $request, Farmer $farmer): RedirectResponse
    {
        $this->mustWrite($request->user(), $farmer);
        $double = Farmer::query()->here()->whereKeyNot($farmer->id)->findOrFail((string) $request->validate(['double' => 'required|uuid'])['double']);
        $this->mustWrite($request->user(), $double);
        if ($farmer->id_hash !== null && $double->id_hash !== null && $farmer->id_hash !== $double->id_hash) {
            throw ValidationException::withMessages(['double' => 'They have different ID numbers, so they are two people.']);
        }
        $this->farmers->merge($farmer, $double);

        return back()->with('notice', 'The two records are one now');
    }

    /** A card to print. The code on it holds only the number of the farmer. */
    public function card(Request $request, Farmer $farmer): Response
    {
        $this->mustSee($request->user(), $farmer);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(300, 0), new SvgImageBackEnd)))->writeString($farmer->number);

        return Inertia::render('farmers/Card', ['farmer' => $this->small($farmer), 'code' => 'data:image/svg+xml;base64,'.base64_encode($svg)]);
    }

    /** @param Builder<Farmer> $query */
    private function search(Builder $query, string $search): void
    {
        $phone = Phone::clean($search);
        $plain = str_replace('-', '', strtoupper($search));
        $number = preg_match('/^T[2-9A-Z]{8}$/', $plain) ? 'T-'.substr($plain, 1, 4).'-'.substr($plain, 5) : null;
        $name = '%'.addcslashes($search, '%_\\').'%';
        if ($phone !== null) {
            $query->where('phone', $phone);
        } elseif ($number !== null) {
            // "Thandeka" and a number without digits look alike, so we look for both.
            $query->where(fn (Builder $both) => $both->where('number', $number)->orWhere('name', 'ilike', $name));
        } elseif (preg_match('/^\d{13}$/', $search)) {
            $query->where('id_hash', IdNumber::hash($search));
        } else {
            $query->where('name', 'ilike', $name);
        }
    }

    /** @return array{name: string, phone: string|null, id_number: string|null, ward: Area} */
    private function basics(Request $request): array
    {
        $data = $request->validate(
            ['name' => 'required|string|max:120', 'phone' => 'nullable|string|max:30', 'id_number' => 'nullable|string|max:20', 'area' => 'required|uuid'],
            ['name.*' => 'Write the name.', 'area.*' => 'Choose the ward.', '*.*' => 'Look at this answer again.'],
        );
        $ward = Area::find($data['area']);
        if ($ward === null || $ward->level !== 'ward' || $ward->closed_at !== null || ! $this->access->may($request->user(), 'farmers.write', $ward)) {
            throw ValidationException::withMessages(['area' => 'Choose a ward where you work.']);
        }

        return ['name' => (string) preg_replace('/\s+/u', ' ', trim($data['name'])), 'phone' => $this->phone($data['phone'] ?? null), 'id_number' => $this->idNumber($data['id_number'] ?? null), 'ward' => $ward];
    }

    private function phone(?string $text): ?string
    {
        return blank($text) ? null : Phone::clean($text) ?? throw ValidationException::withMessages(['phone' => 'This is not a phone number. Write it like 082 123 4567.']);
    }

    private function idNumber(?string $text): ?string
    {
        return blank($text) ? null : IdNumber::clean($text) ?? throw ValidationException::withMessages(['id_number' => 'This number has a mistake. Look at the card again.']);
    }

    private function photo(UploadedFile $file): string
    {
        return $this->pictures->keep($file, 'farmers', 720) ?? throw ValidationException::withMessages(['photo' => 'This photo cannot be used. Take it again.']);
    }

    /** @return array<string, mixed> */
    private function small(Farmer $farmer): array
    {
        return [
            'id' => $farmer->id, 'number' => $farmer->number, 'name' => $farmer->name, 'area' => $farmer->area->name, 'farms' => $farmer->farms, 'face' => $farmer->face,
            'photo' => $farmer->photo_path === null ? null : "/hq/farmers/{$farmer->id}/photo?".substr(md5($farmer->photo_path), 0, 8),
            'asked' => count($farmer->answers) === count(Purpose::cases()),
        ];
    }

    /** @return list<array{id: string, name: string, level: string}> */
    private function starts(User $me): array
    {
        return Area::whereIn('path', $this->access->where($me, 'farmers.write'))->whereNull('closed_at')->orderByRaw('length(path)')->get()
            ->map(fn (Area $area) => ['id' => $area->id, 'name' => $area->name, 'level' => $area->level])->values()->all();
    }

    /** @param list<string> $paths */
    private function mayIn(string $path, array $paths): bool
    {
        return array_filter($paths, fn (string $one) => str_starts_with($path, $one)) !== [];
    }

    private function mustSee(User $me, Farmer $farmer): void
    {
        abort_unless($this->mayIn($farmer->area_path, $this->access->where($me, 'farmers.see')), 404);
    }

    private function mayWrite(User $me, Farmer $farmer): bool
    {
        return $this->mayIn($farmer->area_path, $this->access->where($me, 'farmers.write'));
    }

    private function mustWrite(User $me, Farmer $farmer): void
    {
        $this->mustSee($me, $farmer);
        abort_unless($this->mayWrite($me, $farmer) && $farmer->merged_into === null, 403);
    }
}
