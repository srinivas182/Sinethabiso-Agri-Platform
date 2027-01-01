<?php

namespace App\Platform\Health;

use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Looks at the parts this installation stands on. Each answer says what it means and what to do. */
class Health
{
    public const SCHEDULER_BEAT = 'tshala.beat.scheduler';

    public const WORKER_BEAT = 'tshala.beat.worker';

    public function __construct(private readonly ModuleRegistry $modules) {}

    /** @return list<array{key: string, name: string, ok: bool, text: string, todo: string|null}> */
    public function checks(): array
    {
        return [
            $this->check('database', 'Database', function (): string {
                $start = hrtime(true);
                DB::selectOne('SELECT 1');

                return 'Answers in '.$this->ms($start).' ms';
            }, 'Check that PostgreSQL is running.'),
            $this->check('memory', 'Fast memory', function (): string {
                $start = hrtime(true);
                $value = Str::random(8);
                Cache::put('tshala.health', $value, 10);
                throw_unless(Cache::get('tshala.health') === $value);

                return 'Answers in '.$this->ms($start).' ms';
            }, 'Check that Redis is running.'),
            $this->check('files', 'Files and photos', function (): string {
                $name = 'health/'.Str::uuid().'.txt';
                throw_unless(Storage::put($name, 'ok') && Storage::get($name) === 'ok');
                Storage::delete($name);

                return 'Can be saved and read';
            }, 'Check the storage and its free space.'),
            $this->beat('worker', 'Background jobs', self::WORKER_BEAT, 'Start the worker.', Queue::size()),
            $this->beat('clock', 'Clock for daily jobs', self::SCHEDULER_BEAT, 'Start the scheduler.'),
            $this->check('modules', 'Modules', fn (): string => count($this->modules->all()).' found, and they fit together', 'Read the log for the name of the module.'),
        ];
    }

    /** Only what a web server needs to serve pages. Used by the load balancer. */
    public function isServing(): bool
    {
        $checks = array_column($this->checksFor(['database', 'memory']), 'ok');

        return ! in_array(false, $checks, true);
    }

    /**
     * @param  list<string>  $keys
     * @return list<array{key: string, name: string, ok: bool, text: string, todo: string|null}>
     */
    private function checksFor(array $keys): array
    {
        return array_values(array_filter([
            $this->check('database', 'Database', fn () => (string) DB::scalar('SELECT 1'), ''),
            $this->check('memory', 'Fast memory', fn () => (string) Cache::get('tshala.health', ''), ''),
        ], fn (array $check) => in_array($check['key'], $keys, true)));
    }

    /**
     * @param  callable(): string  $look
     * @return array{key: string, name: string, ok: bool, text: string, todo: string|null}
     */
    private function check(string $key, string $name, callable $look, string $todo): array
    {
        try {
            return ['key' => $key, 'name' => $name, 'ok' => true, 'text' => $look(), 'todo' => null];
        } catch (Throwable $error) {
            report($error);

            return ['key' => $key, 'name' => $name, 'ok' => false, 'text' => 'Does not work', 'todo' => $todo];
        }
    }

    /** @return array{key: string, name: string, ok: bool, text: string, todo: string|null} */
    private function beat(string $key, string $name, string $cacheKey, string $todo, ?int $waiting = null): array
    {
        $last = rescue(fn () => Cache::get($cacheKey), null, false);
        $seen = is_string($last) ? Carbon::parse($last) : null;
        $ok = $seen !== null && $seen->gt(now()->subMinutes(3));
        $text = match (true) {
            $seen === null => 'Not seen yet',
            ! $ok => 'Last seen '.$seen->diffForHumans(),
            $waiting !== null => $waiting === 0 ? 'Working, nothing waits' : "Working, {$waiting} wait",
            default => 'Working',
        };

        return ['key' => $key, 'name' => $name, 'ok' => $ok, 'text' => $text, 'todo' => $ok ? null : $todo];
    }

    private function ms(int $start): string
    {
        return number_format((hrtime(true) - $start) / 1e6, 1);
    }
}
