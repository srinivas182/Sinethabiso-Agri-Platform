<?php

namespace Modules\AiHelper;

use App\Models\User;
use App\Platform\Field\Numbers;
use App\Platform\Field\OwnFacts;
use App\Platform\History\History;
use App\Platform\Integrations\Connection;
use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use App\Platform\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Modules\Farmers\Farmer;

/**
 * Answers a question with sentences that an expert checked, with what we know about the farmer, or with a person.
 * Danger, medicine and money promises are decided by our own rules, before any service hears the question.
 */
class Helper
{
    /** Questions of one person in a day */
    public const DAY = 30;

    /** Questions of one person that the service hears in a month */
    public const MONTH = 60;

    /** Questions of everybody that the service hears in a month, until somebody sets it */
    public const LIMIT = 20000;

    /** So many open questions of one farmer, and then the officer has enough to answer. */
    public const OPEN = 5;

    /** After so many bad answers in a row the service rests, and our own words answer. */
    private const TIRED = 5;

    public function __construct(private readonly Library $library, private readonly OwnFacts $own, private readonly Numbers $numbers, private readonly Settings $settings, private readonly Access $access, private readonly History $history, private readonly Languages $languages) {}

    public function brain(): ?Brain
    {
        if ($this->settings->get('helper.ai', true) !== true) {
            return null;
        }
        $connection = Connection::query()->where('provider', 'anthropic')->where('status', 'works')->first();

        return match (true) {
            $connection !== null => new Claude($connection->credentials['api_key']),
            $this->settings->get('helper.example') === true && ! app()->isProduction() => new ExampleBrain($this->library),
            default => null,
        };
    }

    public function limit(): int
    {
        return (int) $this->settings->get('helper.limit', self::LIMIT);
    }

    /** @return array<string, int> The sums of this month */
    public function month(): array
    {
        $names = ['asked', 'lesson', 'own', 'number', 'person', 'danger', 'unknown', 'yes', 'no', 'replied', 'sent', 'tokens_in', 'tokens_out'];
        $row = DB::table('helper_months')->where('month', now()->startOfMonth()->toDateString());
        foreach ($names as $name) {
            $row->selectRaw("coalesce(sum({$name}), 0) AS {$name}");
        }

        return array_map(intval(...), (array) $row->first());
    }

    /** @param array{words: string, voice?: bool, channel: string, office?: bool, id?: string|null} $data */
    public function ask(User $me, ?Farmer $farmer, Area $area, array $data): Question
    {
        $words = Str::limit(Hide::numbers(trim((string) preg_replace('/\s+/u', ' ', $data['words']))), 300, '');
        if ($words === '') {
            throw new Wrong('Write or say a question.');
        }
        if (! RateLimiter::attempt("helper:{$me->id}", self::DAY, fn (): bool => true, 86400)) {
            throw new Wrong('You asked many questions today. Ask again tomorrow, or call.');
        }
        $office = $farmer === null && ($data['office'] ?? false);
        $question = new Question(['asker_id' => $me->id, 'farmer_id' => $farmer?->id, 'area_id' => $area->id, 'area_path' => $area->path, 'words' => $words, 'language' => in_array($me->language, $this->languages->open('farmer'), true) ? $me->language : 'en', 'voice' => $data['voice'] ?? false, 'channel' => $data['channel'], 'office' => $office]);
        $question->id = $data['id'] ?? (string) Str::uuid7();

        $finder = $this->library->finder();
        if ($office && ($number = $this->numberOf($words, $finder)) !== null) {
            return $this->finish($question, new Found('number', $number), 'words');
        }
        $found = $finder->find($words);
        // What is about the farmer, about danger or about medicine is decided here, and no service hears it.
        if (in_array($found->kind, ['danger', 'person'], true) || ($found->kind === 'own' && $farmer !== null && $this->own->has($found->topic))) {
            return $this->finish($question, $found, 'words');
        }
        if ($found->kind === 'own') {
            $found = new Found('unknown');
        }
        if ($finder->wordsOf($words) === [] && ! $office) {
            return $this->finish($question, new Found('again'), 'words');
        }
        $brain = $this->brain();
        if ($brain === null || ! $this->mayThink($me, $brain)) {
            return $this->finish($question, $found, 'words');
        }
        // The same question of another farmer costs nothing.
        $known = Cache::get($this->keyOf($question, $brain));
        if (is_array($known)) {
            return $this->finish($question, $this->allowed(new Found($known[0], $known[1], $known[2]), $question), $brain->key());
        }
        $question->fill(['state' => Question::THINKING, 'kind' => $found->kind, 'answer' => ['found' => [$found->kind, $found->passages]]])->save();
        AskBrain::dispatch($question->id)->afterCommit();

        return $question;
    }

