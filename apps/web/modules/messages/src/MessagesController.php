<?php

namespace Modules\Messages;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;

class MessagesController
{
    public function __construct(private readonly Messages $messages, private readonly Access $access, private readonly Hours $hours) {}

    public function index(Request $request): Response
    {
        $me = $request->user();
        $paths = $this->access->where($me, 'messages.write');
        $list = Message::query()->where(fn ($query) => Area::below($query, $paths, 'messages.area_path'))->with('area')->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate(20);
        $replies = $this->access->may($me, 'farmers.see') ? $this->open($me) : [];

        return Inertia::render('messages/Index', [
            'messages' => array_map(fn (Message $one) => [...$one->toPage(), 'check' => $this->messages->mayCheck($me, $one)], $list->items()), 'next' => $list->nextPageUrl(),
            'replies' => $replies, 'used' => $this->messages->used(), 'limit' => $this->messages->limit(), 'topics' => $this->names(), ...$this->service(),
            'can' => ['setup' => $this->access->may($me, 'messages.manage') || $this->access->may($me, 'integrations.manage')],
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function open(User $me): array
    {
        $rows = DB::table('message_replies')->whereNull('done_at')->where(function ($query) use ($me): void {
            $query->whereRaw('false');
            foreach ($this->access->where($me, 'farmers.see') as $path) {
                $query->orWhere('area_path', 'like', $path.'%');
            }
        })->orderBy('created_at')->limit(30)->get();
        $farmers = Farmer::query()->whereIn('id', $rows->pluck('farmer_id'))->get(['id', 'name', 'phone', 'face'])->keyBy('id');

        return $rows->map(fn (object $one): array => ['id' => $one->id, 'words' => $one->words, 'at' => Carbon::parse($one->created_at)->toIso8601String(), 'farmer' => ($farmers[$one->farmer_id] ?? null)?->only(['id', 'name', 'phone', 'face'])])->values()->all();
    }

    public function create(Request $request): Response
    {
        $paths = $this->access->where($request->user(), 'messages.write');
        usort($paths, fn (string $one, string $other): int => strlen($one) <=> strlen($other));
        $top = Area::where('path', $paths[0] ?? '')->firstOrFail();
        $area = Str::isUuid($request->query('area')) ? Area::find((string) $request->query('area')) : null;
        $area = $area !== null && $this->access->may($request->user(), 'messages.write', $area) ? $area : $top;

        return Inertia::render('messages/New', [
            'area' => $this->small($area), 'above' => array_values($area->line()->filter(fn (Area $one) => $one->id !== $area->id && $this->access->may($request->user(), 'messages.write', $one))->map($this->small(...))->all()),
            'below' => $area->level === 'ward' ? [] : Area::where('parent_id', $area->id)->whereNull('closed_at')->orderByRaw('length(name), name')->limit(300)->get()->map($this->small(...)),
            'kinds' => Farmer::FARMS, 'topics' => $this->messages->topics(), 'languages' => Languages::NAMES, 'frame' => $this->messages->whole('{words}', 'en'), 'most' => Sms::MOST, 'alone' => Messages::ALONE, ...$this->service(),
        ]);
    }

    /** How many, in which languages, and what it costs. Asked while somebody writes. */
    public function look(Request $request): JsonResponse
    {
        [$area, $data] = $this->read($request, strict: false);
        $count = $this->messages->count($area, $data['farms']);
        $texts = array_filter(array_map(Sms::clean(...), $data['texts']), fn (string $one): bool => $one !== '');
        $sizes = [];
        foreach ($texts as $language => $words) {
            $whole = $this->messages->whole($words, $language);
            $sizes[$language] = ['whole' => $whole, 'parts' => Sms::parts($whole), 'dear' => Sms::dear($whole)];
        }
        $parts = isset($texts['en']) ? $this->messages->partsOf($texts, $count['languages']) : 0;

        return response()->json([
            ...$count, 'languages' => (object) $count['languages'], 'texts' => (object) $sizes, 'parts' => $parts, 'left' => max(0, $this->messages->limit() - $this->messages->used()), 'price' => $this->messages->price(),
            'two' => $data['urgent'] || $count['people'] > Messages::ALONE, 'goes' => ($data['urgent'] ? ($data['at'] ?? now()) : $this->hours->next($data['at'] ?? now()))->toIso8601String(), 'openNow' => $this->hours->open(now()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$area, $data] = $this->read($request, strict: true);
        $message = $this->try(fn () => $this->messages->write($request->user(), $area, $data));

        return redirect("/hq/messages/{$message->id}")->with('notice', $message->state === 'asks' ? 'Now a second person looks at it' : 'The message is on its way');
    }

    public function show(Request $request, Message $message): Response
    {
        $me = $this->mine($request->user(), $message);

        return Inertia::render('messages/Show', [
            'message' => $message->toPage(), 'whole' => array_map(fn (string $words, string $language) => ['language' => Languages::NAMES[$language] ?? $language, 'words' => $this->messages->whole($words, $language)], $message->texts, array_keys($message->texts)),
            'topics' => $this->names(), 'can' => [
                'check' => $this->messages->mayCheck($me, $message), 'stop' => in_array($message->state, ['asks', 'ready', 'sending'], true), 'goOn' => $message->state === 'stopped' && ($message->counts['broken'] ?? 0) === 1,
            ],
        ]);
    }

    public function check(Request $request, Message $message): RedirectResponse
    {
        $me = $this->mine($request->user(), $message);
        $data = $request->validate(['yes' => 'required|boolean', 'why' => 'nullable|string|max:200|required_if:yes,false'], ['why.*' => 'Write why not, in a few words.']);
        $this->try(fn () => $this->messages->check($me, $message, (bool) $data['yes'], $data['why'] ?? null));

        return back()->with('notice', $data['yes'] ? 'The message is on its way' : 'It does not go out');
    }

    public function stop(Request $request, Message $message): RedirectResponse
    {
        $me = $this->mine($request->user(), $message);
        $this->try(fn () => $this->messages->stop($me, $message));

        return back()->with('notice', 'The message is stopped');
    }

    public function goOn(Request $request, Message $message): RedirectResponse
    {
        $me = $this->mine($request->user(), $message);
        $this->try(fn () => $this->messages->goOn($me, $message));

        return back()->with('notice', 'It goes on');
    }

    public function answered(Request $request, string $reply): RedirectResponse
    {
        $row = DB::table('message_replies')->where('id', $reply)->first();
        $path = $row?->area_path;
        abort_unless($path !== null && array_filter($this->access->where($request->user(), 'farmers.see'), fn (string $one): bool => str_starts_with($path, $one)) !== [], 404);
        DB::table('message_replies')->where('id', $reply)->whereNull('done_at')->update(['done_by' => $request->user()->name, 'done_at' => now()]);

        return back()->with('notice', 'Done');
    }

    public function setup(Request $request, Settings $settings): Response
    {
        return Inertia::render('messages/Setup', [
            'limit' => $this->messages->limit(), 'price' => $this->messages->price(), 'used' => $this->messages->used(), 'training' => $settings->get('messages.training') === true, 'listens' => $settings->get('messages.listens'), ...$this->service(),
            'can' => ['setup' => $this->access->may($request->user(), 'messages.manage'), 'connect' => $this->access->may($request->user(), 'integrations.manage')],
        ]);
    }

    public function save(Request $request, Settings $settings, History $history): RedirectResponse
    {
        $data = $request->validate(['limit' => 'required|integer|between:0,10000000', 'price' => 'nullable|integer|between:1,10000', 'training' => 'required|boolean'], ['limit.*' => 'Write a number.', 'price.*' => 'Write the cents for one SMS, like 25.']);
        DB::transaction(function () use ($data, $settings, $history): void {
            $history->record('message.limit', 'settings', 'messages', 'Messages', ['SMS in a month' => $this->messages->limit()], ['SMS in a month' => (int) $data['limit']]);
            $settings->put('messages.limit', (int) $data['limit']);
            $settings->put('messages.price', $data['price'] === null ? null : (int) $data['price']);
            $settings->put('messages.training', (bool) $data['training']);
        });

        return back()->with('notice', 'Saved');
    }

    /** The service gets an address that nobody can guess. We keep only its fingerprint. */
    public function listen(Settings $settings, History $history): RedirectResponse
    {
        $post = $this->messages->post();
        if ($post === null) {
            throw ValidationException::withMessages(['listen' => 'Connect BulkSMS first.']);
        }
        $secret = Str::random(48);
        $old = $settings->get('messages.hook');
        // The service looks at the address while it saves it.
        $settings->put('messages.hook', hash('sha256', $secret));
        try {
            $post->listen(url("/hooks/sms/{$secret}"));
        } catch (CannotSend $problem) {
            $settings->put('messages.hook', $old);
            throw ValidationException::withMessages(['listen' => $problem->getMessage()]);
        }
        $settings->put('messages.listens', now()->toIso8601String());
        $history->record('message.listens', 'settings', 'messages', 'Messages');

        return back()->with('notice', 'Answers come in now');
    }

    /** @return array{Area, array{topic: string, farms: list<string>, texts: array<string, string>, urgent: bool, at: Carbon|null}} */
    private function read(Request $request, bool $strict): array
    {
        $data = $request->validate([
            'area' => 'required|uuid', 'topic' => [$strict ? 'required' : 'nullable', Rule::in(array_keys(Messages::TOPICS))], 'farms' => 'array', 'farms.*' => [Rule::in(Farmer::FARMS)],
            'texts' => 'array', 'texts.*' => 'nullable|string|max:600', 'urgent' => 'boolean', 'at' => 'nullable|date_format:Y-m-d\TH:i',
        ], ['topic.*' => 'Choose what it is about.', 'texts.*' => 'Write it shorter.', 'at.*' => 'Choose the day and the time again.', '*' => 'This is not complete.']);
        $area = Area::findOrFail($data['area']);
        abort_unless($area->closed_at === null && $this->access->may($request->user(), 'messages.write', $area), 404);
        $at = ($data['at'] ?? null) === null ? null : Carbon::createFromFormat('Y-m-d\TH:i', $data['at'], (string) config('tshala.zone'))?->utc();
        if ($strict && $at !== null && $at->lt(now()->subMinutes(5))) {
            throw ValidationException::withMessages(['at' => 'This time is over.']);
        }
        if ($at !== null && $at->gt(now()->addDays(60))) {
            throw ValidationException::withMessages(['at' => 'Choose a day in the next two months.']);
        }

        return [$area, [
            'topic' => $data['topic'] ?? 'other', 'farms' => array_values(array_unique($data['farms'] ?? [])), 'texts' => array_map('strval', array_intersect_key($data['texts'] ?? [], Languages::NAMES)), 'urgent' => (bool) ($data['urgent'] ?? false), 'at' => $at,
        ]];
    }

    private function mine(User $me, Message $message): User
    {
        $message->loadMissing('area');
        abort_unless($this->access->may($me, 'messages.write', $message->area), 404);

        return $me;
    }

    /** @return array{service: string|null, example: bool} */
    private function service(): array
    {
        $post = $this->messages->post();

        return ['service' => $post === null ? null : 'BulkSMS', 'example' => $post instanceof ExamplePost];
    }

    /** @return array<string, array{name: string, picture: string}> */
    private function names(): array
    {
        return array_map(fn (array $one): array => ['name' => $one[0], 'picture' => $one[1]], Messages::TOPICS);
    }

    /** @return array{id: string, name: string, level: string} */
    private function small(Area $area): array
    {
        return ['id' => $area->id, 'name' => $area->name, 'level' => $area->level];
    }

    /**
     * @template T
     *
     * @param  callable(): T  $do
     * @return T
     */
    private function try(callable $do): mixed
    {
        try {
            return $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages([$wrong->field => $wrong->getMessage()]);
        }
    }
}
