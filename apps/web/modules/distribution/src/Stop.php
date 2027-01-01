<?php

namespace Modules\Distribution;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Nursery\Nursery;

/**
 * Where a car waits for the farmers of a ward, or another nursery.
 *
 * @property string $id
 * @property string $trip_id
 * @property int $turn
 * @property string|null $area_id
 * @property string|null $to_nursery_id
 * @property string $place
 * @property string|null $at_time
 * @property Carbon|null $done_at
 * @property-read Trip $trip
 * @property-read Area|null $area
 * @property-read Nursery|null $toNursery
 * @property-read Collection<int, Allotment> $allotments
 */
class Stop extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'trip_stops';

    protected $guarded = [];

    protected $attributes = ['area_id' => null, 'to_nursery_id' => null, 'at_time' => null, 'done_at' => null];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    /** @return BelongsTo<Trip, $this> */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return BelongsTo<Nursery, $this> */
    public function toNursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class, 'to_nursery_id');
    }

    /** @return HasMany<Allotment, $this> */
    public function allotments(): HasMany
    {
        return $this->hasMany(Allotment::class);
    }
}
