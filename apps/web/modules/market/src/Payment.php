<?php

namespace Modules\Market;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A buyer pays one bill at once.
 *
 * @property string $id
 * @property string $order_id
 * @property string $service
 * @property string|null $ref
 * @property int $cents
 * @property string $state
 * @property string $by_id
 * @property-read Order $order
 */
class Payment extends Model
{
    use HasUuids;

    protected $table = 'market_pays';

    protected $guarded = [];

    protected $attributes = ['state' => 'open', 'ref' => null];

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
