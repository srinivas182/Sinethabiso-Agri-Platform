<?php

namespace Modules\Training;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $lesson_id
 * @property string $area_id
 * @property string $area_path
 * @property string $place
 * @property Carbon $on_day
 * @property string|null $at_time
 * @property string|null $trainer_id
 * @property string $trainer_name
 * @property int $came
 * @property Carbon|null $done_at
 * @property Carbon|null $cancelled_at
 * @property Carbon $updated_at
 * @property-read Lesson $lesson
 * @property-read Area $area
 */
class TrainingDay extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['at_time' => null, 'came' => 0, 'done_at' => null, 'cancelled_at' => null];

    protected function casts(): array
    {
        return ['on_day' => 'date', 'done_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * @param  Builder<self>  $query
     * @param  list<string>  $paths
     */
    public function scopeIn(Builder $query, array $paths): void
    {
        Area::below($query, $paths, 'training_days.area_path');
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'id' => $this->id, 'place' => $this->place, 'day' => $this->on_day->toDateString(), 'time' => $this->at_time, 'area' => $this->area->name,
            'trainer' => $this->trainer_name, 'came' => $this->came, 'done' => $this->done_at !== null, 'cancelled' => $this->cancelled_at !== null,
            'lesson' => ['id' => $this->lesson_id, 'name' => $this->lesson->name(), 'picture' => $this->lesson->picture],
        ];
    }
}
