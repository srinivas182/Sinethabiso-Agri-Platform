<?php

namespace Modules\Weighing;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Food that leaves together.
 *
 * @property string $number
 * @property string $area_id
 * @property string $area_path
 * @property string|null $point_id
 * @property string $product
 * @property array<string, string> $name
 * @property string $picture
 * @property string $unit
 * @property string $grade
 * @property string $net
 * @property int $slips
 * @property int $farms
 * @property string $by_name
 * @property Carbon $created_at
 * @property-read Area $area
 * @property-read Point|null $point
 */
class Lot extends Model
{
    protected $primaryKey = 'number';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['name' => 'array', 'net' => 'decimal:2'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return BelongsTo<Point, $this> */
    public function point(): BelongsTo
    {
        return $this->belongsTo(Point::class);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'number' => $this->number, 'day' => $this->created_at->toDateString(), 'name' => $this->name['en'], 'picture' => $this->picture, 'unit' => $this->unit, 'grade' => $this->grade, 'net' => (float) $this->net,
            'slips' => $this->slips, 'farms' => $this->farms, 'by' => $this->by_name,
        ];
    }
}
