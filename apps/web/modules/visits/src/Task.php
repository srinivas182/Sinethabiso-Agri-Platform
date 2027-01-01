<?php

namespace Modules\Visits;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Farmers\Farmer;

/**
 * A job: who does what until when.
 *
 * @property string $id
 * @property string $area_id
 * @property string $area_path
 * @property string $kind
 * @property string|null $words
 * @property string|null $farmer_id
 * @property string $for_id
 * @property string $for_name
 * @property Carbon $due_on
 * @property string $given_by_id
 * @property string $given_by
 * @property Carbon|null $done_at
 * @property string|null $done_by
 * @property string|null $answer
 * @property Carbon|null $cancelled_at
 * @property-read Area $area
 * @property-read Farmer|null $farmer
 */
class Task extends Model
{
    use HasUuids;

    /** These are about a farmer. */
    public const WITH_FARMER = ['visit', 'call', 'bring'];

    public const KINDS = [...self::WITH_FARMER, 'repair', 'question', 'other'];

    protected $guarded = [];

    protected $attributes = ['words' => null, 'farmer_id' => null, 'done_at' => null, 'done_by' => null, 'answer' => null, 'cancelled_at' => null];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return BelongsTo<Farmer, $this> */
    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    /** @param Builder<self> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('done_at')->whereNull('cancelled_at');
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'id' => $this->id, 'kind' => $this->kind, 'words' => $this->words, 'for' => $this->for_name, 'due' => $this->due_on->toDateString(), 'by' => $this->given_by,
            'done' => $this->done_at?->toIso8601String(), 'answer' => $this->answer, 'late' => $this->done_at === null && $this->due_on->lt(today()),
            'farmer' => $this->farmer === null ? null : ['id' => $this->farmer->id, 'name' => $this->farmer->name, 'phone' => $this->farmer->phone],
        ];
    }
}
