<?php

namespace Modules\Messages;

use App\Models\User;
use App\Platform\Brand\Brand;
use App\Platform\Field\Audiences;
use App\Platform\History\History;
use App\Platform\Integrations\Connection;
use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Phone;
use App\Platform\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Farmers\Purpose;

/**
 * Messages to farmers. Only to who said yes, one for each phone, in the language of the farmer when we have it,
 * never at night, never more than the limit, and large ones only when a second person agrees.
 */
class Messages
{
    /** topic => [name, picture, key of the ready words] */
    public const TOPICS = [
        'training' => ['Training', 'star', 'sms.training'],
        'planting' => ['Time to plant', 'seed', 'sms.planting'],
        'harvest' => ['Bring the harvest', 'crate', 'sms.harvest'],
        'seedlings' => ['Seedlings are ready', 'tray', 'sms.seedlings'],
        'animals' => ['Animals', 'hen', 'sms.animals'],
        'market' => ['Market', 'truck', 'sms.market'],
        'meeting' => ['Meeting', 'house', 'sms.meeting'],
        'other' => ['Something else', 'call', null],
    ];

    /** More people than this, and a second person looks first. */
    public const ALONE = 200;

    /** SMS in a month, until the customer sets a number. */
    public const LIMIT = 5000;

    /** One farmer gets at most so many in seven days. */
    public const WEEK = 3;

    /** A whole word and nothing else. Longer answers go to a person. */
    private const STOP = ['STOP', 'STOPALL', 'END', 'CANCEL', 'UNSUBSCRIBE', 'QUIT', 'OPT OUT', 'YIMA', 'HOU OP'];

    public function __construct(
        private readonly Settings $settings, private readonly Languages $languages, private readonly Access $access, private readonly History $history,
        private readonly Hours $hours, private readonly Brand $brand, private readonly Farmers $farmers, private readonly Audiences $audiences,
    ) {}

    /** Null: no service yet. Then people can write, and nothing can go out. */
    public function post(): ?Post
    {
        $connection = Connection::query()->where('provider', 'bulksms')->where('status', 'works')->first();

        return match (true) {
            $connection !== null => new BulkSms($connection->credentials),
            $this->settings->get('messages.example') === true && ! app()->isProduction() => new ExamplePost,
            default => null,
        };
    }

    public function limit(): int
    {
        return (int) $this->settings->get('messages.limit', self::LIMIT);
    }

    /** What one SMS costs the customer, in cents. Null until somebody writes it down. */
    public function price(): ?int
    {
        $price = $this->settings->get('messages.price');

        return $price === null ? null : (int) $price;
    }

    public function used(): int
    {
        return (int) Message::query()->where('day', '>=', $this->today()->startOfMonth()->toDateString())->where('example', $this->post() instanceof ExamplePost)->whereIn('state', ['asks', 'ready', 'sending', 'done', 'stopped'])
            // A stopped message costs only what went out.
            ->selectRaw("sum(CASE WHEN state = 'stopped' THEN coalesce((counts->>'parts')::int, 0) ELSE parts END) AS n")->value('n');
    }

    private function today(): Carbon
    {
        return Carbon::now((string) config('tshala.zone'));
    }

    /** What a farmer reads: who it is from, the words, and how to stop it. */
    public function whole(string $words, string $language): string
    {
        $stop = $this->pack($language)['sms.stop'];

        return $this->brand->get()['name'].': '.trim($words).' '.$stop;
    }

    /** @return array<string, string> The checked texts, or the English ones */
    private function pack(string $language): array
    {
        return $this->languages->pack(in_array($language, $this->languages->open('sms'), true) ? $language : 'en', 'sms')['texts'];
    }

    /** Ready words that only the system uses. */
    public function words(string $key): string
    {
        return $this->pack('en')[$key];
    }

