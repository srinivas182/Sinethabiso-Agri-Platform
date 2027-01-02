<?php

namespace Modules\Market;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Budgets\Income;

/**
 * What one buyer gets on one day.
 *
 * @property string $id
 * @property string $number
 * @property string $buyer_id
 * @property string $area_path
 * @property Carbon $day
 * @property string $state
 * @property int $cents
 * @property int $due
 * @property string|null $note
 * @property bool $standing
 * @property string|null $drive_id
 * @property int $turn
 * @property string|null $place_id
 * @property bool $gift
 * @property Carbon|null $paid_at
 * @property string|null $buyer_ref
 * @property-read Place|null $place
 * @property string|null $proof
 * @property string|null $taken_by
 * @property string|null $sign
 * @property Carbon|null $done_at
 * @property string|null $income_id
 * @property Carbon|null $pay_until
 * @property string|null $by_id
 * @property string $by_name
 * @property Carbon $created_at
 * @property-read Buyer $buyer
 * @property-read Income|null $income
 * @property-read Drive|null $drive
 * @property-read Collection<int, Line> $lines
 */
class Order extends Model
{
    use HasUuids;

    protected $table = 'market_orders';

    protected $guarded = [];

    protected $attributes = ['state' => 'booked', 'due' => 0, 'note' => null, 'standing' => false, 'drive_id' => null, 'turn' => 0, 'proof' => null, 'taken_by' => null, 'sign' => null, 'done_at' => null, 'income_id' => null, 'pay_until' => null, 'by_id' => null, 'place_id' => null, 'gift' => false, 'paid_at' => null, 'buyer_ref' => null];

    protected function casts(): array
    {
        return ['day' => 'date', 'standing' => 'boolean', 'done_at' => 'datetime', 'pay_until' => 'date', 'gift' => 'boolean', 'paid_at' => 'datetime'];
    }

    /** @return BelongsTo<Buyer, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    /** @return BelongsTo<Place, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    /**
     * Where the car must go. Load buyer.area and place.area first.
     *
     * @return array{address: string, area: string}
     */
    public function door(): array
    {
        return ['address' => $this->place->address ?? $this->buyer->address, 'area' => $this->place->area->name ?? $this->buyer->area->name];
    }

    /** @return BelongsTo<Income, $this> */
    public function income(): BelongsTo
    {
        return $this->belongsTo(Income::class);
    }

    /** @return BelongsTo<Drive, $this> */
    public function drive(): BelongsTo
    {
        return $this->belongsTo(Drive::class);
    }

    /** @return HasMany<Line, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(Line::class)->orderBy('name')->orderBy('grade')->orderBy('off');
    }

    /** What stands on the bill: open, late, paid, or null when there is none yet. */
    public function bill(): ?string
    {
        return match (true) {
            $this->income === null => null,
            $this->income->state !== 'open' || $this->paid_at !== null => 'paid',
            $this->pay_until !== null && $this->pay_until->lt(today()) => 'late',
            default => 'open',
        };
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'id' => $this->id, 'number' => $this->number, 'day' => $this->day->toDateString(), 'state' => $this->state, 'cents' => $this->cents, 'due' => $this->due, 'note' => $this->note, 'standing' => $this->standing, 'gift' => $this->gift, 'ref' => $this->buyer_ref, 'bill' => $this->bill(), 'until' => $this->pay_until?->toDateString(),
            'lines' => $this->lines->map(fn (Line $one): array => $one->toPage())->all(),
        ];
    }
}
