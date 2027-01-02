<?php

namespace Modules\PlatformHq;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One customer: one server, one database, one address.
 *
 * @property string $id
 * @property string $name
 * @property string $address
 * @property string $country
 * @property string|null $contact
 * @property string $channel
 * @property string $state
 * @property int $place
 * @property string|null $code_hash
 * @property Carbon|null $code_until
 * @property string|null $token_hash
 * @property array<string, mixed>|null $facts
 * @property list<string> $trouble
 * @property Carbon|null $seen_at
 * @property Carbon|null $told_at
 */
class Customer extends Model
{
    use HasUuids;

    /** Who gets a release first. @var array<string, array{string, string}> */
    public const CHANNELS = ['test' => ['Test', 'Our own test platform. Gets everything first'], 'few' => ['A few', 'Customers who like to be early'], 'all' => ['Everybody', 'Gets what the others tried']];

    public const PLACES = ['bad' => 0, 'quiet' => 1, 'new' => 2, 'good' => 3, 'stopped' => 4];

    protected $table = 'platform_customers';

    protected $guarded = [];

    protected $attributes = ['contact' => null, 'channel' => 'all', 'state' => 'new', 'place' => 2, 'code_hash' => null, 'code_until' => null, 'token_hash' => null, 'facts' => null, 'trouble' => '[]', 'seen_at' => null, 'told_at' => null];

    protected function casts(): array
    {
        return ['facts' => 'array', 'trouble' => 'array', 'code_until' => 'datetime', 'seen_at' => 'datetime', 'told_at' => 'datetime'];
    }

    /** @return HasMany<Install, $this> */
    public function installs(): HasMany
    {
        return $this->hasMany(Install::class);
    }

    public function number(): int
    {
        return (int) ($this->facts['number'] ?? 0);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        $facts = $this->facts ?? [];

        return [
            'id' => $this->id, 'name' => $this->name, 'address' => $this->address, 'country' => $this->country, 'contact' => $this->contact, 'channel' => $this->channel, 'state' => $this->state, 'trouble' => $this->trouble,
            'seen' => $this->seen_at?->toIso8601String(), 'version' => $facts['version'] ?? null, 'backup' => $facts['backup'] ?? null, 'practice' => $facts['practice'] ?? null, 'freeGb' => $facts['free_gb'] ?? null,
        ];
    }
}
