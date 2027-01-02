<?php

namespace App\Platform\People;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Somebody is away, and another person says yes or no in the meantime.
 *
 * @property string $id
 * @property string $away_id
 * @property string $away_name
 * @property string $person_id
 * @property string $person_name
 * @property Carbon $from_on
 * @property Carbon $to_on
 * @property string $state
 * @property string|null $agreed_by
 * @property string|null $why
 * @property Carbon $created_at
 * @property-read User $away
 * @property-read User $person
 */
class StandIn extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['state' => 'asks', 'agreed_by' => null, 'why' => null];

    protected function casts(): array
    {
        return ['from_on' => 'date', 'to_on' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function away(): BelongsTo
    {
        return $this->belongsTo(User::class, 'away_id');
    }

    /** @return BelongsTo<User, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'person_id');
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'away' => $this->away_name, 'person' => $this->person_name, 'from' => $this->from_on->toDateString(), 'to' => $this->to_on->toDateString(), 'state' => $this->state, 'agreed' => $this->agreed_by, 'why' => $this->why];
    }
}
