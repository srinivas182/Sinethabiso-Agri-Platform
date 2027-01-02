<?php

namespace Modules\Market;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One car on one day: first it fetches, then it brings.
 *
 * @property string $id
 * @property string $driver_id
 * @property Carbon $day
 * @property string|null $car
 * @property string $state
 * @property array<string, int> $loaded
 * @property string $by_name
 * @property Carbon|null $done_at
 * @property-read User $driver
 * @property-read Collection<int, Order> $orders
 */
class Drive extends Model
{
    use HasUuids;

    protected $table = 'market_drives';

    protected $guarded = [];

    protected $attributes = ['car' => null, 'state' => 'planned', 'loaded' => '{}', 'done_at' => null];

    protected function casts(): array
    {
        return ['day' => 'date', 'loaded' => 'array', 'done_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->orderBy('turn');
    }
}
