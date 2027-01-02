<?php

namespace App\Platform\Care;

use App\Platform\Health\Health;
use App\Platform\Modules\ModuleManager;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Settings\Settings;
use Illuminate\Support\Carbon;

/**
 * Updates and backups of this installation. The work is done by the caretaker, a small program on the server (deploy/tshala).
 * It asks here what the customer wants, and writes down here what it did. Nobody from outside can order it to do anything.
 */
class Care
{
    /** So long an update can wait. After that an old version would be a danger. */
    public const MOST_DAYS = 14;

    public function __construct(private readonly Settings $settings, private readonly Health $health, private readonly ModuleRegistry $registry, private readonly ModuleManager $modules) {}

    /** 0.22.1 becomes 22001, so that two versions can be compared. 1.0.0-rc.2 comes just before 1.0.0. */
    public static function number(string $version): int
    {
        if (! preg_match('/^(\d{1,3})\.(\d{1,3})\.(\d{1,3})(?:-rc\.(\d{1,2}))?$/', $version, $part)) {
            return 0;
        }

        return (int) $part[1] * 1_000_000 + (int) $part[2] * 1000 + (int) $part[3] - (isset($part[4]) ? 100 - (int) $part[4] : 0);
    }

    /** @return array{from: int, hold: string|null, now: bool} When an update may come */
    public function wish(): array
    {
        $wish = (array) $this->settings->get('care.wish', []);

        return ['from' => (int) ($wish['from'] ?? 1), 'hold' => $wish['hold'] ?? null, 'now' => (bool) ($wish['now'] ?? false)];
    }

    /** @param array{from?: int, hold?: string|null, now?: bool} $change */
    public function want(array $change): void
    {
        $this->settings->put('care.wish', [...$this->wish(), ...$change]);
    }

    /** May an update come at this moment? @return 'now'|'window'|'hold'|'later' */
    public function go(): string
    {
        $wish = $this->wish();
        $here = now()->timezone((string) config('tshala.zone'));

        return match (true) {
            $wish['now'] => 'now',
            $wish['hold'] !== null && $here->toDateString() <= $wish['hold'] => 'hold',
            ($here->hour - $wish['from'] + 24) % 24 < 3 => 'window',
            default => 'later',
        };
    }

    /**
     * What the caretaker tells our team: if the parts work, and never anything about a person or a number of farmers.
     *
     * @return array{version: string, number: int, build: string, modules: list<string>, checks: list<array{key: string, ok: bool}>, go: string, hold: string|null}
     */
    public function facts(): array
    {
        return [
            'version' => (string) config('tshala.version'), 'number' => self::number((string) config('tshala.version')), 'build' => (string) config('tshala.build'),
            'modules' => array_values(array_filter(array_keys($this->registry->all()), fn (string $key): bool => $this->modules->isOn($key) && ! $this->registry->find($key)->isExtension)),
            'checks' => array_map(fn (array $one): array => ['key' => $one['key'], 'ok' => $one['ok']], $this->health->checks()),
            'go' => $this->go(), 'hold' => $this->wish()['hold'],
        ];
    }

    /**
     * What the caretaker did. Only the keys that it sends are changed.
     *
     * @param  array<string, mixed>  $note
     */
    public function note(array $note): void
    {
        $known = (array) $this->settings->get('care.note', []);
        $kept = array_intersect_key($note, array_flip(['backup', 'practice', 'last', 'news', 'free_gb', 'hq_at', 'restored']));
        if (isset($note['last'])) {
            $this->want(['now' => false]);
        }
        $this->settings->put('care.note', [...$known, ...$kept, 'at' => now()->toIso8601String()]);
    }

    /** @return array<string, mixed> */
    public function noted(): array
    {
        return (array) $this->settings->get('care.note', []);
    }

    /** One line for the page Health, and for the list of what is missing at the start. */
    public function backupIsFresh(): bool
    {
        $at = $this->noted()['backup']['at'] ?? null;

        return is_string($at) && Carbon::parse($at)->gt(now()->subHours(30));
    }
}
