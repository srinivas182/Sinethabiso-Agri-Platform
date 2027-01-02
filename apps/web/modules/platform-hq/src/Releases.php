<?php

namespace Modules\PlatformHq;

use App\Platform\Care\Care;
use App\Platform\History\History;
use App\Platform\Settings\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A release comes signed from the computer of a person. Here we only decide who may see it.
 * Whoever breaks into this server can hide a release, but cannot make one: the server of the customer checks the signature itself.
 */
class Releases
{
    /** So long a release shows itself before more customers get it. */
    public const HOURS = 24;

    private const FILE = '#^(compose\.yml|tshala|trust/[a-z0-9-]{1,40}\.pem)$#';

    public function __construct(private readonly Settings $settings, private readonly History $history) {}

    /** @return array<string, array{pem: string, name: string, at: string}> */
    public function keys(): array
    {
        return (array) $this->settings->get('hq.keys', []);
    }

    /** The public half. Without it nobody could tell our release from a wrong one. */
    public function addKey(string $id, string $name, string $pem): void
    {
        if (! preg_match('/^[a-z0-9-]{2,40}$/', $id)) {
            throw new Wrong('Use small letters, numbers and dashes for the short name.');
        }
        if (Signature::key($pem) === null) {
            throw new Wrong('This is no public key. It begins with BEGIN PUBLIC KEY.');
        }
        DB::transaction(function () use ($id, $name, $pem): void {
            $this->settings->put('hq.keys', [...$this->keys(), $id => ['pem' => trim($pem)."\n", 'name' => $name, 'at' => now()->toIso8601String()]]);
            $this->history->record('hq.key', 'release-key', $id, $name);
        });
    }

    public function dropKey(string $id): void
    {
        $keys = $this->keys();
        if (! isset($keys[$id])) {
            return;
        }
        if (count($keys) === 1) {
            throw new Wrong('This is the last key. Add a new one first.');
        }
        DB::transaction(function () use ($keys, $id): void {
            $this->settings->put('hq.keys', array_diff_key($keys, [$id => true]));
            $this->history->record('hq.key-gone', 'release-key', $id, $keys[$id]['name']);
        });
    }

    /** @param string $bundle The file that deploy/make-release.sh made */
    public function add(string $bundle, string $by): Release
    {
        $all = json_decode($bundle, true);
        $text = base64_decode((string) ($all['manifest'] ?? ''), true);
        $says = $text === false ? null : json_decode($text, true);
        if (! is_array($says) || ($says['format'] ?? null) !== 1 || ! is_array($all['signatures'] ?? null) || ! is_array($all['files'] ?? null)) {
            throw new Wrong('This is no release. Choose the file that make-release.sh made.');
        }
        $signatures = array_intersect_key(array_filter($all['signatures'], 'is_string'), $this->keys());
        $good = array_filter($signatures, fn (string $one, string $id): bool => Signature::fits((string) base64_decode($one, true), (string) $text, $this->keys()[$id]['pem']), ARRAY_FILTER_USE_BOTH);
        if ($good === []) {
            throw new Wrong('Nobody we know signed this release.');
        }
        $version = (string) ($says['version'] ?? '');
        $number = Care::number($version);
        if ($number === 0 || $number !== ($says['number'] ?? null)) {
            throw new Wrong('The number of the version is not right.');
        }
        if (! preg_match('#^[a-z0-9][a-z0-9./:_-]{2,200}@sha256:[0-9a-f]{64}$#', (string) ($says['image'] ?? ''))) {
            throw new Wrong('The package has no print. An address alone can be changed by others.');
        }
        $prints = (array) ($says['files'] ?? []);
        if (! isset($prints['compose.yml'], $prints['tshala']) || array_keys($prints) !== array_keys($all['files'])) {
            throw new Wrong('The files do not fit the list.');
        }
        foreach ($all['files'] as $name => $content) {
            if (! preg_match(self::FILE, (string) $name) || hash('sha256', (string) base64_decode((string) $content, true)) !== $prints[$name]) {
                throw new Wrong("The file {$name} is not the one that was signed.");
            }
        }
        $ends = Carbon::parse((string) ($says['ends'] ?? 'yesterday'));
        if ($ends->isPast()) {
            throw new Wrong('This release is too old. Make it again.');
        }
        if (Release::where('number', $number)->exists()) {
            throw new Wrong("Version {$version} is here already. A release never changes, so make a new number.");
        }

        return DB::transaction(function () use ($says, $text, $good, $all, $version, $number, $ends, $by): Release {
            $release = Release::create([
                'number' => $number, 'version' => $version, 'from_number' => (int) ($says['from'] ?? 0), 'urgent' => (bool) ($says['urgent'] ?? false), 'ends_on' => $ends,
                'manifest' => base64_encode((string) $text), 'signatures' => $good, 'files' => $all['files'], 'notes' => array_values(array_filter((array) ($says['notes'] ?? []), 'is_string')), 'made_by' => $by,
            ]);
            $this->history->record('hq.release', 'release', $release->id, $version);

            return $release;
        });
    }

