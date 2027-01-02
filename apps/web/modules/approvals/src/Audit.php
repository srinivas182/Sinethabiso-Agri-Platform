<?php

namespace Modules\Approvals;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The auditor looks at a part of the country for some time.
 *
 * @property string $id
 * @property string $name
 * @property string $area_id
 * @property string $area_path
 * @property Carbon $from_on
 * @property Carbon $to_on
 * @property string $state
 * @property string|null $words
 * @property string $by_id
 * @property string $by_name
 * @property Carbon|null $closed_at
 * @property Carbon $created_at
 * @property-read Area $area
 */
class Audit extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['state' => 'open', 'words' => null, 'closed_at' => null];

    protected function casts(): array
    {
        return ['from_on' => 'date', 'to_on' => 'date', 'closed_at' => 'datetime'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return HasMany<Sample, $this> */
    public function samples(): HasMany
    {
        return $this->hasMany(Sample::class);
    }

    /** @return HasMany<Point, $this> */
    public function points(): HasMany
    {
        return $this->hasMany(Point::class);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'area' => $this->area->name, 'from' => $this->from_on->toDateString(), 'to' => $this->to_on->toDateString(), 'open' => $this->state === 'open', 'words' => $this->words, 'by' => $this->by_name, 'closed' => $this->closed_at?->toDateString()];
    }
}
