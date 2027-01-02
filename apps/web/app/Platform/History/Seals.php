<?php

namespace App\Platform\History;

use Generator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Proof that nobody touched the change history, not even somebody who can write in the database.
 *
 * Every few minutes the new lines are closed with a sum. Each sum holds the one before it, so one changed letter changes
 * every sum after it. The seal is made with our key. And a sum that somebody kept outside proves it without us.
 */
class Seals
{
    /** Lines that are younger than this are still being written. */
    private const WAIT = 10;

    /** The text of one line. JSON leaves no doubt where one value ends and the next begins. */
    private const LINE = "encode(sha256(convert_to(jsonb_build_array(id, round(extract(epoch FROM happened_at) * 1000), actor_id, actor_name, action, subject_type, subject_id, subject_name, before, after, reason, ip_address)::text, 'UTF8')), 'hex')";

    /** Closes what is old enough. The sums come after it, in small steps. */
    public function close(?Carbon $until = null): bool
    {
        $until ??= now()->subMinutes(self::WAIT);
        try {
            return DB::transaction(function () use ($until): bool {
                // Waits until everybody who is writing has finished. If that takes too long, the next time will do.
                DB::statement("SET LOCAL lock_timeout = '4s'");
                DB::statement('LOCK TABLE history_entries IN SHARE MODE');
                $last = DB::table('history_seals')->orderByDesc('number')->first(['number', 'to_at']);
                $from = $last === null ? null : Carbon::parse($last->to_at);
                $first = DB::table('history_entries')->when($from !== null, fn ($query) => $query->where('happened_at', '>', $from?->format('Y-m-d H:i:s.vP')))->where('happened_at', '<=', $until->format('Y-m-d H:i:s.vP'))->min('happened_at');
                if ($first === null) {
                    return false;
                }
                $from ??= Carbon::parse($first)->subMillisecond();
                $number = (int) ($last->number ?? 0);
                // Never more than one day in one part, so that one part is always quick to check.
                while ($from->lt($until)) {
                    $to = $from->copy()->addDay()->min($until);
                    DB::table('history_seals')->insert(['number' => ++$number, 'from_at' => $from->format('Y-m-d H:i:s.vP'), 'to_at' => $to->format('Y-m-d H:i:s.vP')]);
                    $from = $to;
                }

                return true;
            });
        } catch (QueryException $problem) {
            if ($problem->getCode() === '55P03') {
                return false;
            }
            throw $problem;
        }
    }

