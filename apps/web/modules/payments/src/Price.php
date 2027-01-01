<?php

namespace Modules\Payments;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $product
 * @property string $grade
 * @property int $cents
 * @property Carbon $from_on
 * @property string $state
 * @property string $set_by_id
 * @property string $set_by
 * @property string|null $agreed_by
 * @property Carbon|null $agreed_at
 * @property string|null $why
 */
class Price extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['state' => 'asks', 'agreed_by' => null, 'agreed_at' => null, 'why' => null];

    protected function casts(): array
    {
        return ['from_on' => 'date', 'agreed_at' => 'datetime'];
    }
}
