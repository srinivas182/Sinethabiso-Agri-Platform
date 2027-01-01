<?php

namespace Modules\Visits;

use App\Models\User;
use App\Platform\Field\WardParts;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use App\Platform\People\Roles;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Farmers\Farmer;

/** Visits and jobs: the rules, for the website and for the phones. */
class Rounds
{
    /** After so many days a farm is on the list again. */
    public const EVERY = 30;

    public function __construct(private readonly History $history, private readonly Access $access, private readonly WardParts $parts, private readonly Roles $roles) {}

    /** @return array<string, mixed> */
    public static function visitRules(): array
    {
        return [
            'state' => ['required', Rule::in(Visit::STATES)], 'about' => 'present|array|max:6', 'about.*' => [Rule::in(Visit::ABOUT)],
            'note' => 'nullable|string|max:300|required_if:state,help', 'next' => 'nullable|date_format:Y-m-d', 'card' => 'nullable|boolean',
        ];
    }

    /** @return array<string, mixed> */
    public static function taskRules(): array
    {
        return [
            'kind' => ['required', Rule::in(Task::KINDS)], 'words' => 'nullable|string|max:200|required_if:kind,other,repair,bring,question', 'for' => 'required|uuid',
            'farmer' => 'nullable|uuid|required_if:kind,visit,call,bring', 'due' => 'required|date_format:Y-m-d|after_or_equal:today',
        ];
    }

    public const SAY = [
        'state.*' => 'Choose how the farm is.', 'note.required_if' => 'Write what is wrong, in a few words.', 'note.max' => 'Write it shorter.', 'next.*' => 'Choose the day again.',
        'kind.*' => 'Choose what should be done.', 'words.required_if' => 'Write what should be done.', 'words.max' => 'Write it shorter.', 'for.*' => 'Choose who does it.',
        'farmer.*' => 'Choose the farmer.', 'due.after_or_equal' => 'This day is over.', 'due.*' => 'Choose a day.', 'answer.max' => 'Write it shorter.', '*' => 'This is not complete.',
    ];

    /**
     * @param  array{state: string, about: list<string>, note?: string|null, next?: string|null, card?: bool|null}  $data
     * @param  string|null  $id  from a phone that had no network
     */
    public function visit(User $by, Farmer $farmer, array $data, Carbon $at, ?string $id = null): Visit
    {
        // A phone writes the day where it is, and the clock here is a little different.
        if ($at->isAfter(now()->addDay())) {
            throw new Wrong('This day is not here yet. Look at the clock of the phone.');
        }
        $day = $at->toDateString();
        $next = isset($data['next']) && $data['next'] > $day ? $data['next'] : null;

        return DB::transaction(function () use ($by, $farmer, $data, $at, $id, $day, $next): Visit {
            $visit = new Visit([
                'visited_on' => $day, 'farmer_id' => $farmer->id, 'area_id' => $farmer->area_id, 'area_path' => $farmer->area_path, 'state' => $data['state'], 'about' => array_values(array_unique($data['about'])),
                'note' => $data['note'] ?? null, 'next_on' => $next, 'card' => (bool) ($data['card'] ?? false), 'by_id' => $by->id, 'by_name' => $by->name, 'visited_at' => $at,
            ]);
            $visit->id = $id ?? (string) str()->uuid7();
            try {
                DB::transaction(fn () => $visit->save());
            } catch (UniqueConstraintViolationException) {
                throw new Wrong('This visit was sent before.');
            }
            // An old visit that arrives late never hides a newer one.
            DB::statement(<<<'SQL'
                INSERT INTO farmer_rounds (farmer_id, last_on, last_state, last_by, next_on) VALUES (?, ?, ?, ?, ?)
                ON CONFLICT (farmer_id) DO UPDATE SET last_on = excluded.last_on, last_state = excluded.last_state, last_by = excluded.last_by, next_on = excluded.next_on
                WHERE farmer_rounds.last_on <= excluded.last_on
            SQL, [$farmer->id, $day, $visit->state, $by->name, $next]);
            // Somebody was asked to go there, and went.
            Task::query()->open()->where('farmer_id', $farmer->id)->where('for_id', $by->id)->where('kind', 'visit')->get()->each(fn (Task $task) => $this->finish($by, $task, $visit->note));
            $this->history->record('farmer.visited', 'farmer', $farmer->id, $farmer->number, after: ['state' => $visit->state, 'day' => $day], actor: $by);
            DB::table('farmers')->where('id', $farmer->id)->update(['updated_at' => now()]);

            return $visit;
        });
    }

