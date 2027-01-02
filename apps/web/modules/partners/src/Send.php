<?php

namespace Modules\Partners;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One message to the computer of a partner.
 *
 * @property string $id
 * @property string $hook_id
 * @property string $step
 * @property string $about
 * @property array<string, mixed> $body
 * @property int $tries
 * @property Carbon|null $next_at
 * @property Carbon|null $done_at
 * @property string|null $answer
 * @property Carbon $created_at
 * @property-read Hook $hook
 */
class Send extends Model
{
    use HasUuids;

    protected $table = 'partner_sends';

    protected $guarded = [];

    protected $attributes = ['tries' => 0, 'done_at' => null, 'answer' => null];

    protected function casts(): array
    {
        return ['body' => 'array', 'next_at' => 'datetime', 'done_at' => 'datetime'];
    }

    /** @return BelongsTo<Hook, $this> */
    public function hook(): BelongsTo
    {
        return $this->belongsTo(Hook::class);
    }
}
