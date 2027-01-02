<?php

namespace Modules\Payments;

use App\Platform\Field\Produce;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The office of the money: lists, prices, questions and numbers. */
class MoneyController
{
    private const SUMS = 'coalesce(sum(owed), 0)::bigint AS owed, coalesce(sum(owed_farmers), 0)::bigint AS farmers, coalesce(sum(no_way), 0)::bigint AS no_way, coalesce(sum(no_price), 0)::bigint AS no_price, coalesce(sum(on_way), 0)::bigint AS on_way, coalesce(sum(month), 0)::bigint AS month, coalesce(sum(year), 0)::bigint AS year, coalesce(sum(failed_farmers), 0)::bigint AS failed, min(oldest) AS oldest';

    public function __construct(private readonly Runs $runs, private readonly Access $access) {}

    public function index(Request $request): Response
    {
        $me = $request->user();

        return Inertia::render('money/Index', [
            'sum' => $this->sum(Area::nation()), 'runs' => Run::query()->with('area')->where('state', '!=', 'gone')->orderByDesc('created_at')->limit(30)->get()->map(fn (Run $one): array => $one->toPage()),
            'areas' => $this->access->may($me, 'payments.prepare') ? Area::query()->whereIn('level', ['nation', 'province', 'region'])->whereNull('closed_at')->orderBy('path')->limit(400)->get()->sortBy(fn (Area $one): string => $one->path)->values()->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name, 'level' => $one->level]) : [],
            'asks' => DB::table('prices')->where('state', 'asks')->distinct()->count('product'), 'questions' => DB::table('payments')->whereNotNull('asked_at')->whereNull('answer')->count(),
            'service' => $this->runs->payer() !== null, 'example' => $this->runs->payer() instanceof ExamplePayer, 'today' => today()->toDateString(), 'can' => ['prepare' => $this->access->may($me, 'payments.prepare')],
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $data = $request->validate(Answers::rules('run'), Answers::SAY);
        $run = $this->try(fn () => $this->runs->start($request->user(), Area::findOrFail($data['area']), $data));

        return redirect("/hq/money/runs/{$run->id}");
    }

    public function run(Request $request, Run $run): Response
    {
        $me = $request->user();
        $filter = in_array($request->query('show'), ['look', 'failed', 'all'], true) ? $request->query('show') : null;
        $looks = $run->payments()->where('looks', '!=', '[]')->limit(1000)->get(['number', 'looks', 'made_on']);
        $filter ??= $run->state !== 'done' && $looks->isNotEmpty() ? 'look' : 'all';
        $query = $run->payments()->with(['farmer', 'area'])->orderBy('number');
        $filter === 'look' && $query->where('looks', '!=', '[]');
        $filter === 'failed' && $query->where('state', 'failed');
        $page = $query->cursorPaginate(30)->withQueryString();

        return Inertia::render('money/Run', [
            'run' => $run->load('area')->toPage(), 'counted' => $run->state === 'counting' ? DB::table('pay_run_wards')->where('run_id', $run->id)->whereNotNull('counted_at')->count() : $run->wards,
            'states' => (object) $run->payments()->groupBy('state')->selectRaw('state, count(*) AS n, sum(net)::bigint AS cents')->toBase()->get()->keyBy('state')->all(),
            'looks' => (object) $looks->flatMap(fn (Payment $one) => $one->looks)->countBy()->all(), 'show' => $filter,
            'payments' => collect($page->items())->map(fn (Payment $one): array => [...$one->toPage(), 'looks' => $one->looks, 'farmer' => ['name' => $one->farmer->name, 'number' => $one->farmer->number, 'face' => $one->farmer->face, 'ward' => $one->area->name], 'slips' => count($one->lines)]),
            'next' => $page->nextPageUrl(), 'before' => $page->previousPageUrl(),
            'can' => ['prepare' => $this->access->may($me, 'payments.prepare'), 'approve' => $this->access->may($me, 'payments.approve') && $run->made_by_id !== $me->id],
        ]);
    }

