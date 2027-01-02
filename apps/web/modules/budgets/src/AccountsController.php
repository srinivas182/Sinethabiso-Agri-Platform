<?php

namespace Modules\Budgets;

use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The four pots, the bank, income, and the months. */
class AccountsController
{
    use Tries;

    public function __construct(private readonly Access $access, private readonly Book $book, private readonly Bank $bank) {}

    /** @return array{manage: bool, approve: bool} */
    private function can(Request $request): array
    {
        return ['manage' => $this->access->may($request->user(), 'accounts.manage'), 'approve' => $this->access->may($request->user(), 'payments.approve')];
    }

    public function index(Request $request): Response
    {
        $sums = $this->book->balances();
        $accounts = BankAccount::all()->keyBy('pot');
        $open = DB::table('bank_lines')->where('state', 'open')->groupBy('account_id')->selectRaw('account_id, count(*) AS n')->pluck('n', 'account_id');

        return Inertia::render('accounts/Pots', [
            'pots' => array_map(function (string $pot, string $name) use ($sums, $accounts, $open): array {
                $account = $accounts[$pot] ?? null;
                $of = fn (string $one): int => $sums["{$pot}.{$one}"] ?? 0;

                return ['key' => $pot, 'name' => $name, 'bank' => $of('bank'), 'owed' => -$of('owed'), 'due' => $of('due'), 'putback' => $of('putback'), 'account' => $account === null ? null : ['id' => $account->id, 'name' => $account->name, 'last' => $account->last, 'balance' => $account->balance, 'on' => $account->balance_on?->toDateString(), 'open' => (int) ($open[$account->id] ?? 0)]];
            }, array_keys(Pots::ALL), Pots::ALL),
            'moves' => Move::query()->orderByRaw("CASE WHEN state = 'asks' THEN 0 ELSE 1 END")->orderByDesc('created_at')->limit(10)->get()->map(fn (Move $one): array => ['id' => $one->id, 'from' => $one->from_pot, 'to' => $one->to_pot, 'cents' => $one->cents, 'reason' => $one->reason, 'state' => $one->state, 'by' => $one->by_name, 'agreed' => $one->agreed_by, 'done' => $one->out_on !== null && $one->in_on !== null, 'mine' => $one->by_id === $request->user()->id]),
            'can' => $this->can($request),
        ]);
    }

    public function move(Request $request, Moves $moves): RedirectResponse
    {
        $data = $request->validate(Answers::rules('move'), Answers::SAY);
        $this->try(fn () => $moves->ask($request->user(), [...$data, 'cents' => (int) $data['cents']]));

        return back()->with('notice', 'Another person looks at it now');
    }

    public function decideMove(Request $request, Moves $moves, Move $move): RedirectResponse
    {
        $data = $request->validate([...Answers::rules('decide'), 'code' => 'required_if:yes,true|nullable|string|max:20'], Answers::SAY);
        $done = $this->try(fn () => $moves->decide($request->user(), $move, (bool) $data['yes'], (string) ($data['code'] ?? ''), $data['why'] ?? null));

        return back()->with('notice', ! $done ? 'Your yes is written down. One more person is needed' : ($data['yes'] ? 'Agreed. Now send it at the bank' : 'The answer is no'));
    }

