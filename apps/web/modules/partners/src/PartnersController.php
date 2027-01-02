<?php

namespace Modules\Partners;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Market\Buyer;
use Modules\Market\Moved;

/** The page behind "Systems of partners" on the Integrations page. */
class PartnersController
{
    private const SAY = ['name.*' => 'Write a name.', 'may.*' => 'Choose at least one thing.', 'buyer.*' => 'Choose a buyer.', 'minute.*' => 'Between 10 and 1000.', 'url.*' => 'Write an address that starts with https://', 'steps.*' => 'Choose at least one step.'];

    public function __construct(private readonly Partners $partners) {}

    public function index(): Response
    {
        return Inertia::render('partners/Index', [
            'partners' => Partner::query()->with(['buyer', 'hook'])->orderBy('name')->orderBy('id')->limit(300)->get()->map(fn (Partner $one): array => $this->row($one)),
            'buyers' => Buyer::query()->where('state', 'open')->orderBy('name')->limit(1000)->get(['id', 'name']), 'rights' => $this->may(),
        ]);
    }

    public function show(Request $request, Partner $partner): Response
    {
        $partner->load(['buyer', 'hook']);
        $days = DB::table('partner_calls')->where('partner_id', $partner->id)->where('created_at', '>=', today()->subDays(13))->groupByRaw('created_at::date')->selectRaw('created_at::date AS day, count(*) AS n, count(*) FILTER (WHERE status >= 400) AS bad')->get()->keyBy('day');

        return Inertia::render('partners/Show', [
            'partner' => [...$this->row($partner), 'made' => $partner->made_by, 'keyAt' => $partner->key_at->toIso8601String()], 'rights' => $this->may(), 'steps' => Moved::STEPS, 'fresh' => $request->session()->get('partner-key'), 'secret' => $request->session()->get('partner-secret'),
            'hook' => $partner->hook === null ? null : ['url' => $partner->hook->url, 'steps' => $partner->hook->steps, 'fails' => $partner->hook->fails, 'off' => $partner->hook->off_at !== null],
            'days' => array_map(fn (int $back): array => ['day' => $day = today()->subDays($back)->toDateString(), 'n' => (int) ($days[$day]->n ?? 0), 'bad' => (int) ($days[$day]->bad ?? 0)], range(13, 0)),
            'calls' => DB::table('partner_calls')->where('partner_id', $partner->id)->orderByDesc('created_at')->limit(30)->get(['id', 'method', 'path', 'status', 'ms', 'said', 'created_at'])->map(fn (object $one): array => [...(array) $one, 'created_at' => Carbon::parse($one->created_at)->toIso8601String()]),
            'sends' => $partner->hook === null ? [] : Send::query()->where('hook_id', $partner->hook->id)->orderByDesc('created_at')->limit(20)->get()->map(fn (Send $one): array => ['id' => $one->id, 'step' => $one->step, 'about' => $one->about, 'tries' => $one->tries, 'state' => $one->done_at !== null ? 'done' : ($one->next_at !== null ? 'waits' : 'gone'), 'answer' => $one->answer, 'at' => $one->created_at->toIso8601String()]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'buyer' => 'nullable|uuid|exists:buyers,id', 'may' => 'required|array|min:1', 'may.*' => [Rule::in(array_keys(Partner::MAY))], 'minute' => 'required|integer|between:10,1000'], self::SAY);
        [$partner, $key] = $this->try(fn () => $this->partners->add($request->user(), ['name' => $data['name'], 'buyer' => $data['buyer'] ?? null, 'may' => array_values($data['may']), 'minute' => (int) $data['minute']]));

        return redirect("/hq/integrations/partners/{$partner->id}")->with('partner-key', $key);
    }

    public function key(Request $request, Partner $partner): RedirectResponse
    {
        return back()->with('partner-key', $this->partners->change($request->user(), $partner));
    }

    public function stop(Request $request, Partner $partner): RedirectResponse
    {
        $stop = (bool) $request->validate(['stop' => 'required|boolean'])['stop'];
        $this->partners->stop($request->user(), $partner, $stop);

        return back()->with('notice', $stop ? 'This key does not work any more' : 'The key works again');
    }

    public function hook(Request $request, Partner $partner): RedirectResponse
    {
        $data = $request->validate(['url' => 'required|string|max:300', 'steps' => 'required|array|min:1', 'steps.*' => [Rule::in(Moved::STEPS)]], self::SAY);
        $secret = $this->try(fn () => $this->partners->hook($request->user(), $partner, $data['url'], array_values($data['steps'])));

        return back()->with('partner-secret', $secret)->with('notice', 'From now on we tell them');
    }

    public function dropHook(Request $request, Partner $partner): RedirectResponse
    {
        $this->partners->dropHook($request->user(), $partner);

        return back()->with('notice', 'We do not tell them any more');
    }

    public function again(Partner $partner, Send $send, Outbox $outbox): RedirectResponse
    {
        abort_unless($partner->hook?->id === $send->hook_id, 404);
        $outbox->again($send);

        return back()->with('notice', 'Sent again');
    }

    private function try(\Closure $do): mixed
    {
        try {
            return $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['work' => $wrong->getMessage()]);
        }
    }

    /** @return array<string, array{name: string, text: string, buyer: bool}> */
    private function may(): array
    {
        return array_map(fn (array $one): array => ['name' => $one[0], 'text' => $one[1], 'buyer' => $one[2]], Partner::MAY);
    }

    /** @return array<string, mixed> */
    private function row(Partner $one): array
    {
        return ['id' => $one->id, 'name' => $one->name, 'buyer' => $one->buyer?->name, 'may' => $one->may, 'end' => $one->key_end, 'minute' => $one->a_minute, 'stopped' => $one->stopped_at !== null, 'last' => $one->last_at?->toIso8601String(), 'hookOff' => $one->hook?->off_at !== null];
    }
}