    public function ask(Request $request, Run $run): RedirectResponse
    {
        $this->try(fn () => $this->runs->ask($request->user(), $run));

        return back()->with('notice', 'The second person can look at it now');
    }

    public function agree(Request $request, Run $run): RedirectResponse
    {
        $code = $request->validate(Answers::rules('code'), Answers::SAY)['code'];
        $done = $this->try(fn () => $this->runs->agree($request->user(), $run, $code));

        return back()->with('notice', $done ? 'Agreed' : 'Your yes is written down. One more person is needed');
    }

    public function back(Request $request, Run $run): RedirectResponse
    {
        $why = $request->validate(Answers::rules('why'), Answers::SAY)['why'];
        $this->try(fn () => $this->runs->back($request->user(), $run, $why));

        return back()->with('notice', 'It is back with the finance manager');
    }

    public function drop(Request $request, Run $run): RedirectResponse
    {
        $this->try(fn () => $this->runs->drop($request->user(), $run));

        return redirect('/hq/money')->with('notice', 'The list is gone. Nobody was paid');
    }

    public function arrived(Request $request, Run $run): RedirectResponse
    {
        $this->try(fn () => $this->runs->arrived($request->user(), $run));

        return back()->with('notice', 'All are paid');
    }

    public function again(Run $run): RedirectResponse
    {
        $this->runs->again($run);

        return back()->with('notice', 'We try again');
    }

