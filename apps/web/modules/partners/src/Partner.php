<?php

namespace Modules\Partners;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Modules\Market\Buyer;

/**
 * A computer of somebody else.
 *
 * @property string $id
 * @property string $name
 * @property string|null $buyer_id
 * @property list<string> $may
 * @property string $key_hash
 * @property string $key_end
 * @property Carbon $key_at
 * @property int $a_minute
 * @property Carbon|null $stopped_at
 * @property string $made_by
 * @property Carbon|null $last_at
 * @property-read Buyer|null $buyer
 * @property-read Hook|null $hook
 */
class Partner extends Model
{
    use HasUuids;

    /** key => [name, what it can do, needs a buyer] */
    public const MAY = [
        'stock' => ['See the food', 'What is there, the prices and what comes', false], 'orders' => ['See the orders', 'Only of this buyer', true],
        'book' => ['Order', 'Book and cancel for this buyer', true], 'trace' => ['See where food comes from', 'Loads, wards, sprays. Never a name', false],
    ];

    protected $guarded = [];

    protected $hidden = ['key_hash'];

    protected $attributes = ['buyer_id' => null, 'a_minute' => 60, 'stopped_at' => null, 'last_at' => null];

    protected function casts(): array
    {
        return ['may' => 'array', 'key_at' => 'datetime', 'stopped_at' => 'datetime', 'last_at' => 'datetime'];
    }

    /** @return BelongsTo<Buyer, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    /** @return HasOne<Hook, $this> */
    public function hook(): HasOne
    {
        return $this->hasOne(Hook::class);
    }
}
