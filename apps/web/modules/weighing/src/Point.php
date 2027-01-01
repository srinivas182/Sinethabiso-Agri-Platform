<?php

namespace Modules\Weighing;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Where people bring their food.
 *
 * @property string $id
 * @property string $area_id
 * @property string $area_path
 * @property string $name
 * @property Carbon|null $closed_at
 * @property-read Area $area
 */
class Point extends Model
{
    use HasUuids;

    protected $table = 'weigh_points';

    protected $guarded = [];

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