    /** @return list<array{key: string, name: string, picture: string, texts: array<string, string>}> */
    public function topics(): array
    {
        $open = $this->languages->open('sms');

        return array_map(fn (array $one, string $key): array => [
            'key' => $key, 'name' => $one[0], 'picture' => $one[1], 'texts' => $one[2] === null ? [] : array_combine($open, array_map(fn (string $language): string => $this->pack($language)[$one[2]], $open)),
        ], self::TOPICS, array_keys(self::TOPICS));
    }

    /**
     * @param  list<string>  $farms
     * @return Builder<Farmer>
     */
    public function audience(Area $area, array $farms, ?string $about = null): Builder
    {
        return Farmer::query()->here()->in([$area->path])->whereNotNull('phone')->whereRaw("(answers->>'messages')::boolean")
            ->when($farms !== [], fn (Builder $query) => $query->whereRaw('jsonb_exists_any(farms, ARRAY['.implode(',', array_fill(0, count($farms), '?')).'])', $farms))
            ->tap(fn (Builder $query) => $this->audiences->only($query, $about));
    }

    /**
     * Counted when somebody asks, so that the cost is known before anything goes out.
     *
     * @param  list<string>  $farms
     * @return array{people: int, languages: array<string, int>, no: int, silent: int}
     */
    public function count(Area $area, array $farms, ?string $about = null): array
    {
        return Cache::remember('messages.count:'.md5($area->id.implode(',', $farms).$about), 60, function () use ($area, $farms, $about): array {
            // A family shares a phone: one SMS is enough.
            $languages = DB::query()->fromSub($this->audience($area, $farms, $about)->selectRaw('DISTINCT ON (phone) phone, language')->orderBy('phone')->orderBy('id')->toBase(), 'f')->groupBy('language')->orderByRaw('count(*) DESC')->selectRaw('language, count(*) AS n')->pluck('n', 'language')->map(fn ($n): int => (int) $n)->all();
            $rest = Farmer::query()->here()->in([$area->path])->when($farms !== [], fn (Builder $query) => $query->whereRaw('jsonb_exists_any(farms, ARRAY['.implode(',', array_fill(0, count($farms), '?')).'])', $farms))->tap(fn (Builder $query) => $this->audiences->only($query, $about))
                ->selectRaw("count(*) FILTER (WHERE (answers->>'messages')::boolean IS NOT TRUE) AS no, count(*) FILTER (WHERE (answers->>'messages')::boolean AND phone IS NULL) AS silent")->toBase()->first();

            return ['people' => array_sum($languages), 'languages' => $languages, 'no' => (int) ($rest->no ?? 0), 'silent' => (int) ($rest->silent ?? 0)];
        });
    }

    /**
     * @param  array<string, string>  $texts
     * @param  array<string, int>  $languages
     */
    public function partsOf(array $texts, array $languages): int
    {
        $parts = 0;
        foreach ($languages as $language => $people) {
            $read = isset($texts[$language]) ? $language : 'en';
            $parts += $people * Sms::parts($this->whole($texts[$read], $read));
        }

        return $parts;
    }