    /** @param array{kind: string, words?: string|null, for: string, farmer?: string|null, due: string} $data */
    public function give(User $by, Area $ward, array $data): Task
    {
        $for = collect($this->team($ward))->firstWhere('id', $data['for']) ?? throw new Wrong('This person does not work here any more.');
        $farmer = in_array($data['kind'], Task::WITH_FARMER, true) ? Farmer::query()->here()->where('area_path', 'like', $ward->path.'%')->find($data['farmer'] ?? null) ?? throw new Wrong('This farmer is not in this ward any more.') : null;

        if ($farmer !== null && ! $this->access->may($by, 'farmers.see', $ward)) {
            throw new Wrong('You do not see farmers. Ask the manager of the ward.');
        }

        return DB::transaction(function () use ($by, $ward, $data, $for, $farmer): Task {
            $task = Task::create([
                'area_id' => $ward->id, 'area_path' => $ward->path, 'kind' => $data['kind'], 'words' => $data['words'] ?? null, 'farmer_id' => $farmer?->id, 'for_id' => $for['id'], 'for_name' => $for['name'],
                'due_on' => $data['due'], 'given_by_id' => $by->id, 'given_by' => $by->name,
            ]);
            $this->history->record('task.given', 'task', $task->id, $for['name'], after: array_filter(['kind' => $task->kind, 'due' => $data['due'], 'farmer' => $farmer?->number]), actor: $by);

            return $task;
        });
    }

    public function finish(User $by, Task $task, ?string $answer): void
    {
        DB::transaction(function () use ($by, $task, $answer): void {
            $task = Task::whereKey($task->id)->lockForUpdate()->firstOrFail();
            match (true) {
                $task->cancelled_at !== null => throw new Wrong('This job was taken back.'),
                $task->done_at !== null => throw new Wrong("{$task->done_by} did this already."),
                $task->kind === 'question' && trim((string) $answer) === '' => throw new Wrong('Write the answer.'),
                default => null,
            };
            $task->update(['done_at' => now(), 'done_by' => $by->name, 'answer' => $answer]);
            $this->history->record('task.done', 'task', $task->id, $task->for_name, after: ['kind' => $task->kind], actor: $by);
        });
    }

    public function takeBack(User $by, Task $task): void
    {
        DB::transaction(function () use ($by, $task): void {
            $task = Task::whereKey($task->id)->lockForUpdate()->firstOrFail();
            if ($task->done_at !== null) {
                throw new Wrong("{$task->done_by} did this already.");
            }
            $task->update(['cancelled_at' => now()]);
            $this->history->record('task.back', 'task', $task->id, $task->for_name, after: ['kind' => $task->kind], actor: $by);
        });
    }

    /** The person who got it, or somebody who gives jobs there. */
    public function mayFinish(User $me, Task $task): bool
    {
        return $task->for_id === $me->id || $this->access->may($me, 'jobs.give', $task->area);
    }

