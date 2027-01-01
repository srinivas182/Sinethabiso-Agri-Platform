<?php

namespace Modules\Budgets;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money that comes in: a sale, or a grant that belongs to others.
 *
 * @property string $id
 * @property string $number
 * @property string $pot
 * @property string $kind
 * @property string $who
 * @property string $what
 * @property int $cents
 * @property Carbon $day
 * @property string $area_id
 * @property string $area_path
 * @property string $state
 * @property Carbon|null $banked_on
 * @property string $by_name
 * @property-read Area $area
 */
class Income extends Model
{
    use HasUuids;

    protected $table = 'incomes';

    protected $guarded = [];

    protected $attributes = ['pot' => 'income', 'state' => 'open', 'banked_on' => null];

    protected function casts(): array
    {
        return ['day' => 'date', 'banked_on' => 'date'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'number' => $this->number, 'pot' => $this->pot, 'kind' => $this->kind, 'who' => $this->who, 'what' => $this->what, 'cents' => $this->cents, 'day' => $this->day->toDateString(), 'area' => $this->area->name, 'state' => $this->state, 'banked' => $this->banked_on?->toDateString(), 'by' => $this->by_name];
    }
}
