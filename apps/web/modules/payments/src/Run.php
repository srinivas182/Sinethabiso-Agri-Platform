<?php

namespace Modules\Payments;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Many payments that are prepared, agreed and sent together.
 *
 * @property string $id
 * @property string $name
 * @property string $area_id
 * @property Carbon $until_on
 * @property string $state
 * @property string $how
 * @property int $wards
 * @property int $farmers
 * @property int $gross
 * @property int $net
 * @property array<string, int> $left_out
 * @property string|null $seal
 * @property bool $example
 * @property string $made_by_id
 * @property string $made_by
 * @property string|null $agreed_by
 * @property Carbon|null $agreed_at
 * @property string|null $why
 * @property Carbon|null $file_at
 * @property string|null $file_by
 * @property Carbon $created_at
 * @property-read Area $area
 */
class Run extends Model
{
    use HasUuids;

    /** Not finished: a second run at the same time would only confuse. */
    public const OPEN = ['counting', 'draft', 'asks', 'agreed', 'sending'];

    protected $table = 'pay_runs';

    protected $guarded = [];

    protected $attributes = ['how' => 'file', 'state' => 'counting', 'wards' => 0, 'farmers' => 0, 'gross' => 0, 'net' => 0, 'left_out' => '{}', 'seal' => null, 'example' => false, 'agreed_by' => null, 'agreed_at' => null, 'why' => null, 'file_at' => null, 'file_by' => null];

    protected function casts(): array
    {
        return ['until_on' => 'date', 'left_out' => 'array', 'example' => 'boolean', 'agreed_at' => 'datetime', 'file_at' => 'datetime'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return Builder<Payment> Only the monthly part of this run is read */
    public function payments(): Builder
    {
        return Payment::query()->where('run_id', $this->id)->where('made_on', $this->created_at->toDateString());
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'area' => $this->area->name, 'until' => $this->until_on->toDateString(), 'how' => $this->how, 'state' => $this->state, 'wards' => $this->wards, 'farmers' => $this->farmers, 'gross' => $this->gross, 'net' => $this->net,
            'leftOut' => (object) $this->left_out, 'example' => $this->example, 'by' => $this->made_by, 'agreed' => $this->agreed_by, 'agreedAt' => $this->agreed_at?->toDateString(), 'why' => $this->why, 'day' => $this->created_at->toDateString(), 'fileBy' => $this->file_by,
        ];
    }
}