    /** @return array{on: int, back: int, wait: int, hours: int, no: string|null} How it goes with those who get it, and why it cannot go to more yet */
    public function trial(Release $release): array
    {
        $who = Customer::query()->whereIn('channel', $release->channels())->whereNotIn('state', ['stopped', 'new']);
        $on = (clone $who)->whereRaw("(facts->>'number')::bigint >= ?", [$release->number])->count();
        $bad = (clone $who)->whereRaw("(facts->>'number')::bigint >= ?", [$release->number])->where('state', 'bad')->count();
        $back = Install::where('number', $release->number)->where('result', 'back')->distinct()->count('customer_id');
        $hours = $release->stage_at === null ? 0 : (int) $release->stage_at->diffInHours(now(), true);

        return ['on' => $on, 'back' => $back, 'wait' => (clone $who)->count() - $on, 'hours' => $hours, 'no' => match (true) {
            $release->stage === 'ready' || $release->next() === null => null,
            $back > 0 => 'It went back to the old version somewhere. Look there first.',
            $on === 0 => 'Nobody has it yet.',
            $bad > 0 => 'A customer who has it needs help.',
            ! $release->urgent && $hours < self::HOURS => 'Wait one day after each step.',
            default => null,
        }];
    }

    public function step(Release $release): void
    {
        DB::transaction(function () use ($release): void {
            $fresh = Release::whereKey($release->id)->lockForUpdate()->firstOrFail();
            $next = $fresh->next() ?? throw new Wrong('Everybody gets it already.');
            if ($fresh->stage !== $release->stage) {
                throw new Wrong('Somebody did this already.');
            }
            $no = $this->trial($fresh)['no'];
            if ($no !== null) {
                throw new Wrong($no);
            }
            $release->update(['stage' => $next, 'stage_at' => now()]);
            $this->history->record('hq.stage', 'release', $release->id, $release->version, after: ['for' => $next]);
        });
    }

    /** Nobody gets it from now on. Who has it keeps it, until a newer one comes. */
    public function stop(Release $release): void
    {
        DB::transaction(function () use ($release): void {
            $release->update(['stage' => 'stopped', 'stage_at' => now()]);
            $this->history->record('hq.stage', 'release', $release->id, $release->version, after: ['for' => 'nobody']);
        });
    }

    /** The newest one that this customer can take in one step. */
    public function for(Customer $customer): ?Release
    {
        $at = array_search($customer->channel, ['test', 'few', 'all'], true);
        $stages = array_slice(Release::STAGES, 1 + (int) $at);

        return Release::query()->whereIn('stage', $stages)->where('number', '>', $customer->number())->where('from_number', '<=', $customer->number() === 0 ? PHP_INT_MAX : $customer->number())->where('ends_on', '>=', today())->orderByDesc('number')->first();
    }
}
