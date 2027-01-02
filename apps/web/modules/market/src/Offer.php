<?php

namespace Modules\Market;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A load that buyers can see and book.
 *
 * @property string $number
 * @property string $area_id
 * @property string $area_path
 * @property string $place
 * @property string $product
 * @property array<string, string> $name
 * @property string $picture
 * @property string $unit
 * @property string $grade
 * @property int $total
 * @property int $left
 * @property int $farms
 * @property int $off
 * @property int $cost
 * @property string|null $photo_path
 * @property Carbon $picked_on
 * @property Carbon $good_until
 * @property string $state
 * @property string|null $why
 * @property string $by_name
 * @property Carbon $created_at
 * @property-read Area $area
 */
class Offer extends Model
{
    protected $table = 'market_offers';

    protected $primaryKey = 'number';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected $attributes = ['off' => 0, 'state' => 'open', 'photo_path' => null, 'why' => null];

    protected function casts(): array
    {
        return ['name' => 'array', 'picked_on' => 'date', 'good_until' => 'date'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return array<string, mixed> Without any name of a farmer */
    public function toPage(): array
    {
        return [
            'number' => $this->number, 'name' => $this->name['en'], 'picture' => $this->picture, 'unit' => $this->unit, 'grade' => $this->grade, 'total' => $this->total, 'left' => $this->left, 'farms' => $this->farms, 'off' => $this->off,
            'photo' => $this->photo_path !== null, 'picked' => $this->picked_on->toDateString(), 'until' => $this->good_until->toDateString(), 'state' => $this->state, 'why' => $this->why, 'place' => $this->place, 'ward' => $this->area->name,
        ];
    }
}