    /**
     * Everybody who works in this ward, with what they did this week. Nobody is put in a ranking.
     *
     * @return list<array{id: string, name: string, phone: string|null, roles: list<string>, visits: int, open: int, late: int}>
     */
    public function team(Area $ward): array
    {
        $people = Assignment::query()->now()->where('area_id', $ward->id)->where('role', '!=', 'farmer')->whereHas('user', fn ($query) => $query->whereNull('blocked_at'))->with('user')->limit(200)->get()->groupBy('user_id');
        $visits = Visit::query()->where('area_path', 'like', $ward->path.'%')->where('visited_on', '>', today()->subWeek())->groupBy('by_id')->selectRaw('by_id, count(*) AS n')->pluck('n', 'by_id');
        $tasks = Task::query()->open()->where('area_path', 'like', $ward->path.'%')->groupBy('for_id')->selectRaw('for_id, count(*) AS n, count(*) FILTER (WHERE due_on < ?) AS late', [today()->toDateString()])->toBase()->get()->keyBy('for_id');

        return array_values($people->map(fn ($roles, string $id): array => [
            'id' => $id, 'name' => $roles[0]->user->name, 'phone' => $roles[0]->user->phone, 'roles' => array_values(array_filter($roles->map(fn (Assignment $one) => $this->roles->find($one->role)?->name)->all())),
            'visits' => (int) ($visits[$id] ?? 0), 'open' => (int) ($tasks[$id]->n ?? 0), 'late' => (int) ($tasks[$id]->late ?? 0),
        ])->sortBy(fn (array $one): string => (in_array('Field officer', $one['roles'], true) ? '0' : '1').$one['name'])->all());
    }

    /**
     * Whom to visit next. First who needs help, then whom we promised it, then who never saw anybody, then who waits longest.
     *
     * @return list<array{goes: string|null, id: string, name: string, face: int, photo: string|null, phone: string|null, farms: list<string>, why: string, text: string|null, last: string|null, next: string|null}>
     */
    public function toVisit(Area $ward, int $limit = 6): array
    {
        $calls = $this->parts->callsFrom($ward);
        $rows = DB::select(<<<'SQL'
            SELECT * FROM (
                SELECT f.id, f.name, f.face, f.photo_path, f.phone, f.farms, r.last_on, r.next_on, CASE
                    WHEN f.id = ANY (?::uuid[]) OR r.last_state = 'help' THEN 0
                    WHEN r.next_on <= ? THEN 1
                    WHEN r.last_on IS NULL THEN 2
                    WHEN r.last_on <= ? AND r.next_on IS NULL THEN 3
                END AS turn
                FROM farmers f LEFT JOIN farmer_rounds r ON r.farmer_id = f.id
                WHERE f.area_path LIKE ? AND f.left_at IS NULL AND f.merged_into IS NULL
            ) AS all_farms WHERE turn IS NOT NULL ORDER BY turn, last_on NULLS FIRST, name, id LIMIT ?
        SQL, ['{'.implode(',', array_keys($calls)).'}', today()->toDateString(), today()->subDays(self::EVERY)->toDateString(), $ward->path.'%', $limit]);

        // So that nobody sends a second person to the same farm.
        $goes = Task::query()->open()->where('kind', 'visit')->whereIn('farmer_id', array_column($rows, 'id'))->orderByDesc('due_on')->pluck('for_name', 'farmer_id');

        return array_map(fn (object $one): array => [
            'goes' => $goes[$one->id] ?? null, 'id' => $one->id, 'name' => $one->name, 'face' => $one->face, 'phone' => $one->phone, 'farms' => json_decode($one->farms),
            'photo' => $one->photo_path === null ? null : "/hq/farmers/{$one->id}/photo?".substr(md5($one->photo_path), 0, 8),
            'why' => ['help', 'promised', 'never', 'long'][$one->turn], 'text' => $calls[$one->id] ?? null, 'last' => $one->last_on, 'next' => $one->next_on,
        ], $rows);
    }

    /**
     * @param  list<string>  $farmers
     * @return array<string, array<string, mixed>>
     */
    public function facts(array $farmers): array
    {
        return DB::table('farmer_rounds')->whereIn('farmer_id', $farmers)->get()->mapWithKeys(fn (object $one) => [$one->farmer_id => ['last' => $one->last_on, 'state' => $one->last_state, 'next' => $one->next_on, 'by' => $one->last_by]])->all();
    }

