<?php

namespace Modules\Distribution;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Nursery\Nursery;

/**
 * One car on one day.
 *
 * @property string $id
 * @property string $nursery_id
 * @property string $area_path
 * @property string $driver_id
 * @property Carbon $day
 * @property string|null $car
 * @property string $state
 * @property array<string, int> $loaded
 * @property string $by_name
 * @property Carbon|null $done_at
 * @property-read Nursery $nursery
 * @property-read User $driver
 * @property-read Collection<int, Stop> $stops
 */
class Trip extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['state' => 'planned', 'loaded' => '{}', 'car' => null, 'done_at' => null];

    protected function casts(): array
    {
        return ['day' => 'date', 'loaded' => 'array', 'done_at' => 'datetime'];
    }

    /** @return BelongsTo<Nursery, $this> */
    public function nursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class);
    }

    /** @return BelongsTo<User, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    /** @return HasMany<Stop, $this> */
    public function stops(): HasMany
    {
        return $this->hasMany(Stop::class)->orderBy('turn');
    }
}
