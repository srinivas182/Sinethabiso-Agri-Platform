<?php

namespace Modules\FieldApp;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One phone of one person.
 *
 * @property string $id
 * @property string $user_id
 * @property string $name
 * @property string $token_hash
 * @property string|null $app_version
 * @property Carbon $signed_in_at
 * @property Carbon|null $seen_at
 * @property Carbon|null $erase_at
 * @property Carbon|null $erased_at
 * @property-read User $user
 */
class Device extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected $attributes = ['app_version' => null, 'seen_at' => null, 'erase_at' => null, 'erased_at' => null];

    protected function casts(): array
    {
        return ['signed_in_at' => 'datetime', 'seen_at' => 'datetime', 'erase_at' => 'datetime', 'erased_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The person was blocked or signed out everywhere, or this phone was lost. */
    public function mustErase(): bool
    {
        return $this->erase_at !== null || $this->user->blocked_at !== null
            || ($this->user->signed_out_at !== null && $this->user->signed_out_at->gte($this->signed_in_at));
    }
}
