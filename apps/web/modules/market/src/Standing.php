<?php

namespace Modules\Market;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The same thing each week, until the buyer says stop.
 *
 * @property string $id
 * @property string $buyer_id
 * @property string $product
 * @property string $grade
 * @property int $amount
 * @property int $weekday
 * @property Carbon|null $last_on
 * @property string|null $said
 * @property Carbon|null $ended_at
 * @property string $by_name
 * @property Carbon $created_at
 * @property-read Buyer $buyer
 */
class Standing extends Model
{
    use HasUuids;

    protected $table = 'market_standing';

    protected $guarded = [];

    protected $attributes = ['last_on' => null, 'said' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['last_on' => 'date', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Buyer, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }
}
