<?php

namespace Modules\Nursery;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Crops\Crop;

/**
 * One delivery of seed, with the number that is on the packet.
 *
 * @property string $id
 * @property string $nursery_id
 * @property string $crop_id
 * @property string|null $variety
 * @property string|null $supplier
 * @property string $number
 * @property int $seeds
 * @property int $left
 * @property int|null $percent
 * @property Carbon|null $best_before
 * @property string $by_name
 * @property Carbon|null $closed_at
 * @property Carbon $created_at
 * @property-read Crop $crop
 * @property-read Nursery $nursery
 */
class SeedLot extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['variety' => null, 'supplier' => null, 'percent' => null, 'best_before' => null, 'closed_at' => null];

    protected function casts(): array
    {
        return ['best_before' => 'date', 'closed_at' => 'datetime'];
    }

    /** @return BelongsTo<Crop, $this> */
    public function crop(): BelongsTo
    {
        return $this->belongsTo(Crop::class);
    }

    /** @return BelongsTo<Nursery, $this> */
    public function nursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'id' => $this->id, 'nursery' => $this->nursery_id, 'crop' => $this->crop_id, 'name' => $this->crop->name['en'], 'picture' => $this->crop->picture, 'variety' => $this->variety, 'supplier' => $this->supplier, 'number' => $this->number,
            'seeds' => $this->seeds, 'left' => $this->left, 'percent' => $this->percent, 'best' => $this->best_before?->toDateString(), 'old' => $this->best_before !== null && $this->best_before->lt(today()), 'came' => $this->created_at->toDateString(),
        ];
    }
}
