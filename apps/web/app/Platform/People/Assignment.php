<?php

namespace App\Platform\People;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One person, one role, one area.
 *
 * @property string $id
 * @property string $user_id
 * @property string $role
 * @property string $area_id
 * @property Carbon|null $ends_on
 * @property-read Area $area
 * @property-read User $user
 */
class Assignment extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'role', 'area_id', 'ends_on', 'made_by'];

    protected static function booted(): void
    {
        $sync = function (self $changed): void {
            $roles = self::where('user_id', $changed->user_id)->distinct()->pluck('role');
            User::whereKey($changed->user_id)->update(['is_staff' => $roles->all() !== ['farmer']]);
        };
        static::saved($sync);
        static::deleted($sync);
    }

    protected function casts(): array
    {
        return ['ends_on' => 'date'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param Builder<self> $query */
    public function scopeNow(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', today()));
    }
}
