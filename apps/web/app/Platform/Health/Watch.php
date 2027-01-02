<?php

namespace App\Platform\Health;

use App\Models\User;
use App\Platform\Brand\Brand;
use App\Platform\Mail\Mail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * What goes wrong while people work: faults, slow pages, and jobs that wait. Counted for each hour, without names and without what somebody typed.
 * The owner gets one letter when something stays wrong, and one when it is good again.
 */
class Watch
{
    /** A page that takes longer is slow for a person who waits. */
    public const SLOW = 2000;

    private const KEEP = 90000;

    /** Never throws: who watches must not break the page. */
    public function fault(Throwable $fault): void
    {
        rescue(function () use ($fault): void {
            $this->count('faults');
            // Where it happened, never the message: it could hold a name or a number.
            $place = class_basename($fault).' in '.str_replace(base_path().'/', '', $fault->getFile()).':'.$fault->getLine();
            $all = (array) Cache::get('watch.places', []);
            $all[$place] = ['n' => ($all[$place]['n'] ?? 0) + 1, 'at' => now()->toIso8601String()];
            uasort($all, fn (array $one, array $other): int => $other['at'] <=> $one['at']);
            Cache::put('watch.places', array_slice($all, 0, 10, true), self::KEEP);
        }, null, false);
    }

    public function page(string $address, float $ms): void
    {
        rescue(function () use ($address, $ms): void {
            $this->count('pages');
            if ($ms > self::SLOW) {
                $this->count('slow');
                $all = (array) Cache::get('watch.slow', []);
                $all[$address] = ['n' => ($all[$address]['n'] ?? 0) + 1, 'ms' => max((int) $ms, $all[$address]['ms'] ?? 0)];
                uasort($all, fn (array $one, array $other): int => $other['n'] <=> $one['n']);
                Cache::put('watch.slow', array_slice($all, 0, 10, true), self::KEEP);
            }
        }, null, false);
    }

    private function count(string $what): void
    {
        $key = "watch.{$what}:".now()->format('YmdH');
        Cache::add($key, 0, self::KEEP);
        Cache::increment($key);
    }

    /** In this hour and the one before */
    private function lately(string $what): int
    {
        return (int) Cache::get("watch.{$what}:".now()->format('YmdH'), 0) + (int) Cache::get("watch.{$what}:".now()->subHour()->format('YmdH'), 0);
    }

    /** @return list<array{key: string, name: string, ok: bool, text: string, todo: string|null}> */
    public function checks(): array
    {
        $faults = $this->lately('faults');
        $pages = $this->lately('pages');
        $slow = $this->lately('slow');
        $tries = $this->lately('tries');
        $waits = (int) Cache::get(WorkerBeat::LAG, 0);
        $jobs = (int) rescue(fn () => Queue::size(), 0, false);
        $failed = (int) rescue(fn () => DB::table('failed_jobs')->where('failed_at', '>', now()->subDay())->count(), 0, false);
        $one = fn (string $key, string $name, bool $ok, string $good, string $bad, string $todo): array => ['key' => $key, 'name' => $name, 'ok' => $ok, 'text' => $ok ? $good : $bad, 'todo' => $ok ? null : $todo];

        return [
            $one('faults', 'Faults', $faults < 10, $faults === 0 ? 'None in two hours' : "{$faults} in two hours", "{$faults} in two hours", 'Our team looks at the places below.'),
            // One slow page means nothing. One in fifty does.
            $one('slow', 'Speed', $slow < 20 || $slow * 50 < $pages, $slow === 0 ? 'No slow page in two hours' : "{$slow} slow of {$pages} pages", "{$slow} slow of {$pages} pages", 'Look which pages, below. Maybe the server is too small.'),
            $one('queue', 'Jobs that wait', $waits < 300 && $failed < 20, $jobs === 0 ? 'Nothing waits' : "{$jobs} wait, for ".max(1, $waits).' seconds', $failed >= 20 ? "{$failed} did not work since yesterday" : "{$jobs} wait, for ".intdiv($waits, 60).' minutes', $failed >= 20 ? 'Look in the log of the worker.' : 'Start one more worker.'),
            $one('tries', 'Strangers at the door', $tries < 50, $tries === 0 ? 'Nobody tries passwords' : "{$tries} accounts were tried too often", "{$tries} accounts were tried too often", 'Somebody tries many passwords. Ask everybody to turn on the second step.'),
        ];
    }

    /** @return array{faults: list<array{place: string, n: int, at: string}>, slow: list<array{place: string, n: int, ms: int}>} */
    public function places(): array
    {
        $rows = fn (string $key): array => array_map(fn (string $place, array $one): array => ['place' => $place, ...$one], array_keys((array) Cache::get($key, [])), array_values((array) Cache::get($key, [])));

        return ['faults' => $rows('watch.places'), 'slow' => $rows('watch.slow')];
    }

    /** Called every ten minutes. Two looks in a row must say the same, so that a restart writes no letter. */
    public function look(Health $health, Mail $mail, Brand $brand): ?string
    {
        $broken = array_values(array_filter([...$health->checks(), ...$this->checks()], fn (array $one): bool => ! $one['ok']));
        $keys = implode(',', array_column($broken, 'key'));
        $before = (string) Cache::get('watch.before', '');
        $told = (string) Cache::get('watch.told', '');
        Cache::put('watch.before', $keys, self::KEEP);
        if ($keys !== $before || $keys === $told || ! $mail->ready()) {
            return null;
        }
        $name = $brand->get()['name'];
        $title = $broken === [] ? "{$name}: everything works again" : "{$name}: {$broken[0]['name']} needs help";
        $text = $broken === [] ? 'All parts work again. You need to do nothing.' : implode("\n", array_map(fn (array $one): string => "{$one['name']}: {$one['text']}. {$one['todo']}", $broken));
        foreach (User::query()->where('is_owner', true)->whereNull('blocked_at')->whereNotNull('email')->limit(20)->get() as $one) {
            try {
                $mail->send((string) $one->email, $one->name, $title, '<p style="font:18px/1.5 sans-serif">'.nl2br(e($text)).'</p><p><a href="'.e(url('/hq/health')).'">'.e(url('/hq/health')).'</a></p>', $text."\n\n".url('/hq/health'));
            } catch (Throwable $problem) {
                Log::error('The letter about the health did not go out', ['why' => $problem->getMessage()]);

                return null;
            }
        }
        Cache::put('watch.told', $keys, 86400 * 30);

        return $title;
    }
}
