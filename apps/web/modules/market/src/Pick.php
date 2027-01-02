<?php

namespace Modules\Market;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Some kilos of one load for one line of an order.
 *
 * @property string $id
 * @property string $line_id
 * @property string $order_id
 * @property string $offer
 * @property int $amount
 * @property int|null $got
 * @property-read Offer $from
 */
class Pick extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'market_picks';

    protected $guarded = [];

    protected $attributes = ['got' => null];

    /** @return BelongsTo<Offer, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(Offer::class, 'offer');
    }
}
