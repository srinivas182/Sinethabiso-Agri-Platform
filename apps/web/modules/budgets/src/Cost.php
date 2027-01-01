<?php

namespace Modules\Budgets;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Something that the programme spent money on.
 *
 * @property string $id
 * @property string $number
 * @property string $pot
 * @property string $kind
 * @property string $what
 * @property int $cents
 * @property Carbon $day
 * @property string $area_id
 * @property string $area_path
 * @property string $paid
 * @property string|null $photo_path
 * @property string $state
 * @property bool $big
 * @property string|null $why
 * @property string $by_id
 * @property string $by_name
 * @property string|null $agreed_by
 * @property Carbon|null $agreed_at
 * @property Carbon|null $banked_on
 * @property Carbon $created_at
 * @property-read Area $area
 */
class Cost extends Model
{
    use HasUuids;

    protected $table = 'costs';

    protected $guarded = [];

    protected $attributes = ['pot' => 'costs', 'paid' => 'company', 'photo_path' => null, 'state' => 'asks', 'big' => false, 'why' => null, 'agreed_by' => null, 'agreed_at' => null, 'banked_on' => null];

    protected function casts(): array
    {
        return ['day' => 'date', 'big' => 'boolean', 'agreed_at' => 'datetime', 'banked_on' => 'date'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'number' => $this->number, 'pot' => $this->pot, 'kind' => $this->kind, 'what' => $this->what, 'cents' => $this->cents, 'day' => $this->day->toDateString(), 'area' => $this->area->name, 'paid' => $this->paid, 'photo' => $this->photo_path !== null, 'state' => $this->state, 'big' => $this->big, 'why' => $this->why, 'by' => $this->by_name, 'agreed' => $this->agreed_by, 'banked' => $this->banked_on?->toDateString()];
    }
}
