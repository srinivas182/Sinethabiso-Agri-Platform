<?php

namespace Modules\Livestock;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Many deaths on several farms of one ward.
 *
 * @property string $id
 * @property string $area_id
 * @property string $area_path
 * @property string $about
 * @property int $farms
 * @property string|null $done
 * @property string|null $closed_by
 * @property Carbon|null $closed_at
 * @property Carbon $created_at
 * @property-read Area $area
 */
class Alarm extends Model
{
    use HasUuids;

    protected $table = 'animal_alarms';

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

    /**
     * @param  Builder<self>  $query
     * @param  list<string>  $paths
     */
    public function scopeOpenIn(Builder $query, array $paths): void
    {
        $query->whereNull('closed_at')->where(function (Builder $query) use ($paths): void {
            $query->whereRaw('false');
            foreach ($paths as $path) {
                $query->orWhere('area_path', 'like', $path.'%');
            }
        });
    }
}
