<?php

namespace Modules\Market;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The buyer says that something was not good.
 *
 * @property string $id
 * @property string $order_id
 * @property string $line_id
 * @property string $buyer_id
 * @property int $amount
 * @property int $cents
 * @property string $words
 * @property string|null $photo_path
 * @property string $state
 * @property string|null $answer
 * @property string $by_id
 * @property string $by_name
 * @property string|null $decided_by
 * @property Carbon $created_at
 * @property-read Order $order
 * @property-read Line $line
 * @property-read Buyer $buyer
 */
class Claim extends Model
{
    use HasUuids;

    protected $table = 'market_claims';

    protected $guarded = [];

    protected $attributes = ['state' => 'asks', 'photo_path' => null, 'answer' => null, 'decided_by' => null];

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Line, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(Line::class);
    }

    /** @return BelongsTo<Buyer, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'line' => $this->line_id, 'amount' => $this->amount, 'cents' => $this->cents, 'words' => $this->words, 'state' => $this->state, 'answer' => $this->answer, 'photo' => $this->photo_path !== null];
    }
}
