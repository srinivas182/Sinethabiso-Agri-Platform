<?php

namespace Modules\Market;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The same food each week for months, at a price that does not move.
 *
 * @property string $id
 * @property string $number
 * @property string $buyer_id
 * @property string|null $place_id
 * @property string $product
 * @property string $grade
 * @property int $amount
 * @property int $weekday
 * @property Carbon $from_on
 * @property Carbon $to_on
 * @property int|null $cents
 * @property string $state
 * @property string|null $note
 * @property string|null $why
 * @property string|null $set_by_id
 * @property string|null $set_by
 * @property Carbon|null $set_at
 * @property string|null $agreed_by
 * @property string|null $buyer_by
 * @property Carbon|null $buyer_at
 * @property Carbon|null $last_on
 * @property string|null $said
 * @property string $by_name
 * @property Carbon $created_at
 * @property-read Buyer $buyer
 * @property-read Place|null $place
 */
class Contract extends Model
{
    use HasUuids;

    protected $table = 'market_contracts';

    protected $guarded = [];

    protected $attributes = ['state' => 'wanted', 'place_id' => null, 'cents' => null, 'note' => null, 'why' => null, 'set_by_id' => null, 'set_by' => null, 'set_at' => null, 'agreed_by' => null, 'buyer_by' => null, 'buyer_at' => null, 'last_on' => null, 'said' => null];

    protected function casts(): array
    {
        return ['from_on' => 'date', 'to_on' => 'date', 'last_on' => 'date', 'set_at' => 'datetime', 'buyer_at' => 'datetime'];
    }

    /** @return BelongsTo<Buyer, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    /** @return BelongsTo<Place, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    /** How many times the car comes. */
    public function times(): int
    {
        $first = $this->from_on->copy()->addDays(($this->weekday - $this->from_on->dayOfWeekIso + 7) % 7);

        return $first->gt($this->to_on) ? 0 : intdiv((int) $first->diffInDays($this->to_on), 7) + 1;
    }
}
