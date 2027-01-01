<?php

namespace Modules\Nursery;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $area_id
 * @property string $area_path
 * @property string $name
 * @property Carbon|null $closed_at
 * @property-read Area $area
 * @property-read Collection<int, Place> $places
 */
class Nursery extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['closed_at' => null];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return HasMany<Place, $this> */
    public function places(): HasMany
    {
        return $this->hasMany(Place::class)->whereNull('closed_at')->orderBy('created_at')->orderBy('id');
    }
}
