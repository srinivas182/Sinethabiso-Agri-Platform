<?php

namespace Modules\Dashboards;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $area_id
 * @property string $product
 * @property string $name
 * @property string $picture
 * @property string $unit
 * @property Carbon $from_on
 * @property Carbon $to_on
 * @property string $amount
 * @property string $set_by
 * @property-read Area $area
 */
class Plan extends Model
{
    use HasUuids;

    /** We look half a year ahead. What comes later is not known, and we say so. */
    public const WEEKS_AHEAD = 26;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['from_on' => 'date', 'to_on' => 'date'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'area' => $this->area_id, 'product' => $this->product, 'name' => $this->name, 'picture' => $this->picture, 'unit' => $this->unit, 'from' => $this->from_on->toDateString(), 'to' => $this->to_on->toDateString(), 'amount' => (float) $this->amount, 'by' => $this->set_by];
    }
}