    public function bank(Request $request): Response
    {
        $accounts = BankAccount::query()->orderByRaw("array_position(ARRAY['farmers','income','costs','duties'], pot::text)")->get();
        $account = $accounts->firstWhere('id', $request->query('account')) ?? $accounts->firstWhere('id', DB::table('bank_lines')->where('state', 'open')->orderBy('day')->value('account_id')) ?? $accounts->first();
        $open = DB::table('bank_lines')->where('state', 'open')->groupBy('account_id')->selectRaw('account_id, count(*) AS n')->pluck('n', 'account_id');
        $done = $request->query('show') === 'done';
        $page = $account === null ? null : DB::table('bank_lines')->where('account_id', $account->id)->where('state', $done ? 'done' : 'open')
            // What is wrong comes first, and then the oldest.
            ->when(! $done, fn ($query) => $query->orderBy('day')->orderBy('id'), fn ($query) => $query->orderByDesc('day')->orderByDesc('id'))->cursorPaginate(20)->withQueryString();
        $lines = $page === null ? [] : array_values($page->items());
        $ideas = $account === null || $done ? [] : $this->bank->ideas($account, new Collection($lines));

        return Inertia::render('accounts/Bank', [
            'accounts' => $accounts->map(fn (BankAccount $one): array => ['id' => $one->id, 'name' => $one->name, 'pot' => $one->pot, 'last' => $one->last, 'balance' => $one->balance, 'on' => $one->balance_on?->toDateString(), 'open' => (int) ($open[$one->id] ?? 0)]),
            'account' => $account?->id, 'free' => array_values(array_diff(array_keys(Pots::ALL), $accounts->pluck('pot')->all())), 'show' => $done ? 'done' : 'open',
            'lines' => array_map(fn (object $one): array => ['id' => $one->id, 'day' => $one->day, 'cents' => (int) $one->cents, 'text' => $one->text, 'why' => $one->why, 'note' => $one->note, 'about' => $one->about, 'by' => $one->by_name, 'ideas' => $ideas[$one->id] ?? []], $lines),
            'next' => $page?->nextPageUrl(), 'before' => $page?->previousPageUrl(), 'putback' => $account?->pot === Pots::FARMERS ? $this->book->balances()['farmers.putback'] ?? 0 : 0,
            'files' => $account === null ? [] : BankFile::where('account_id', $account->id)->orderByDesc('created_at')->limit(5)->get()->map(fn (BankFile $one): array => $one->toPage()), 'can' => $this->can($request),
        ]);
    }

    public function addAccount(Request $request): RedirectResponse
    {
        $data = $request->validate(Answers::rules('account'), Answers::SAY);
        $one = $this->try(fn () => $this->bank->addAccount($request->user(), $data));

        return redirect("/hq/accounts/bank?account={$one->id}")->with('notice', 'The account is here. Now bring a statement');
    }

    public function bring(Request $request, BankAccount $account): RedirectResponse
    {
        $request->validate(Answers::rules('file'), Answers::SAY);
        $this->try(fn () => $this->bank->bring($request->user(), $account, $request->file('file')));

        return redirect("/hq/accounts/bank?account={$account->id}")->with('notice', 'We read it now');
    }

    public function line(Request $request, string $line, string $do): RedirectResponse
    {
        $me = $request->user();
        $this->try(function () use ($request, $me, $line, $do): void {
            match ($do) {
                'match' => (function () use ($request, $me, $line): void {
                    $data = $request->validate(Answers::rules('match'), Answers::SAY);
                    $this->bank->match($me, $line, $data['about'], $data['id']);
                })(),
                'fee' => $this->bank->fee($me, $line),
                'putback' => $this->bank->putBack($me, $line),
                'income' => $this->bank->income($me, $line, $request->validate(Answers::rules('income'), Answers::SAY)),
                'loosen' => $this->bank->loosen($me, $line),
                'note' => $this->bank->note($me, $line, $request->validate(Answers::rules('note'), Answers::SAY)['note']),
                default => abort(404),
            };
        });

        return back()->with('notice', $do === 'loosen' ? 'It is open again' : 'Done');
    }

