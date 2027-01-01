<?php

namespace Modules\Budgets;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Money that goes from one pot into another one.
 *
 * @property string $id
 * @property string $from_pot
 * @property string $to_pot
 * @property int $cents
 * @property string $reason
 * @property string $state
 * @property string $by_id
 * @property string $by_name
 * @property string|null $agreed_by
 * @property Carbon|null $out_on
 * @property Carbon|null $in_on
 * @property Carbon $created_at
 */
class Move extends Model
{
    use HasUuids;

    protected $table = 'pot_moves';

    protected $guarded = [];

    protected $attributes = ['state' => 'asks', 'agreed_by' => null, 'out_on' => null, 'in_on' => null];

    protected function casts(): array
    {
        return ['out_on' => 'date', 'in_on' => 'date'];
    }
}
