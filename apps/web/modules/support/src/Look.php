<?php

namespace Modules\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * For half an hour a helper may see why something does not work for one person.
 *
 * @property string $id
 * @property string $agent_id
 * @property string $agent
 * @property string $person_id
 * @property string $why
 * @property string $asked
 * @property Carbon $until
 * @property Carbon $created_at
 * @property-read User $person
 */
class Look extends Model
{
    use HasUuids;

    public const MINUTES = 30;

    public $timestamps = false;

    protected $table = 'support_looks';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['until' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'person_id');
    }
}
