<?php

namespace Modules\Approvals;

use App\Models\User;
use App\Platform\Field\SaysNo;
use App\Platform\Field\YesParts;
use App\Platform\History\HistoryEntry;
use App\Platform\People\StandIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Everything that waits for the yes of one person, on one page. */
class YesController
{
    private const MOST = 20;

    private const DECIDED = ['cost.agreed', 'cost.refused', 'budget.agreed', 'budget.refused', 'move.agreed', 'move.refused', 'month.closed', 'month.kept', 'price.agreed', 'price.refused', 'pay-run.agreed', 'pay-run.back', 'pay-way.agreed', 'pay-way.refused',
        'message.agreed', 'message.refused', 'weight.corrected', 'weight.kept', 'stand-in.agreed', 'stand-in.refused', 'rules.changed', 'rules.kept', 'yes.first'];

    public function __construct(private readonly YesParts $parts) {}

    public function index(Request $request): Response
    {
        $me = $request->user();
        $counts = array_filter(array_map(fn ($one): int => $one->count($me), $this->parts->on()));
        $kind = isset($counts[$request->query('kind')]) ? (string) $request->query('kind') : null;
        $all = [];
        foreach ($this->parts->on() as $key => $one) {
            if (isset($counts[$key]) && ($kind === null || $kind === $key)) {
                $all = [...$all, ...array_map(fn (array $row): array => [...$row, 'kind' => $key], $one->waiting($me, self::MOST))];
            }
        }
        usort($all, fn (array $one, array $other): int => $one['at'] <=> $other['at']);

        return Inertia::render('approvals/Yes', [
            'items' => array_slice($all, 0, $kind === null ? 30 : self::MOST), 'counts' => (object) $counts, 'kind' => $kind, 'names' => array_column($this->parts->names(), 'name', 'kind'),
            'questions' => Point::query()->where('to_id', $me->id)->where('state', 'asked')->orderBy('due_on')->limit(20)->get()->map(fn (Point $one): array => $one->toPage()),
            'for' => StandIn::query()->where('person_id', $me->id)->where('state', 'agreed')->where('from_on', '<=', today()->toDateString())->where('to_on', '>=', today()->toDateString())->get()->map(fn (StandIn $one): array => $one->toPage()),
            'done' => HistoryEntry::query()->where('actor_id', $me->id)->where('happened_at', '>', now()->subDays(30))->whereIn('action', self::DECIDED)->orderByDesc('happened_at')->limit(10)->get()
                ->map(fn (HistoryEntry $one): array => ['id' => $one->id, 'at' => $one->happened_at->toIso8601String(), 'action' => $one->action, 'subject' => $one->subject_name, 'reason' => $one->reason]),
        ]);
    }

    public function decide(Request $request, string $kind, string $id): RedirectResponse
    {
        $data = $request->validate(Answers::DECIDE, Answers::SAY);
        $part = $this->parts->find($kind) ?? abort(404);
        try {
            $notice = $part->decide($request->user(), $id, (bool) $data['yes'], $data['code'] ?? null, $data['why'] ?? null);
        } catch (SaysNo $no) {
            throw ValidationException::withMessages(['work' => $no->getMessage()]);
        } finally {
            $this->parts->changed($request->user());
        }

        return back()->with('notice', $notice);
    }

    public function away(Request $request, StandIns $stand): Response
    {
        $me = $request->user();

        return Inertia::render('approvals/Away', [
            'people' => $stand->candidates($me), 'today' => today()->toDateString(), 'last' => today()->addDays(StandIns::DAYS)->toDateString(), 'passes' => $stand->passes($me) !== [],
            'mine' => StandIn::query()->where('away_id', $me->id)->where('to_on', '>=', today()->subDays(60)->toDateString())->orderByDesc('created_at')->limit(5)->get()->map(fn (StandIn $one): array => $one->toPage()),
            'others' => StandIn::query()->where('person_id', $me->id)->whereIn('state', ['asks', 'agreed'])->where('to_on', '>=', today()->toDateString())->orderBy('from_on')->get()->map(fn (StandIn $one): array => $one->toPage()),
        ]);
    }

    public function setAway(Request $request, StandIns $stand): RedirectResponse
    {
        $data = $request->validate(['person' => 'required|uuid', 'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']], Answers::SAY);
        $one = $this->try(fn () => $stand->ask($request->user(), User::findOrFail($data['person']), Carbon::parse($data['from']), Carbon::parse($data['to'])));

        return back()->with('notice', $one->state === 'agreed' ? "{$one->person_name} says yes while you are away" : 'It is about money. Another person agrees to it first');
    }

    public function endAway(Request $request, StandIn $stand, StandIns $all): RedirectResponse
    {
        abort_unless($request->user()->id === $stand->away_id || $request->user()->id === $stand->person_id, 404);
        $this->try(fn () => $all->end($request->user(), $stand));

        return back()->with('notice', 'It is over');
    }

    public function rules(Request $request, Rules $rules): Response
    {
        $open = RuleChange::query()->where('state', 'asks')->first();

        return Inertia::render('approvals/Rules', [
            'now' => $rules->now(), 'who' => $this->parts->names(), 'can' => $rules->may($request->user()),
            'open' => $open === null ? null : ['words' => Rules::words($open), 'reason' => $open->reason, 'by' => $open->by_name],
        ]);
    }

    public function setRules(Request $request, Rules $rules): RedirectResponse
    {
        abort_unless($rules->may($request->user()), 403);
        $data = $request->validate(Answers::RULES, Answers::SAY);
        $this->try(fn () => $rules->ask($request->user(), ['alone' => (int) $data['alone'], 'big' => (int) $data['big'], 'twice' => $data['twice'] === null ? null : (int) $data['twice'], 'hours' => (int) $data['hours']], $data['reason']));

        return back()->with('notice', 'Sent. The rules change when another person says yes');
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
            throw ValidationException::withMessages(['work' => $wrong->getMessage()]);
        }
    }
}
