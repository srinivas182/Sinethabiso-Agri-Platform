<?php

namespace Modules\Nursery;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Crops\Crop;

/**
 * Trays that were sown together and stay together.
 *
 * @property string $id
 * @property string $code
 * @property string $nursery_id
 * @property string $area_path
 * @property string $crop_id
 * @property string|null $variety
 * @property string|null $seed_lot_id
 * @property string|null $parent_id
 * @property Carbon|null $stopped_at
 * @property string|null $place_id
 * @property string $state
 * @property array<string, mixed> $way
 * @property Carbon $sow_on
 * @property Carbon|null $sown_on
 * @property Carbon $ready_on
 * @property Carbon $old_on
 * @property int $trays
 * @property int $seeds
 * @property int $alive
 * @property Carbon|null $counted_on
 * @property Carbon|null $fed_on
 * @property Carbon|null $safe_on
 * @property list<string> $steps_done
 * @property Carbon|null $look_on
 * @property string|null $released_by
 * @property Carbon|null $released_at
 * @property string|null $end_reason
 * @property Carbon|null $ended_at
 * @property-read Nursery $nursery
 * @property-read Crop $crop
 * @property-read Place|null $place
 * @property-read SeedLot|null $lot
 */
class Batch extends Model
{
    use HasUuids;

    public const OPEN = ['planned', 'growing', 'ready'];

    /** The officer may look a few days before the day on the plan. */
    public const LOOK_BEFORE = 5;

    protected $guarded = [];

    protected $attributes = [
        'parent_id' => null, 'stopped_at' => null, 'variety' => null, 'seed_lot_id' => null, 'place_id' => null, 'sown_on' => null, 'counted_on' => null, 'fed_on' => null, 'safe_on' => null, 'steps_done' => '[]', 'look_on' => null, 'released_by' => null, 'released_at' => null, 'end_reason' => null, 'ended_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'way' => 'array', 'steps_done' => 'array', 'sow_on' => 'date', 'sown_on' => 'date', 'ready_on' => 'date', 'old_on' => 'date', 'counted_on' => 'date', 'fed_on' => 'date', 'safe_on' => 'date', 'look_on' => 'date', 'released_at' => 'datetime', 'ended_at' => 'datetime', 'stopped_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Nursery, $this> */
    public function nursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class);
    }

    /** @return BelongsTo<Crop, $this> */
    public function crop(): BelongsTo
    {
        return $this->belongsTo(Crop::class);
    }

    /** @return BelongsTo<Place, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    /** @return BelongsTo<SeedLot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(SeedLot::class, 'seed_lot_id');
    }

    /** @param Builder<self> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('batches.state', self::OPEN);
    }

    public static function newCode(): string
    {
        // Without 0, O, 1, I and L, like the number of a farmer.
        $letters = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        do {
            $code = 'B';
            foreach (range(1, 8) as $place) {
                $code .= ($place % 4 === 1 ? '-' : '').$letters[random_int(0, strlen($letters) - 1)];
            }
        } while (self::where('code', $code)->exists());

        return $code;
    }

    /** How many plants we can count on. Before the first count it is what the seed promises. */
    public function counted(): int
    {
        return match (true) {
            $this->state === 'ready' => $this->alive,
            $this->counted_on !== null => (int) floor($this->alive * Plan::STAY),
            default => (int) floor($this->seeds * ($this->way['sprout_percent'] / 100) * Plan::STAY),
        };
    }

    public function waitsForCheck(): bool
    {
        return $this->state === 'growing' && ($this->look_on ?? $this->ready_on->copy()->subDays(self::LOOK_BEFORE))->lte(today());
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'id' => $this->id, 'code' => $this->code, 'nursery' => $this->nursery_id, 'crop' => $this->crop_id, 'name' => $this->crop->name['en'], 'picture' => $this->crop->picture, 'variety' => $this->variety, 'lot' => $this->seed_lot_id, 'place' => $this->place_id, 'state' => $this->state,
            'way' => $this->way, 'sow' => $this->sow_on->toDateString(), 'sown' => $this->sown_on?->toDateString(), 'ready' => $this->ready_on->toDateString(), 'old' => $this->old_on->toDateString(), 'trays' => $this->trays, 'seeds' => $this->seeds, 'alive' => $this->alive,
            'counted' => $this->counted_on?->toDateString(), 'fed' => $this->fed_on?->toDateString(), 'safe' => $this->safe_on !== null && $this->safe_on->gt(today()) ? $this->safe_on->toDateString() : null, 'done' => $this->steps_done, 'look' => $this->look_on?->toDateString(), 'releasedBy' => $this->released_by,
        ];
    }
}
