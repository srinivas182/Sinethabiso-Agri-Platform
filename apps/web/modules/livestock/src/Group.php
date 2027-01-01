<?php

namespace Modules\Livestock;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Farmers\Farmer;

/**
 * A flock or a pond.
 *
 * @property string $id
 * @property string $farmer_id
 * @property string $kind_id
 * @property string $area_path
 * @property string|null $name
 * @property Carbon $came_on
 * @property Carbon $born_on
 * @property int $came
 * @property int $number
 * @property int $dead
 * @property int $eggs
 * @property string $feed_kg
 * @property int $sold
 * @property string $sold_kg
 * @property Carbon|null $eggs_safe_on
 * @property Carbon|null $meat_safe_on
 * @property list<string> $given
 * @property Carbon|null $ended_on
 * @property string|null $end_reason
 * @property-read Kind $kind
 * @property-read Farmer $farmer
 */
class Group extends Model
{
    use HasUuids;

    /** Why it ended. */
    public const ENDS = ['finished', 'lost', 'mistake'];

    protected $table = 'animal_groups';

    protected $guarded = [];

    protected $attributes = ['name' => null, 'dead' => 0, 'eggs' => 0, 'feed_kg' => 0, 'sold' => 0, 'sold_kg' => 0, 'eggs_safe_on' => null, 'meat_safe_on' => null, 'given' => '[]', 'ended_on' => null, 'end_reason' => null];

    protected function casts(): array
    {
        return ['came_on' => 'date', 'born_on' => 'date', 'eggs_safe_on' => 'date', 'meat_safe_on' => 'date', 'ended_on' => 'date', 'given' => 'array'];
    }

    /** @return BelongsTo<Kind, $this> */
    public function kind(): BelongsTo
    {
        return $this->belongsTo(Kind::class);
    }

    /** @return BelongsTo<Farmer, $this> */
    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    /** The vaccine of the plan that is missing now. After a month it is too late to ask for it. */
    public function due(): ?string
    {
        $age = (int) $this->born_on->diffInDays(today());
        foreach ($this->kind->plan as $one) {
            if ($one['day'] <= $age + 3 && $one['day'] >= $age - 30 && ! in_array($one['name'], $this->given, true)) {
                return $one['name'];
            }
        }

        return null;
    }
}
