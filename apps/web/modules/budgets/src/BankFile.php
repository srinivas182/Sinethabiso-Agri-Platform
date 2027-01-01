<?php

namespace Modules\Budgets;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A statement that somebody brought.
 *
 * @property string $id
 * @property string $account_id
 * @property string $name
 * @property string $print
 * @property string|null $path
 * @property string $state
 * @property string|null $message
 * @property Carbon|null $from_on
 * @property Carbon|null $to_on
 * @property int|null $opening
 * @property int|null $closing
 * @property int $lines
 * @property int $new
 * @property int $fitted
 * @property bool $gap
 * @property string $by_name
 * @property Carbon $created_at
 * @property-read BankAccount $account
 */
class BankFile extends Model
{
    use HasUuids;

    protected $table = 'bank_files';

    protected $guarded = [];

    protected $attributes = ['path' => null, 'state' => 'reading', 'message' => null, 'from_on' => null, 'to_on' => null, 'opening' => null, 'closing' => null, 'lines' => 0, 'new' => 0, 'fitted' => 0, 'gap' => false];

    protected function casts(): array
    {
        return ['from_on' => 'date', 'to_on' => 'date', 'gap' => 'boolean'];
    }

    /** @return BelongsTo<BankAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'account_id');
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'state' => $this->state, 'message' => $this->message, 'from' => $this->from_on?->toDateString(), 'to' => $this->to_on?->toDateString(), 'lines' => $this->lines, 'new' => $this->new, 'fitted' => $this->fitted, 'gap' => $this->gap, 'by' => $this->by_name, 'day' => $this->created_at->toDateString()];
    }
}
