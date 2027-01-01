<?php

namespace Modules\Crops;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Farmers\Farmer;

/**
 * @property string $id
 * @property string $farmer_id
 * @property string|null $plot_id
 * @property string $crop_id
 * @property string $area_path
 * @property string|null $variety
 * @property Carbon $planted_on
 * @property int|null $plants
 * @property int $lost
 * @property string $season_kg
 * @property Carbon|null $season_from
 * @property Carbon|null $safe_on
 * @property Carbon|null $ended_on
 * @property string|null $end_reason
 * @property-read Crop $crop
 * @property-read Farmer $farmer
 */
class Planting extends Model
{
    use HasUuids;

    /** Why it ended. */
    public const ENDS = ['finished', 'lost', 'mistake'];

    protected $guarded = [];

    protected $attributes = ['plot_id' => null, 'variety' => null, 'plants' => null, 'lost' => 0, 'season_kg' => 0, 'season_from' => null, 'safe_on' => null, 'ended_on' => null, 'end_reason' => null];

    protected function casts(): array
    {
        return ['planted_on' => 'date', 'season_from' => 'date', 'safe_on' => 'date', 'ended_on' => 'date'];
    }

    /** @return BelongsTo<Crop, $this> */
    public function crop(): BelongsTo
    {
        return $this->belongsTo(Crop::class);
    }

    /** @return BelongsTo<Farmer, $this> */
    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }
}
