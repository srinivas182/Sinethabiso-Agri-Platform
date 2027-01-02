<?php

namespace Modules\Market;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Another door of a buyer. It never changes: a new address is a new place, so old orders stay true.
 *
 * @property string $id
 * @property string $buyer_id
 * @property string $name
 * @property string $address
 * @property string $area_id
 * @property string $area_path
 * @property Carbon|null $closed_at
 * @property-read Area $area
 */
class Place extends Model
{
    use HasUuids;

    protected $table = 'buyer_places';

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
}