    public function file(Request $request, Run $run): StreamedResponse
    {
        $code = $request->validate(Answers::rules('code'), Answers::SAY)['code'];
        $lines = $this->try(fn () => $this->runs->file($request->user(), $run, $code));

        return response()->streamDownload(function () use ($lines): void {
            $out = fopen('php://output', 'w');
            foreach ($lines as $one) {
                fputcsv($out, $one, escape: '');
            }
            fclose($out);
        }, 'tshala-'.$run->created_at->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    public function takeOut(Request $request, Payment $payment): RedirectResponse
    {
        $why = $request->validate(Answers::rules('why'), Answers::SAY)['why'];
        $this->try(fn () => $this->runs->takeOut($request->user(), $payment, $why));

        return back()->with('notice', 'Taken out. It waits for the next time');
    }

    public function fail(Request $request, Payment $payment): RedirectResponse
    {
        $why = $request->validate(Answers::rules('fail'), Answers::SAY)['why'];
        $this->try(fn () => $this->runs->fail($request->user(), $payment, $why));
        $this->runs->finish($payment->run);

        return back()->with('notice', 'Written down. It is paid the next time');
    }

    public function slip(Payment $payment): Response
    {
        return Inertia::render('money/Slip', ['payment' => $payment->toPage(), 'farmer' => ['name' => $payment->farmer->name, 'number' => $payment->farmer->number, 'ward' => $payment->area->name], 'example' => $payment->run->example, 'agreed' => $payment->run->agreed_by]);
    }

    public function questions(Request $request): Response
    {
        return Inertia::render('money/Questions', [
            'questions' => Payment::query()->whereNotNull('asked_at')->whereNull('answer')->with(['farmer', 'area'])->orderBy('asked_at')->limit(100)->get()->map(fn (Payment $one): array => [...$one->toPage(), 'at' => $one->asked_at?->toDateString(), 'farmer' => ['name' => $one->farmer->name, 'number' => $one->farmer->number, 'face' => $one->farmer->face, 'ward' => $one->area->name, 'phone' => $one->farmer->phone]]),
            'can' => ['answer' => $this->access->may($request->user(), 'payments.prepare')],
        ]);
    }

    public function answer(Request $request, Payment $payment): RedirectResponse
    {
        $words = $request->validate(Answers::rules('answer'), Answers::SAY)['words'];
        $this->try(fn () => $this->runs->answer($request->user(), $payment, $words));

        return back()->with('notice', 'The farmer sees your answer');
    }

    public function prices(Request $request, Prices $prices, Produce $produce): Response
    {
        $me = $request->user();
        $asks = Price::query()->where('state', 'asks')->orderBy('grade')->get()->groupBy('product');
        $next = Price::query()->where('state', 'agreed')->where('from_on', '>', today()->toDateString())->orderBy('from_on')->get()->groupBy('product');
        $today = $prices->today();

        return Inertia::render('money/Prices', [
            'products' => collect($produce->all())->map(function (array $one) use ($asks, $next, $today, $me): array {
                $ask = $asks[$one['key']] ?? null;
                $new = ($next[$one['key']] ?? collect())->first();

                return ['key' => $one['key'], 'name' => $one['name']['en'], 'picture' => $one['picture'], 'unit' => $one['unit'], 'prices' => (object) ($today[$one['key']] ?? []),
                    'asks' => $ask === null ? null : ['cents' => $ask->pluck('cents', 'grade'), 'from' => $ask[0]->from_on->toDateString(), 'by' => $ask[0]->set_by, 'mine' => $ask[0]->set_by_id === $me->id],
                    'next' => $new === null ? null : ['from' => $new->from_on->toDateString(), 'cents' => $next[$one['key']]->where('from_on', $new->from_on)->pluck('cents', 'grade')]];
            })->sortBy(fn (array $one): array => [$one['asks'] === null ? 1 : 0, (array) $one['prices'] === [] ? 1 : 0, $one['name']])->values(),
            'tomorrow' => today()->addDay()->toDateString(), 'today' => today()->toDateString(), 'can' => ['write' => $this->access->may($me, 'payments.prepare') || $this->access->may($me, 'market.write'), 'agree' => $this->access->may($me, 'payments.approve')],
        ]);
    }

    public function setPrice(Request $request, Prices $prices): RedirectResponse
    {
        $data = $request->validate(Answers::rules('price'), Answers::SAY);
        $this->try(fn () => $prices->ask($request->user(), $data['product'], array_map(intval(...), $data['cents']), Carbon::parse($data['from'])));

        return back()->with('notice', 'Another person agrees to it now');
    }

    public function decidePrice(Request $request, Prices $prices): RedirectResponse
    {
        $data = $request->validate(['product' => 'required|string|max:60', ...Answers::rules('decide')], Answers::SAY);
        $this->try(fn () => $prices->decide($request->user(), $data['product'], (bool) $data['yes'], $data['why'] ?? null));
        PaymentsServiceProvider::recount();

        return back()->with('notice', $data['yes'] ? 'The price is agreed' : 'The old price stays');
    }

    public function numbers(Request $request): Response
    {
        $me = $request->user();
        $paths = array_values(array_unique([...$this->access->where($me, 'reports.see'), ...$this->access->where($me, 'payments.see')]));
        $area = $request->query('area') === null ? Area::query()->whereIn('path', $paths)->orderByRaw('length(path)')->first() : Area::findOrFail($request->query('area'));
        abort_if($area === null, 403);
        abort_unless(collect($paths)->contains(fn (string $path): bool => $area->isIn($path)), 404);
        $line = $area->line()->filter(fn (Area $one): bool => collect($paths)->contains(fn (string $path): bool => $one->isIn($path)));

        return Inertia::render('money/Numbers', [
            'area' => ['id' => $area->id, 'name' => $area->name, 'level' => $area->level], 'line' => $line->values()->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name]), 'sum' => $this->sum($area), 'late' => today()->subDays(Warnings::LATE)->toDateString(),
            'below' => DB::select('SELECT c.id, c.name, '.self::SUMS.' FROM areas c JOIN ward_money m ON m.area_path ~>=~ c.path AND m.area_path ~<~ (rtrim(c.path, \'/\') || \'0\') WHERE c.parent_id = ? GROUP BY c.id, c.name ORDER BY sum(owed) DESC, c.name LIMIT 500', [$area->id]),
        ]);
    }

    private function sum(Area $area): object
    {
        return DB::selectOne('SELECT '.self::SUMS.' FROM ward_money WHERE area_path LIKE ?', [$area->path.'%']);
    }

    private function try(Closure $do): mixed
    {
        try {
            return $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['work' => $wrong->getMessage()]);
        }
    }
}
