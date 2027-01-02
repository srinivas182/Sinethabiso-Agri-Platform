<?php

namespace Modules\Partners;

use App\Models\User;
use App\Platform\History\History;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Who has a key, and what the key can do. */
class Partners
{
    public function __construct(private readonly History $history, private readonly Address $address) {}

    /**
     * @param  array{name: string, buyer: string|null, may: list<string>, minute: int}  $data
     * @return array{Partner, string} The key is shown once. We keep only its print
     */
    public function add(User $by, array $data): array
    {
        $this->fits($data['may'], $data['buyer']);

        return DB::transaction(function () use ($by, $data): array {
            [$key, $print] = $this->newKey();
            $partner = Partner::create(['name' => trim($data['name']), 'buyer_id' => $data['buyer'], 'may' => $data['may'], 'a_minute' => $data['minute'], ...$print, 'made_by' => $by->name]);
            $this->history->record('partner.added', 'partner', $partner->id, $partner->name, after: ['may' => $partner->may], actor: $by);

            return [$partner, $key];
        });
    }

    /** The old key stops at once. */
    public function change(User $by, Partner $partner): string
    {
        return DB::transaction(function () use ($by, $partner): string {
            [$key, $print] = $this->newKey();
            $partner->update($print);
            $this->history->record('partner.key', 'partner', $partner->id, $partner->name, actor: $by);

            return $key;
        });
    }

    public function stop(User $by, Partner $partner, bool $stop): void
    {
        DB::transaction(function () use ($by, $partner, $stop): void {
            $partner->update(['stopped_at' => $stop ? now() : null]);
            $this->history->record($stop ? 'partner.stopped' : 'partner.opened', 'partner', $partner->id, $partner->name, actor: $by);
        });
    }

    /**
     * @param  list<string>  $steps
     * @return string|null The secret for the signature, shown once. Null when it stays the same
     */
    public function hook(User $by, Partner $partner, string $url, array $steps): ?string
    {
        if ($partner->buyer_id === null) {
            throw new Wrong('Messages are about orders. First choose the buyer of this partner.');
        }
        $this->address->mustBePublic($url);

        return DB::transaction(function () use ($by, $partner, $url, $steps): ?string {
            $hook = Hook::query()->where('partner_id', $partner->id)->lockForUpdate()->first();
            $secret = $hook === null ? 'hook_'.Str::random(40) : null;
            $hook === null
                ? Hook::create(['partner_id' => $partner->id, 'url' => $url, 'steps' => $steps, 'secret' => $secret])
                : $hook->update(['url' => $url, 'steps' => $steps, 'fails' => 0, 'off_at' => null]);
            $this->history->record('partner.hook', 'partner', $partner->id, $partner->name, after: ['to' => parse_url($url, PHP_URL_HOST)], actor: $by);

            return $secret;
        });
    }

    public function dropHook(User $by, Partner $partner): void
    {
        DB::transaction(function () use ($by, $partner): void {
            Hook::query()->where('partner_id', $partner->id)->delete();
            $this->history->record('partner.hook-gone', 'partner', $partner->id, $partner->name, actor: $by);
        });
    }

    public static function find(string $key): ?Partner
    {
        return preg_match('/^tsh_[A-Za-z0-9]{48}$/', $key) === 1 ? Partner::query()->where('key_hash', hash('sha256', $key))->whereNull('stopped_at')->first() : null;
    }

    /** @return array{string, array{key_hash: string, key_end: string, key_at: Carbon}} */
    private function newKey(): array
    {
        $key = 'tsh_'.Str::random(48);

        return [$key, ['key_hash' => hash('sha256', $key), 'key_end' => substr($key, -4), 'key_at' => now()]];
    }

    /** @param list<string> $may */
    private function fits(array $may, ?string $buyer): void
    {
        foreach ($may as $one) {
            if (Partner::MAY[$one][2] && $buyer === null) {
                throw new Wrong('For orders, choose which buyer it is.');
            }
        }
    }
}
