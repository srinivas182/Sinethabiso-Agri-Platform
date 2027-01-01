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
 * @property string $planting_id
 * @property string $area_path
 * @property string $kind
 * @property string|null $note
 * @property string|null $photo_path
 * @property string|null $answer
 * @property string|null $answered_by
 * @property Carbon|null $answered_at
 * @property Carbon|null $closed_at
 * @property Carbon $created_at
 * @property-read Planting $planting
 * @property-read Farmer $farmer
 */
class Problem extends Model
{
    use HasUuids;

    public const KINDS = ['worms', 'spots', 'dry', 'weeds', 'animals', 'other'];

    /** Made by the system: somebody picked while the spray was still on the food. */
    public const TOO_EARLY = 'too-early';

    protected $table = 'crop_problems';

    protected $guarded = [];

    protected $attributes = ['note' => null, 'photo_path' => null, 'answer' => null, 'answered_by' => null, 'answered_at' => null, 'closed_at' => null];

    protected $hidden = ['photo_path'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @return BelongsTo<Planting, $this> */
    public function planting(): BelongsTo
    {
        return $this->belongsTo(Planting::class);
    }

    /** @return BelongsTo<Farmer, $this> */
    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }
}
