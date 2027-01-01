<?php

namespace Modules\Nursery;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Crops\Crop;

/**
 * How a crop grows in the nursery.
 *
 * @property string $id
 * @property string $crop_id
 * @property int $cells
 * @property int $sprout_days
 * @property int $sprout_percent
 * @property int $ready_days
 * @property int $harden_days
 * @property int $hold_days
 * @property int|null $feed_every
 * @property list<array{key: string, name: string, picture: string, day: int}> $steps
 * @property Carbon|null $published_at
 * @property string|null $checked_by
 * @property-read Crop $crop
 */
class Way extends Model
{
    use HasUuids;

    public const NUMBERS = ['cells', 'sprout_days', 'sprout_percent', 'ready_days', 'harden_days', 'hold_days', 'feed_every', 'steps'];

    protected $table = 'growing_ways';

    protected $guarded = [];

    protected $attributes = ['harden_days' => 0, 'feed_every' => null, 'steps' => '[]', 'published_at' => null, 'checked_by' => null];

    protected function casts(): array
    {
        return ['steps' => 'array', 'published_at' => 'datetime'];
    }

    /** @return BelongsTo<Crop, $this> */
    public function crop(): BelongsTo
    {
        return $this->belongsTo(Crop::class);
    }

    /** @return array<string, mixed> What a batch keeps, so that a later change never moves a batch that grows */
    public function numbers(): array
    {
        return $this->only(self::NUMBERS);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [...$this->numbers(), 'id' => $this->id, 'crop' => $this->crop_id, 'name' => $this->crop->name['en'], 'picture' => $this->crop->picture, 'open' => $this->published_at !== null, 'checkedBy' => $this->checked_by];
    }
}