    /** Writes the sums of the parts that have none. One part after the other, because each needs the one before. */
    public function add(int $most = 500): int
    {
        return DB::transaction(function () use ($most): int {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('history.seals'))");
            $open = DB::table('history_seals')->whereNull('sum')->orderBy('number')->limit($most)->get();
            if ($open->isEmpty()) {
                return 0;
            }
            $before = DB::table('history_seals')->where('number', $open[0]->number - 1)->first(['sum', 'all_lines']);
            [$sum, $all] = [$before->sum ?? '', (int) ($before->all_lines ?? 0)];
            foreach ($open as $one) {
                [$lines, $print] = $this->read($one);
                $sum = hash('sha256', $sum.$print);
                $all += $lines;
                DB::table('history_seals')->where('number', $one->number)->update(['lines' => $lines, 'all_lines' => $all, 'sum' => $sum, 'seal' => $this->seal((int) $one->number, $sum, $all)]);
            }

            return $open->count();
        });
    }

    /**
     * Reads the lines again. First the parts that nobody looked at for the longest time.
     *
     * @return int How many parts are broken
     */
    public function check(int $most = 400): int
    {
        $broken = 0;
        foreach (DB::table('history_seals')->whereNotNull('sum')->orderByRaw('checked_at NULLS FIRST, number')->limit($most)->get() as $one) {
            $before = $one->number === 1 ? null : DB::table('history_seals')->where('number', $one->number - 1)->first(['sum', 'all_lines', 'to_at']);
            [$lines, $print] = $this->read($one);
            $why = match (true) {
                $one->number !== 1 && ($before === null || $before->to_at !== $one->from_at) => 'A part is missing',
                $lines < (int) $one->lines => 'Lines are missing',
                $lines > (int) $one->lines => 'Lines were added',
                $one->sum !== hash('sha256', ($before->sum ?? '').$print) => 'A line was changed',
                ! hash_equals((string) $one->seal, $this->seal((int) $one->number, $one->sum, (int) $one->all_lines)) => 'The seal is not ours',
                default => null,
            };
            $broken += $why === null ? 0 : 1;
            DB::table('history_seals')->where('number', $one->number)->update(['checked_at' => now(), 'broken' => $why]);
        }

        return $broken;
    }

    /**
     * New seals after the main key changed. The sums stay, so a sum that somebody kept outside still fits.
     * A seal that was not ours before is not made good: it stays wrong, and the next look says so.
     *
     * @return array{int, int}
     */
    public function move(string $old, string $new): array
    {
        [$moved, $broken, $last] = [0, 0, 0];
        do {
            $some = DB::table('history_seals')->whereNotNull('sum')->where('number', '>', $last)->orderBy('number')->limit(1000)->get(['number', 'sum', 'all_lines', 'seal']);
            foreach ($some as $one) {
                [$number, $sum, $all] = [(int) $one->number, $one->sum, (int) $one->all_lines];
                $last = $number;
                if (hash_equals((string) $one->seal, $this->seal($number, $sum, $all, $new))) {
                    continue;
                }
                if (! hash_equals((string) $one->seal, $this->seal($number, $sum, $all, $old))) {
                    $broken++;

                    continue;
                }
                DB::table('history_seals')->where('number', $number)->update(['seal' => $this->seal($number, $sum, $all, $new)]);
                $moved++;
            }
        } while ($some->count() === 1000);

        return [$moved, $broken];
    }

    /** @return array{lines: int, parts: int, until: string|null, sum: string|null, checked: string|null, unchecked: int, broken: list<array{from: string, to: string, why: string}>} */
    public function state(): array
    {
        $last = DB::table('history_seals')->whereNotNull('sum')->orderByDesc('number')->first();
        $sum = DB::selectOne('SELECT min(checked_at) AS oldest, count(*) FILTER (WHERE checked_at IS NULL) AS open, count(*) AS n FROM history_seals WHERE sum IS NOT NULL');

        return [
            'lines' => (int) ($last->all_lines ?? 0), 'parts' => (int) $sum->n, 'until' => $last === null ? null : Carbon::parse($last->to_at)->toIso8601String(), 'sum' => $last?->sum,
            'checked' => $sum->oldest === null ? null : Carbon::parse($sum->oldest)->toIso8601String(), 'unchecked' => (int) $sum->open,
            'broken' => array_values(DB::table('history_seals')->whereNotNull('broken')->orderBy('number')->limit(20)->get()->map(fn (object $one): array => ['from' => Carbon::parse($one->from_at)->toIso8601String(), 'to' => Carbon::parse($one->to_at)->toIso8601String(), 'why' => $one->broken])->all()),
        ];
    }

    /** Somebody kept a sum outside. Is it still part of our chain? @return string|null The day it is from */
    public function known(string $sum): ?string
    {
        $clean = strtolower((string) preg_replace('/[^0-9a-fA-F]/', '', $sum));
        $at = strlen($clean) < 16 ? null : DB::table('history_seals')->where('sum', 'like', $clean.'%')->value('to_at');

        return $at === null ? null : Carbon::parse($at)->toIso8601String();
    }

    /**
     * For a program of somebody else. Each line has its own print, so that the sums can be made again without us.
     *
     * @return Generator<int, list<string|null>>
     */
    public function lines(Carbon $from, Carbon $to): Generator
    {
        yield ['When', 'Who', 'What', 'About', 'Number', 'Name', 'Before', 'After', 'Why', 'Address', 'Print of this line'];
        $at = [$from->format('Y-m-d H:i:s.vP'), '00000000-0000-0000-0000-000000000000'];
        do {
            $some = DB::select('SELECT id, happened_at, actor_name, action, subject_type, subject_id, subject_name, before::text AS before, after::text AS after, reason, ip_address, '.self::LINE.' AS print FROM history_entries WHERE (happened_at, id) > (?::timestamptz, ?::uuid) AND happened_at <= ? ORDER BY happened_at, id LIMIT 2000', [...$at, $to->format('Y-m-d H:i:s.vP')]);
            foreach ($some as $one) {
                yield array_map($this->plain(...), [$one->happened_at, $one->actor_name, $one->action, $one->subject_type, $one->subject_id, $one->subject_name, $one->before, $one->after, $one->reason, $one->ip_address, $one->print]);
                $at = [$one->happened_at, $one->id];
            }
        } while (count($some) === 2000);
    }

    /** What starts like a sum must not count in a spreadsheet. */
    private function plain(?string $text): ?string
    {
        return $text !== null && preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }

    /** @return array{int, string} How many lines, and one print over all of them */
    private function read(object $part): array
    {
        $row = DB::selectOne('SELECT count(*) AS lines, encode(sha256(coalesce(string_agg(print, \'\' ORDER BY happened_at, id), \'\')::bytea), \'hex\') AS print FROM (SELECT happened_at, id, '.self::LINE.' AS print FROM history_entries WHERE happened_at > ? AND happened_at <= ?) AS x', [$part->from_at, $part->to_at]);

        return [(int) $row->lines, $row->print];
    }

    private function seal(int $number, string $sum, int $all, ?string $key = null): string
    {
        return hash_hmac('sha256', "{$number}:{$sum}:{$all}", $key ?? (string) config('app.key'));
    }
}
