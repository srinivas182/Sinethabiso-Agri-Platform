<?php

namespace Modules\Market;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a buyer pays for one kg or one egg, from a day on.
 *
 * @property string $id
 * @property string $product
 * @property string $grade
 * @property int $cents
 * @property Carbon $from_on
 * @property string $state
 * @property string $set_by_id
 * @property string $set_by
 * @property string|null $agreed_by
 */
class SalePrice extends Model
{
    use HasUuids;

    protected $table = 'market_prices';

    protected $guarded = [];

    protected $attributes = ['state' => 'asks', 'agreed_by' => null, 'agreed_at' => null, 'why' => null];

    protected function casts(): array
    {
        return ['from_on' => 'date'];
    }
}
