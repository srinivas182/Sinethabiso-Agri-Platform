<?php

namespace Modules\Distribution;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Farmers\Farmer;

/**
 * @property string $id
 * @property string $farmer_id
 * @property string $area_id
 * @property string $area_path
 * @property string $thing
 * @property Carbon $week
 * @property int $asked
 * @property string $state
 * @property string $by_name
 * @property-read Farmer $farmer
 */
class Wish extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['state' => 'open'];

    protected function casts(): array
    {
        return ['week' => 'date'];
    }

    /** @return BelongsTo<Farmer, $this> */
    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }
}