    /**
     * @param  array{topic: string, farms: list<string>, texts: array<string, string>, urgent: bool, at: Carbon|null}  $data
     * @param  string|null  $about  Set for what the system writes by itself
     */
    public function write(?User $by, Area $area, array $data, ?string $about = null): Message
    {
        $post = $this->post() ?? throw new Wrong('SMS is not connected yet. Ask the person who manages the integrations.');
        $texts = array_filter(array_map(Sms::clean(...), $data['texts']), fn (string $one): bool => $one !== '');
        foreach ($texts as $language => $words) {
            if (preg_match('/\[[^\]]*\]/', $words, $open) === 1) {
                throw new Wrong("Fill in {$open[0]} first.", "texts.{$language}");
            }
            if (Sms::parts($this->whole($words, $language)) > Sms::MOST) {
                throw new Wrong('This is too long. Write it shorter.', "texts.{$language}");
            }
        }
        if (! isset($texts['en'])) {
            throw new Wrong('Write the message.', 'texts.en');
        }
        $count = $this->count($area, $data['farms'], $about);
        if ($count['people'] === 0) {
            throw new Wrong('Nobody here gets messages yet. Ask the farmers first, and write down their phone.', 'farms');
        }
        $parts = $this->partsOf($texts, $count['languages']);
        // Urgent goes out at night too, so it always needs two people.
        $two = $by !== null && ($data['urgent'] || $count['people'] > self::ALONE);

        return DB::transaction(function () use ($by, $area, $data, $about, $post, $texts, $count, $parts, $two): Message {
            // Two people who write at the same moment cannot both use the last of the month.
            DB::select("SELECT pg_advisory_xact_lock(hashtext('messages.limit'))");
            if ($this->used() + $parts > $this->limit()) {
                throw new Wrong('This is more than the limit of this month. '.max(0, $this->limit() - $this->used()).' SMS are left.');
            }
            $go = $data['at'] !== null && $data['at']->isFuture() ? $data['at'] : now();
            $message = Message::create([
                'area_id' => $area->id, 'area_path' => $area->path, 'farms' => $data['farms'], 'topic' => $data['topic'], 'texts' => $texts, 'urgent' => $data['urgent'], 'state' => $two ? 'asks' : 'ready', 'about' => $about,
                'people' => $count['people'], 'parts' => $parts, 'example' => $post instanceof ExamplePost, 'go_at' => $data['urgent'] ? $go : $this->hours->next($go), 'day' => $this->today()->toDateString(),
                'made_by_id' => $by?->id, 'made_by' => $by->name ?? 'The system',
            ]);
            $this->history->record('message.written', 'message', $message->id, $area->name, after: ['people' => $count['people'], 'topic' => $data['topic']], actor: $by);
            if (! $two) {
                $this->start($message);
            }

            return $message;
        });
    }

    private function start(Message $message): void
    {
        SendMessage::dispatch($message->id)->delay($message->go_at->isFuture() ? $message->go_at : null)->afterCommit();
    }

    /** Somebody else with the same right, in this area or above it. */
    public function mayCheck(User $me, Message $message): bool
    {
        return $message->state === 'asks' && $this->access->may($me, 'messages.write', $message->area) && ! $this->access->sameSide($me, $message->made_by_id, 'messages.write', $message->area);
    }

    public function check(User $me, Message $message, bool $yes, ?string $why): void
    {
        DB::transaction(function () use ($me, $message, $yes, $why): void {
            $message = Message::whereKey($message->id)->lockForUpdate()->with('area')->firstOrFail();
            if (! $this->mayCheck($me, $message)) {
                throw new Wrong($message->made_by_id === $me->id ? 'Another person must look at it.' : 'Somebody decided already.');
            }
            $go = $message->go_at->isFuture() ? $message->go_at : now();
            $message->update(['state' => $yes ? 'ready' : 'refused', 'checked_by' => $this->access->signature($me, 'messages.write', $message->area), 'why' => $yes ? null : $why, 'go_at' => $message->urgent ? $go : $this->hours->next($go)]);
            $this->history->record($yes ? 'message.agreed' : 'message.refused', 'message', $message->id, $message->area->name, reason: $why, actor: $me);
            if ($yes) {
                $this->start($message);
            }
        });
    }

    /** What is at the phones already stays there. Everything else stops with the next batch. */
    public function stop(User $me, Message $message): void
    {
        DB::transaction(function () use ($me, $message): void {
            $message = Message::whereKey($message->id)->lockForUpdate()->with('area')->firstOrFail();
            if (! in_array($message->state, ['asks', 'ready', 'sending'], true)) {
                throw new Wrong('This message is finished already.');
            }
            $message->update(['state' => 'stopped', 'why' => "{$me->name} stopped it."]);
            $this->history->record('message.stopped', 'message', $message->id, $message->area->name, actor: $me);
            CountMessage::dispatch($message->id)->afterCommit();
        });
    }