    /** Called by the queue. Nobody waits with an open page or an open transaction. */
    public function think(Question $question, bool $last): bool
    {
        $brain = $this->brain();
        if ($question->state !== Question::THINKING) {
            return true;
        }
        [$kind, $passages] = $question->answer['found'] ?? ['unknown', []];
        $mine = new Found($kind, passages: $passages);
        if ($brain === null) {
            $this->finish($question, $mine, 'words');

            return true;
        }
        $finder = $this->library->finder();
        $names = array_filter([DB::table('users')->where('id', $question->asker_id)->value('name'), $question->farmer_id === null ? null : DB::table('farmers')->where('id', $question->farmer_id)->value('name')]);
        $clean = Hide::people($question->words, $finder, ...array_map(strval(...), array_values($names)));
        try {
            $choice = null;
            if ($question->office) {
                $choice = $brain->pick($clean, array_map(fn (array $one): string => "{$one['name']} ({$one['words']})", $this->numbers->all()));
            }
            if ($choice === null || $choice->kind === 'unknown') {
                $first = $choice;
                $choice = $brain->choose($clean, array_values(array_filter($this->library->passages(), fn (Passage $one): bool => $one->for($question->area_path))));
                $choice = new Choice($choice->kind, $choice->topic, $choice->passages, $choice->in + ($first->in ?? 0), $choice->out + ($first->out ?? 0));
            }
        } catch (NoThought $problem) {
            Cache::add('helper.tired', 0, 300);
            Cache::increment('helper.tired');
            if ($problem->again && ! $last) {
                return false;
            }
            Log::warning('The helper got no answer', ['why' => $problem->getMessage()]);
            $this->finish($question, $mine, 'words');

            return true;
        }
        Cache::forget('helper.tired');
        if (! $brain instanceof ExampleBrain) {
            $this->count(['sent' => 1, 'tokens_in' => $choice->in, 'tokens_out' => $choice->out]);
        }
        Cache::put($this->keyOf($question, $brain), [$choice->kind, $choice->topic, $choice->passages], now()->addDays(7));
        $this->finish($question, $this->allowed(new Found($choice->kind, $choice->topic, $choice->passages), $question), $brain->key());

        return true;
    }

    /** Our own words answer when the queue broke. */
    public function giveUp(Question $question): void
    {
        if ($question->state === Question::THINKING) {
            [$kind, $passages] = $question->answer['found'] ?? ['unknown', []];
            $this->finish($question, new Found($kind, passages: $passages), 'words');
        }
    }

    /** The service may choose a topic that this person has no page for. */
    private function allowed(Found $found, Question $question): Found
    {
        return match (true) {
            $found->kind === 'own' && ($question->farmer_id === null || ! $this->own->has($found->topic)) => new Found('unknown'),
            $found->kind === 'number' && ! $question->office => new Found('unknown'),
            default => $found,
        };
    }

    private function mayThink(User $me, Brain $brain): bool
    {
        if ((int) Cache::get('helper.tired', 0) >= self::TIRED) {
            return false;
        }

        return $brain instanceof ExampleBrain
            || ($this->month()['sent'] < $this->limit() && RateLimiter::attempt("helper-month:{$me->id}:".now()->format('Y-m'), self::MONTH, fn (): bool => true, 86400 * 31));
    }

    private function keyOf(Question $question, Brain $brain): string
    {
        return 'helper:'.md5($brain->key().($question->office ? 'office' : 'farm').$this->library->mark().$question->area_path.Finder::plain($question->words));
    }

    private function finish(Question $question, Found $found, string $by): Question
    {
        $sentences = $this->library->some($found->passages, $question->area_path);
        $kind = $found->kind === 'lesson' && $sentences === [] ? 'unknown' : $found->kind;
        $answer = ['sentences' => array_map(fn (Passage $one): array => $one->toPage($question->language), $sentences)];
        if ($kind === 'number') {
            $answer['number'] = $this->tell($question, (string) $found->topic);
        }
        $state = match (true) {
            in_array($kind, ['lesson', 'own', 'number'], true) => 'done',
            $kind === 'again' => 'nothing',
            // Danger always reaches a person. For the rest an officer with five open questions of one farmer has enough.
            $kind !== 'danger' && Question::query()->where('asker_id', $question->asker_id)->where('state', Question::ASKED)->count() >= self::OPEN => 'nothing',
            default => Question::ASKED,
        };
        DB::transaction(function () use ($question, $kind, $state, $found, $answer, $by): void {
            $question->fill(['kind' => $kind, 'topic' => $found->topic, 'state' => $state, 'answer' => $answer, 'found_by' => $by, 'for_expert' => $question->farmer_id === null])->save();
            $this->count(['asked' => 1] + ($kind === 'again' ? [] : [$kind => 1]));
        });

        return $question;
    }

