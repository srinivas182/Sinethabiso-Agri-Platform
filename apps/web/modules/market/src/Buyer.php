<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A shop, a school or a kitchen that buys.
 *
 * @property string $id
 * @property string $name
 * @property string $kind
 * @property string|null $phone
 * @property string $address
 * @property string $area_id
 * @property string $area_path
 * @property int $limit_cents
 * @property int|null $asks_cents
 * @property string|null $asks_by_id
 * @property string|null $asks_by
 * @property Carbon|null $asks_at
 * @property string|null $limit_by
 * @property int $days
 * @property int $credit_cents
 * @property string $state
 * @property-read Area $area
 */
class Buyer extends Model
{
    use HasUuids;

    /** key => [name, how a farmer hears about it, picture] */
    public const KINDS = [
        'shop' => ['Shop', 'A shop', 'shop'], 'super' => ['Supermarket', 'A supermarket', 'crate'], 'school' => ['School', 'A school', 'board'], 'kitchen' => ['Kitchen or restaurant', 'A kitchen', 'hands'],
        'care' => ['Hospital or home', 'A hospital or a home', 'house'], 'street' => ['Street seller', 'A street seller', 'sun'], 'factory' => ['Factory', 'A factory', 'truck'],
    ];

    protected $guarded = [];

    protected $attributes = ['limit_cents' => 0, 'asks_cents' => null, 'credit_cents' => 0, 'days' => 7, 'state' => 'open', 'limit_by' => null, 'asks_by' => null, 'asks_by_id' => null, 'asks_at' => null];

    protected function casts(): array
    {
        return ['asks_at' => 'datetime'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'buyer_people');
    }
}