    public function goOn(User $me, Message $message): void
    {
        DB::transaction(function () use ($me, $message): void {
            $message = Message::whereKey($message->id)->lockForUpdate()->with('area')->firstOrFail();
            // Only when the service stopped it. What a person stopped stays stopped.
            if ($message->state !== 'stopped' || $message->batch === 0 || ($message->counts['broken'] ?? 0) !== 1) {
                throw new Wrong('This message cannot go on.');
            }
            $message->update(['state' => 'sending', 'why' => null, 'counts' => array_diff_key($message->counts, ['broken' => 1]), 'go_at' => $message->urgent ? now() : $this->hours->next(now())]);
            $this->history->record('message.agreed', 'message', $message->id, $message->area->name, actor: $me);
            $this->start($message);
        });
    }

    public static function hash(string $phone, ?string $key = null): string
    {
        return hash_hmac('sha256', $phone, $key ?? (string) config('app.key'));
    }

    /**
     * The print of a phone counts only for a week, so that nobody gets too many messages. Older lines stay as they are.
     *
     * @return array{int, int}
     */
    public static function moveKey(string $old, string $new): array
    {
        [$moved, $last] = [0, '00000000-0000-0000-0000-000000000000'];
        do {
            $some = DB::table('farmers')->whereNotNull('phone')->where('id', '>', $last)->whereExists(fn ($query) => $query->selectRaw('1')->from('message_lines')->whereColumn('farmer_id', 'farmers.id')->where('day', '>', now()->subDays(9)->toDateString()))
                ->orderBy('id')->limit(500)->get(['id', 'phone']);
            if ($some->isNotEmpty()) {
                $last = $some->last()->id;
                $values = [];
                foreach ($some as $one) {
                    array_push($values, self::hash($one->phone, $old), self::hash($one->phone, $new));
                }
                // By the phone and not by the farmer: a family shares one.
                $moved += DB::update('UPDATE message_lines AS m SET phone_hash = v.new FROM (SELECT DISTINCT old, new FROM (VALUES '.implode(', ', array_fill(0, $some->count(), '(?, ?)')).') AS x(old, new)) AS v WHERE m.phone_hash = v.old AND m.day > ?', [...$values, now()->subDays(9)->toDateString()]);
            }
        } while ($some->count() === 500);

        return [$moved, 0];
    }

    /** One SMS that came in. A farmer who writes STOP is a "no" on all records with this phone, like every other no. */
    public function heard(string $id, string $from, string $words): void
    {
        $phone = Phone::clean(str_starts_with($from, '+') ? $from : '+'.$from);
        $people = $phone === null ? collect() : Farmer::query()->here()->where('phone', $phone)->orderBy('created_at')->orderBy('id')->limit(20)->get();
        $stop = in_array(mb_strtoupper(trim((string) preg_replace('/[^\p{L} ]+/u', ' ', $words))), self::STOP, true);
        DB::transaction(function () use ($id, $phone, $people, $words, $stop): void {
            $new = DB::table('message_replies')->insertOrIgnore([
                'id' => (string) str()->uuid7(), 'service_id' => $id, 'farmer_id' => $people->first()?->id, 'area_path' => $people->first()?->area_path, 'from' => $phone === null ? 'Unknown' : Phone::hidden($phone),
                'words' => mb_substr($words, 0, 500), 'stop' => $stop, 'done_by' => $stop ? 'The system' : null, 'done_at' => $stop ? now() : null, 'created_at' => now(),
            ]);
            if ($new === 1 && $stop) {
                $this->no($people->all());
            }
        });
    }

    /** @param iterable<Farmer> $people */
    public function no(iterable $people): void
    {
        foreach ($people as $one) {
            if ($one->said(Purpose::Messages) !== false) {
                $this->farmers->answer(null, $one, Purpose::Messages, false, 'STOP by SMS');
            }
        }
    }
}
