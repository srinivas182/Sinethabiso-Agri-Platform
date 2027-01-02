<?php

namespace App\Platform\Privacy;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * What each module knows about one farmer: how to say it in plain words, and what happens when the farmer wants to be forgotten.
 * A test looks at every table of the database: one that holds farmers and stands in no part fails the build.
 *
 * Parts stay known when a module is off, because its data is still there.
 *
 * @phpstan-type Line array{string, string}
 * @phpstan-type Part array{key: string, name: string, picture: string, tables: list<string>, tell: list<array{string, string}>, erase: Closure(string): void, goes: string|null, stays: string|null, why: string|null, years: int|null}
 */
class PersonData
{
    /** Of one kind. Nobody reads more, and the file says when there is more. */
    public const MOST = 1000;

    /** @var array<string, Part> */
    private array $parts = [];

    /** @var array<string, Closure(string): (string|null)> */
    private array $waits = [];

    /**
     * @param  list<string>  $tables  Every table with rows of a farmer
     * @param  list<array{string, string}>  $tell  A question to the database with one "?" for the farmer, and a sentence with {blanks}
     * @param  Closure(string): void  $erase  Called inside one transaction, after everybody agreed
     * @param  string|null  $goes  What is erased, in words for the farmer
     * @param  string|null  $stays  What stays, without a name
     * @param  string|null  $why  Why it stays
     * @param  int|null  $years  For how long
     */
    public function add(string $key, string $name, string $picture, array $tables, array $tell, Closure $erase, ?string $goes = null, ?string $stays = null, ?string $why = null, ?int $years = null): void
    {
        $this->parts[$key] = compact('key', 'name', 'picture', 'tables', 'tell', 'erase', 'goes', 'stays', 'why', 'years');
    }

    /** @param Closure(string): (string|null) $wait Why this farmer cannot be forgotten yet, like money that is not paid. Null: nothing waits. */
    public function waits(string $key, Closure $wait): void
    {
        $this->waits[$key] = $wait;
    }

    /** @return array<string, Part> */
    public function parts(): array
    {
        return $this->parts;
    }

    /** @return list<string> */
    public function reasonsToWait(string $farmer): array
    {
        return array_values(array_filter(array_map(fn (Closure $wait): ?string => $wait($farmer), $this->waits)));
    }

    /** @return list<array{key: string, name: string, picture: string, lines: list<string>, more: bool}> Everything in plain words */
    public function of(string $farmer, int $most = self::MOST): array
    {
        $all = [];
        foreach ($this->parts as $part) {
            $lines = [];
            $more = false;
            foreach ($part['tell'] as [$sql, $sentence]) {
                $rows = DB::select($sql.' LIMIT '.($most + 1), [$farmer]);
                $more = $more || count($rows) > $most;
                foreach (array_slice($rows, 0, $most) as $row) {
                    $lines[] = self::say($sentence, (array) $row);
                }
            }
            $all[] = ['key' => $part['key'], 'name' => $part['name'], 'picture' => $part['picture'], 'lines' => array_values(array_filter($lines)), 'more' => $more];
        }

        return $all;
    }

    /** Erases what goes, and empties what must stay. */
    public function erase(string $farmer): void
    {
        foreach ($this->parts as $part) {
            $part['erase']($farmer);
        }
    }

    /**
     * "{crop}, {plants} plants[, planted on {day}]": what stands in brackets disappears when a blank in it is empty.
     *
     * @param  array<string, mixed>  $row
     */
    public static function say(string $sentence, array $row): string
    {
        $fill = function (string $part, bool $may) use ($row): ?string {
            $empty = false;
            $text = (string) preg_replace_callback('/\{(\w+)\}/', function (array $one) use ($row, &$empty): string {
                $value = $row[$one[1]] ?? null;
                $empty = $empty || $value === null || $value === '';

                return is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value;
            }, $part);

            return $may && $empty ? null : $text;
        };
        $text = (string) preg_replace_callback('/\[([^\]]*)\]/', fn (array $one): string => $fill($one[1], true) ?? '', $sentence);

        return trim((string) $fill($text, false));
    }
}
