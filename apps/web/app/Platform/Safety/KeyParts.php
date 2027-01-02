<?php

namespace App\Platform\Safety;

use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;

/**
 * Everything that was made with the main key of this installation. When the key must change, each part is made again.
 * A test looks at every model: a locked column that stands in no part fails the build.
 *
 * Each part can be stopped in the middle and started again. What is done already stays as it is.
 */
class KeyParts
{
    private const STEP = 500;

    /** @var array<string, array{columns: list<string>, prints: (Closure(array<string, string|null>, object, string): array<string, string>)|null}> */
    private array $tables = [];

    /** @var array<string, Closure(string, string): array{int, int}> */
    private array $steps = [];

    /** @var list<Closure(): (string|null)> */
    private array $waits = [];

    /**
     * @param  string  $table  Its key is a uuid with the name "id"
     * @param  list<string>  $columns  Locked columns
     * @param  (Closure(array<string, string|null>, object, string): array<string, string>)|null  $prints  Gets the open words, the row and the new key. Gives columns that hold a print of them
     */
    public function locked(string $table, array $columns, ?Closure $prints = null): void
    {
        $this->tables[$table] = ['columns' => $columns, 'prints' => $prints];
    }

    /** @param Closure(string, string): array{int, int} $step Gets the old and the new key. Gives how many were made again, and how many were wrong before */
    public function step(string $name, Closure $step): void
    {
        $this->steps[$name] = $step;
    }

    /** @param Closure(): (string|null) $wait What must be finished first, in words. Null: nothing */
    public function waits(Closure $wait): void
    {
        $this->waits[] = $wait;
    }

    /** @return array<string, list<string>> */
    public function tables(): array
    {
        return array_map(fn (array $one): array => $one['columns'], $this->tables);
    }

    /** @return list<string> */
    public function reasonsToWait(): array
    {
        return array_values(array_filter(array_map(fn (Closure $wait): ?string => $wait(), $this->waits)));
    }

    /**
     * @param  string  $old  The keys as they stand in the settings of the server
     * @return array<string, array{int, int}> Name of the part => made again, and could not be read
     */
    public function move(string $old, string $new): array
    {
        $done = [];
        // First what compares with a print, as long as the old prints are there.
        foreach ($this->steps as $name => $step) {
            $done[$name] = $step($old, $new);
        }
        foreach ($this->tables as $table => $part) {
            $done[$table] = $this->table($table, $part['columns'], $part['prints'], $old, $new);
        }

        return $done;
    }

    /**
     * @param  list<string>  $columns
     * @return array{int, int}
     */
    private function table(string $table, array $columns, ?Closure $prints, string $old, string $new): array
    {
        $cipher = (string) config('app.cipher');
        [$before, $after] = [new Encrypter(self::plain($old), $cipher), new Encrypter(self::plain($new), $cipher)];
        [$moved, $broken, $last] = [0, 0, '00000000-0000-0000-0000-000000000000'];
        while (true) {
            $next = DB::transaction(function () use ($table, $columns, $prints, $before, $after, $new, $last, &$moved, &$broken): ?string {
                $rows = DB::table($table)->where('id', '>', $last)->where(fn ($query) => array_map(fn (string $one) => $query->orWhereNotNull($one), $columns))->orderBy('id')->limit(self::STEP)->lockForUpdate()->get();
                $all = [];
                foreach ($rows as $row) {
                    $open = [];
                    $change = [];
                    foreach ($columns as $column) {
                        $open[$column] = null;
                        if ($row->$column === null) {
                            continue;
                        }
                        try {
                            $open[$column] = $after->decryptString($row->$column);
                        } catch (DecryptException) {
                            try {
                                $open[$column] = $before->decryptString($row->$column);
                                $change[$column] = $after->encryptString($open[$column]);
                            } catch (DecryptException) {
                                $broken++;

                                continue 2;
                            }
                        }
                    }
                    if ($change !== []) {
                        $all[$row->id] = [...$change, ...($prints === null ? [] : $prints($open, $row, $new))];
                    }
                }
                $this->write($table, $all);
                $moved += count($all);

                return $rows->count() < self::STEP ? null : $rows->last()->id;
            });
            if ($next === null) {
                return [$moved, $broken];
            }
            $last = $next;
        }
    }

    /** A print uses the key as it is written, and a lock uses what it means. */
    private static function plain(string $key): string
    {
        return str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7), true) : $key;
    }

    /**
     * Many rows with one question to the database.
     *
     * @param  array<string, array<string, string>>  $all
     */
    private function write(string $table, array $all): void
    {
        $same = [];
        foreach ($all as $id => $row) {
            ksort($row);
            $same[implode(',', array_keys($row))][$id] = $row;
        }
        foreach ($same as $names => $rows) {
            $names = explode(',', $names);
            $set = implode(', ', array_map(fn (string $one): string => "\"{$one}\" = v.\"{$one}\"", $names));
            $list = implode(', ', array_map(fn (string $one): string => "\"{$one}\"", $names));
            $one = '(?::uuid'.str_repeat(', ?', count($names)).')';
            $values = [];
            foreach ($rows as $id => $row) {
                array_push($values, $id, ...array_values($row));
            }
            DB::update("UPDATE \"{$table}\" AS t SET {$set} FROM (VALUES ".implode(', ', array_fill(0, count($rows), $one)).") AS v(id, {$list}) WHERE t.id = v.id", $values);
        }
    }
}