    /** One touch: did it help? "No" brings the question to a person. */
    public function helped(Question $question, bool $yes): void
    {
        if ($question->helped !== null || ! in_array($question->state, ['done', 'replied'], true)) {
            return;
        }
        DB::transaction(function () use ($question, $yes): void {
            $question->update(['helped' => $yes, ...(! $yes && $question->state === 'done' ? ['state' => Question::ASKED] : [])]);
            $this->count([$yes ? 'yes' : 'no' => 1]);
        });
    }

    /** The history is kept for ever and the words of a farmer are not, so it only says that somebody answered. */
    public function reply(User $by, Question $question, string $text): void
    {
        $this->mustAnswer($by, $question);
        if ($question->state !== Question::ASKED) {
            throw new Wrong("{$question->replied_by} answered this already.");
        }
        DB::transaction(function () use ($by, $question, $text): void {
            $question->update(['state' => 'replied', 'reply' => $text, 'replied_by_id' => $by->id, 'replied_by' => $by->name, 'replied_at' => now(), 'helped' => null]);
            $this->history->record('question.replied', 'question', $question->id, (string) DB::table('areas')->where('id', $question->area_id)->value('name'), actor: $by);
            $this->count(['replied' => 1]);
        });
    }

    /** The officer does not know it either. */
    public function pass(User $by, Question $question): void
    {
        $this->mustAnswer($by, $question);
        if ($question->state === Question::ASKED && ! $question->for_expert) {
            DB::transaction(function () use ($by, $question): void {
                $question->update(['for_expert' => true]);
                $this->history->record('question.passed', 'question', $question->id, (string) DB::table('areas')->where('id', $question->area_id)->value('name'), actor: $by);
            });
        }
    }

    public function mustAnswer(User $by, Question $question): void
    {
        $area = Area::findOrFail($question->area_id);
        if (! $this->access->may($by, 'lessons.manage', $area) && ($question->farmer_id === null || ! $this->access->may($by, 'farmers.write', $area))) {
            throw new Wrong('This question is not for you.');
        }
    }

    /**
     * Open questions that this person can answer.
     *
     * @return Builder<Question>
     */
    public function open(User $me): Builder
    {
        $officer = $this->access->where($me, 'farmers.write');
        $expert = $this->access->where($me, 'lessons.manage');

        return Question::query()->where('state', Question::ASKED)->where(function ($query) use ($officer, $expert): void {
            $query->where(fn ($some) => $some->whereNotNull('farmer_id')->where('for_expert', false)->where(fn ($in) => Area::below($in, $officer, 'helper_questions.area_path')))
                ->orWhere(fn ($some) => $some->where('for_expert', true)->where(fn ($in) => Area::below($in, $expert, 'helper_questions.area_path')));
        });
    }

    /** @return array{name: string, phone: string|null}|null Who helps in this ward */
    public function officer(string $area): ?array
    {
        $one = Assignment::query()->now()->where('area_id', $area)->whereIn('role', ['field-officer', 'ward-manager'])->with('user')->orderByRaw("role = 'field-officer' DESC, created_at")->first();

        return $one === null ? null : ['name' => $one->user->name, 'phone' => $one->user->phone];
    }

    /** @return array<string, mixed> As the person who asked sees it. Own facts are read now, and are not kept in the log. */
    public function toPage(Question $one): array
    {
        $own = $one->kind === 'own' && $one->farmer_id !== null && $one->topic !== null;

        return [
            'id' => $one->id, 'words' => $one->words, 'at' => $one->created_at->toIso8601String(), 'kind' => $one->lost() ? 'unknown' : $one->kind, 'state' => $one->lost() ? 'nothing' : $one->state,
            'sentences' => $one->answer['sentences'] ?? [], 'number' => $one->answer['number'] ?? null, 'topic' => $one->topic, 'helped' => $one->helped,
            'lines' => $own ? $this->own->of((string) $one->topic, (string) $one->farmer_id, $one->language) : [], 'href' => $own && $this->own->has($one->topic) ? $this->own->href((string) $one->topic) : null,
            'reply' => $one->reply === null ? null : ['text' => $one->reply, 'by' => $one->replied_by, 'at' => $one->replied_at?->toIso8601String()],
        ];
    }

