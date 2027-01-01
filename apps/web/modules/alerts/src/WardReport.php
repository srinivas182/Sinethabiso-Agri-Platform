<?php

namespace Modules\Alerts;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $area_id
 * @property string $area_path
 * @property Carbon $week
 * @property array<string, int|float> $numbers
 * @property string $state
 * @property string|null $good
 * @property string|null $need
 * @property string $made_by
 * @property Carbon $made_at
 * @property string|null $read_by
 * @property Carbon|null $read_at
 * @property string|null $answer
 * @property-read Area $area
 */
class WardReport extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected $attributes = ['good' => null, 'need' => null, 'read_by' => null, 'read_at' => null, 'answer' => null];

    protected function casts(): array
    {
        return ['week' => 'date', 'numbers' => 'array', 'made_at' => 'datetime', 'read_at' => 'datetime'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'week' => $this->week->toDateString(), 'state' => $this->state, 'good' => $this->good, 'need' => $this->need, 'by' => $this->made_by, 'at' => $this->made_at->toIso8601String(), 'readBy' => $this->read_by, 'answer' => $this->answer];
    }
}
