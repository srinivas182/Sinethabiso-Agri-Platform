<?php

namespace Modules\Budgets;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What an area may spend in some months, on one kind or on everything.
 *
 * @property string $id
 * @property string $area_id
 * @property string $area_path
 * @property string $kind
 * @property Carbon $from_on
 * @property Carbon $to_on
 * @property int $cents
 * @property string $state
 * @property string $by_id
 * @property string $by_name
 * @property string|null $agreed_by
 * @property string|null $why
 * @property-read Area $area
 * @property Carbon $created_at
 */
class Budget extends Model
{
    use HasUuids;

    protected $table = 'budgets';

    protected $guarded = [];

    protected $attributes = ['kind' => '', 'state' => 'asks', 'agreed_by' => null, 'why' => null];

    protected function casts(): array
    {
        return ['from_on' => 'date', 'to_on' => 'date'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }
}