    public function income(Request $request): Response
    {
        $page = Income::query()->with('area')->where('state', '!=', 'gone')->orderByDesc('day')->orderByDesc('id')->cursorPaginate(30);

        return Inertia::render('accounts/Income', [
            'incomes' => collect($page->items())->map(fn (Income $one): array => $one->toPage()), 'next' => $page->nextPageUrl(), 'before' => $page->previousPageUrl(), 'due' => (int) Income::where('state', 'open')->sum('cents'), 'year' => -($this->year()['income.sales'] ?? 0),
            'areas' => Area::query()->whereIn('level', ['nation', 'province', 'region'])->whereNull('closed_at')->orderBy('path')->limit(300)->get()->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name]), 'today' => today()->toDateString(), 'can' => $this->can($request),
        ]);
    }

    /** @return array<string, int> */
    private function year(): array
    {
        return array_map(intval(...), DB::table('book_sums')->where('month', '>', today()->subYear()->toDateString())->groupBy('account')->selectRaw('account, sum(cents)::bigint AS cents')->pluck('cents', 'account')->all());
    }

    public function addIncome(Request $request, Incomes $incomes): RedirectResponse
    {
        $data = $request->validate([...Answers::rules('income'), ...Answers::rules('sum')], Answers::SAY);
        $this->try(fn () => $incomes->write($request->user(), Area::findOrFail($data['area']), [...$data, 'cents' => (int) $data['cents']]));

        return back()->with('notice', 'Written down. It waits for the bank');
    }

    public function dropIncome(Request $request, Incomes $incomes, Income $income): RedirectResponse
    {
        $why = $request->validate(Answers::rules('why'), Answers::SAY)['why'];
        $this->try(fn () => $incomes->takeBack($request->user(), $income, $why));

        return back()->with('notice', 'Taken back');
    }

    public function receipt(Income $income): Response
    {
        return Inertia::render('accounts/Receipt', ['income' => $income->load('area')->toPage()]);
    }

    public function months(Request $request, Months $months): Response
    {
        $closed = DB::table('closed_months')->orderByDesc('month')->limit(24)->get()->keyBy('month');
        $first = DB::table('book_sums')->min('month') ?? today()->startOfMonth()->toDateString();
        $all = [];
        for ($month = today()->startOfMonth(); $month->toDateString() >= $first && count($all) < 24; $month = $month->copy()->subMonth()) {
            $row = $closed[$month->toDateString()] ?? null;
            $all[] = ['month' => $month->toDateString(), 'state' => $row->state ?? ($month->isSameMonth(today()) ? 'now' : 'open'), 'asked' => $row?->asked_by, 'mine' => $row?->asked_by_id === $request->user()->id, 'closed' => $row?->closed_by, 'open' => null];
        }
        // Only the oldest one can be closed next, so only there the page looks what is missing.
        $next = collect($all)->where('state', 'open')->keys()->last();
        if ($next !== null) {
            $all[$next]['open'] = $months->open(Carbon::parse($all[$next]['month']));
        }

        return Inertia::render('accounts/Months', ['months' => $all, 'can' => $this->can($request)]);
    }

    public function askMonth(Request $request, Months $months): RedirectResponse
    {
        $month = Carbon::parse($request->validate(Answers::rules('month'), Answers::SAY)['month']);
        $this->try(fn () => $months->ask($request->user(), $month));

        return back()->with('notice', 'Another person closes it now');
    }

    public function decideMonth(Request $request, Months $months): RedirectResponse
    {
        $data = $request->validate([...Answers::rules('month'), ...Answers::rules('decide')], Answers::SAY);
        $this->try(fn () => $months->decide($request->user(), Carbon::parse($data['month'])->startOfMonth(), (bool) $data['yes'], $data['why'] ?? null));

        return back()->with('notice', $data['yes'] ? 'The month is closed' : 'The month stays open');
    }

    /** Two lines for each booking, debit and credit, like every accountant knows it. */
    public function export(Request $request): StreamedResponse
    {
        $month = Carbon::parse($request->validate(Answers::rules('month'), Answers::SAY)['month'])->startOfMonth();

        return response()->streamDownload(function () use ($month): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Booking', 'Account', 'Account name', 'Debit', 'Credit', 'Kind', 'Area', 'Words', 'Written by'], escape: '');
            $areas = [];
            foreach (DB::table('bookings')->whereBetween('day', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])->orderBy('id')->lazyById(1000, 'id') as $one) {
                $areas[$one->area_id] ??= Area::whereKey($one->area_id)->value('name');
                $rand = number_format($one->cents / 100, 2, '.', '');
                // Words that start like a sum must not count in a spreadsheet.
                $words = (string) preg_replace('/^[=+\-@\t\r]+/', '', $one->text);
                foreach ([[$one->debit, $rand, ''], [$one->credit, '', $rand]] as [$account, $debit, $credit]) {
                    fputcsv($out, [$one->day, $one->id, Pots::ACCOUNTS[$account][0], Pots::ACCOUNTS[$account][1], $debit, $credit, $one->kind, $areas[$one->area_id], $words, $one->by_name], escape: '');
                }
            }
            fclose($out);
        }, 'tshala-accounts-'.$month->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
