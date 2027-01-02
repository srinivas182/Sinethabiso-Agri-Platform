<?php

namespace Modules\Payments;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Farmers\Farmer;

/**
 * Where the money of a farmer goes.
 *
 * @property string $id
 * @property string $farmer_id
 * @property string $area_id
 * @property string $area_path
 * @property string $kind
 * @property array{bank?: string, number: string, holder?: string} $details
 * @property string $last
 * @property string $hash
 * @property string $state
 * @property Carbon|null $from_on
 * @property string $asked_by_id
 * @property string $asked_by
 * @property bool $by_farmer
 * @property string|null $agreed_by
 * @property string|null $why
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 * @property-read Farmer $farmer
 */
class PayWay extends Model
{
    use HasUuids;

    protected $guarded = [];

    /** Never on a page, in a log or in the history. */
    protected $hidden = ['details', 'hash'];

    protected $attributes = ['state' => 'asks', 'from_on' => null, 'by_farmer' => false, 'agreed_by' => null, 'why' => null];

    protected function casts(): array
    {
        return ['details' => 'encrypted:array', 'from_on' => 'date', 'by_farmer' => 'boolean'];
    }

    /** @return BelongsTo<Farmer, $this> */
    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'bank' => $this->kind === 'bank' ? (Ways::BANKS[$this->details['bank'] ?? ''][0] ?? null) : null, 'last' => $this->last, 'state' => $this->state, 'from' => $this->from_on?->toDateString(), 'waits' => $this->state === 'agreed' && $this->from_on !== null && $this->from_on->gt(today()), 'asked' => $this->asked_by, 'agreed' => $this->agreed_by, 'why' => $this->why];
    }
}
