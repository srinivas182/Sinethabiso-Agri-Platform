<?php

namespace Modules\Nursery;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $nursery_id
 * @property string $name
 * @property string $kind
 * @property int|null $trays
 * @property Carbon|null $watered_on
 * @property Carbon|null $closed_at
 * @property-read Nursery $nursery
 */
class Place extends Model
{
    use HasUuids;

    /** From warm to outside. */
    public const KINDS = ['warm', 'tunnel', 'shade', 'open'];

    /** Here seedlings get strong before they leave. */
    public const OUTSIDE = ['shade', 'open'];

    protected $table = 'nursery_places';

    protected $guarded = [];

    protected $attributes = ['trays' => null, 'watered_on' => null, 'closed_at' => null];

    protected function casts(): array
    {
        return ['watered_on' => 'date', 'closed_at' => 'datetime'];
    }

    /** @return BelongsTo<Nursery, $this> */
    public function nursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'nursery' => $this->nursery_id, 'name' => $this->name, 'kind' => $this->kind, 'trays' => $this->trays, 'watered' => $this->watered_on?->toDateString()];
    }
}