    /** Words of the question that name one of our numbers. The most words win. */
    private function numberOf(string $words, Finder $finder): ?string
    {
        if (Finder::has(Finder::plain($words), ['how do', 'how can', 'how should', 'how to', 'why do', 'why does'])) {
            return null;
        }
        $asked = explode(' ', Finder::plain($words));
        $asked = array_map(Finder::stem(...), $asked);
        $best = null;
        $most = 0;
        foreach ($this->numbers->all() as $key => $one) {
            $n = count(array_intersect(array_unique(array_map(Finder::stem(...), explode(' ', $one['words']))), $asked));
            if ($n > $most) {
                [$best, $most] = [$key, $n];
            }
        }

        return $best;
    }

    /**
     * The number, for the area that was named and with the rights of the person who asks.
     *
     * @return array<string, mixed>
     */
    private function tell(Question $question, string $key): array
    {
        $number = $this->numbers->all()[$key];
        $me = User::findOrFail($question->asker_id);
        $paths = $this->access->where($me, $number['right']);
        $page = ['key' => $key, 'name' => $number['name'], 'picture' => $number['picture'], 'value' => null, 'href' => null, 'tone' => 'none', 'area' => null, 'which' => []];
        if ($paths === []) {
            return [...$page, 'text' => 'Your role does not see this number. Ask your manager.'];
        }
        $named = $this->areasIn($question->words, $paths);
        if ($named === null) {
            return [...$page, 'text' => 'I found no area with this name where you work.'];
        }
        if (count($named) > 1) {
            return [...$page, 'text' => 'There is more than one with this name. Which one?', 'which' => array_map(function (Area $one) use ($number): array {
                $above = $one->parent_id === null ? '' : ', '.$one->parent->name;

                return ['name' => $one->name.$above, 'words' => "{$number['name']}, {$one->name}{$above}"];
            }, $named)];
        }
        $area = $named[0] ?? Area::query()->where(fn ($query) => Area::below($query, $paths, 'areas.path'))->orderByRaw('length(path), name')->firstOrFail();
        $told = ($number['tell'])($area);

        return $told === null ? [...$page, 'area' => $area->name, 'text' => 'Nothing was counted here yet.'] : [...$page, 'area' => $area->name, ...$told];
    }

    /**
     * Areas that the question names. An empty list: none was named. Null: a name like "Ward 99" that this person does not have.
     *
     * @param  list<string>  $paths
     * @return list<Area>|null
     */
    private function areasIn(string $words, array $paths): ?array
    {
        $plain = ' '.Finder::plain($words).' ';
        $all = Area::query()->where(fn ($query) => Area::below($query, $paths, 'areas.path'))->whereRaw("position(' ' || regexp_replace(lower(name), '[^a-z0-9]+', ' ', 'g') || ' ' in ?) > 0", [$plain])->with('parent')->orderByRaw('length(path) DESC, name')->limit(40)->get();
        if ($all->isEmpty()) {
            return preg_match('/ (ward|region) \d+ /', $plain) === 1 ? null : [];
        }
        // "Ward 12, Region 7" names two, and the ward in this region is meant.
        $deep = strlen($all->firstOrFail()->path);
        $parents = $all->filter(fn (Area $one): bool => strlen($one->path) < $deep);
        $last = $all->filter(fn (Area $one): bool => strlen($one->path) === $deep);
        $fits = $last->filter(fn (Area $one): bool => $parents->every(fn (Area $above): bool => str_starts_with($one->path, $above->path)));

        return array_values(($fits->isEmpty() ? $last : $fits)->take(8)->all());
    }

    /** @param array<string, int> $more */
    private function count(array $more): void
    {
        $month = now()->startOfMonth()->toDateString();
        $names = array_keys($more);
        DB::insert('INSERT INTO helper_months (month, slot, '.implode(', ', $names).') VALUES (?, ?, '.implode(', ', array_fill(0, count($names), '?')).') ON CONFLICT (month, slot) DO UPDATE SET '
            .implode(', ', array_map(fn (string $one): string => "{$one} = helper_months.{$one} + excluded.{$one}", $names)), [$month, random_int(0, 15), ...array_values($more)]);
    }
}