    /** @return array<string, int> */
    public function numbers(Area $ward): array
    {
        $month = today()->subDays(self::EVERY)->toDateString();
        $visited = DB::table('farmers')->join('farmer_rounds', 'farmer_rounds.farmer_id', '=', 'farmers.id')->where('farmers.area_path', 'like', $ward->path.'%')->whereNull('left_at')->whereNull('merged_into')->where('last_on', '>', $month)->count();
        $tasks = DB::table('tasks')->where('area_path', 'like', $ward->path.'%')->whereNull('cancelled_at')->where('due_on', '>', $month)->where('due_on', '<', today()->toDateString())
            ->selectRaw('count(*) AS due, count(*) FILTER (WHERE done_at::date <= due_on) AS in_time')->first();

        return ['visited' => $visited, 'jobs_due' => (int) $tasks?->due, 'jobs_in_time' => (int) $tasks?->in_time];
    }

    /** @return list<array<string, mixed>> */
    public function waiting(User $me, Area $ward): array
    {
        $late = Task::query()->open()->where('area_path', 'like', $ward->path.'%')->where('due_on', '<', today()->toDateString())->count();

        return $late === 0 ? [] : [['key' => 'late', 'picture' => 'call', 'tone' => 'wait', 'title' => $late === 1 ? 'One job is late' : "{$late} jobs are late", 'text' => 'Call, or give it to somebody else', 'href' => '/hq/jobs?show=late']];
    }

    /** The visits and jobs of a double belong to the same person. */
    public function move(Farmer $from, Farmer $to): void
    {
        DB::table('visits')->where('farmer_id', $from->id)->update(['farmer_id' => $to->id]);
        DB::table('tasks')->where('farmer_id', $from->id)->update(['farmer_id' => $to->id]);
        $last = DB::table('farmer_rounds')->whereIn('farmer_id', [$from->id, $to->id])->orderByDesc('last_on')->first();
        if ($last !== null) {
            DB::table('farmer_rounds')->whereIn('farmer_id', [$from->id, $to->id])->delete();
            DB::table('farmer_rounds')->insert([...(array) $last, 'farmer_id' => $to->id]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function fromPhone(string $about, User $me, array $data, Carbon $at): array
    {
        $check = Validator::make($data, $about === 'visit' ? [...self::visitRules(), 'id' => 'required|uuid', 'farmer' => 'required|uuid'] : ['task' => 'required|uuid', 'answer' => 'nullable|string|max:300'], self::SAY);
        if ($check->fails()) {
            return $this->refused($check->errors()->first());
        }
        $clean = $check->validated();
        try {
            if ($about === 'visit') {
                $farmer = Farmer::with('area')->find($clean['farmer']);
                $farmer = $farmer?->merged_into === null ? $farmer : Farmer::with('area')->find($farmer->merged_into);
                if ($farmer === null || ! $this->access->may($me, 'farmers.write', $farmer->area)) {
                    return $this->refused('This farmer is not in your ward any more.');
                }
                $this->visit($me, $farmer, $clean, $at, $clean['id']);

                return ['status' => 'done'];
            }
            $task = Task::with('area')->find($clean['task']);
            if ($task === null || ! $this->mayFinish($me, $task)) {
                return $this->refused('This job is not there any more.');
            }
            $this->finish($me, $task, $clean['answer'] ?? null);
        } catch (Wrong $wrong) {
            return $this->refused($wrong->getMessage());
        }

        return ['status' => 'done'];
    }

    /** @return array{string, \Closure(): mixed} */
    public function news(User $me): array
    {
        $value = [
            'visits' => $this->access->where($me, 'farmers.write') !== [], 'every' => self::EVERY,
            'jobs' => Task::query()->open()->where('for_id', $me->id)->with('farmer')->orderBy('due_on')->orderBy('id')->limit(100)->get()->map(fn (Task $one) => $one->toPage())->all(),
        ];

        return [md5((string) json_encode($value)), fn () => $value];
    }

    /** @return array{status: string, message: string} */
    private function refused(string $message): array
    {
        return ['status' => 'refused', 'message' => $message];
    }
}
