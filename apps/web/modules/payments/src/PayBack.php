<?php

namespace Modules\Payments;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Farmers\Farmer;

/**
 * Something that a farmer pays back from what she earns.
 *
 * @property string $id
 * @property string $farmer_id
 * @property string $area_path
 * @property string $what
 * @property int $cents
 * @property int $left
 * @property int $part
 * @property string $state
 * @property string|null $proof
 * @property string|null $sign
 * @property Carbon|null $agreed_at
 * @property string $by_name
 * @property-read Farmer $farmer
 */
class PayBack extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['state' => 'asks', 'proof' => null, 'sign' => null, 'agreed_at' => null];

    protected function casts(): array
    {
        return ['agreed_at' => 'datetime'];
    }

    /** @return BelongsTo<Farmer, $this> */
    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'what' => $this->what, 'cents' => $this->cents, 'left' => $this->left, 'part' => $this->part, 'state' => $this->state, 'agreed' => $this->agreed_at?->toDateString()];
    }
}
