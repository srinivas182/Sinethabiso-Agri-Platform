<?php

namespace Modules\Funders;

use App\Models\User;
use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Somebody pays for work in some areas, and wants to know what came of it.
 *
 * @property string $id
 * @property string $name
 * @property string $funder
 * @property string|null $about
 * @property Carbon $from_on
 * @property Carbon $to_on
 * @property array<string, int> $goals
 * @property array<string, mixed>|null $sums
 * @property Carbon|null $counted_at
 * @property Carbon|null $closed_at
 */
class Programme extends Model
{
    use HasUuids;

    /** What a funder can agree on: [name, unit, picture] */
    public const GOALS = ['farmers' => ['Farmers reached', '', 'house'], 'women' => ['Women among them', '%', 'glad'], 'young' => ['Younger than 35', '%', 'star'], 'trained' => ['Heard a lesson', '%', 'board'], 'kg' => ['Kilos of food', 'kg', 'scale'], 'paid' => ['Paid to farmers', 'R', 'money']];

    protected $guarded = ['id'];

    protected $attributes = ['about' => null, 'goals' => '{}', 'sums' => null, 'counted_at' => null, 'closed_at' => null];

    protected function casts(): array
    {
        return ['from_on' => 'date', 'to_on' => 'date', 'goals' => 'array', 'sums' => 'array', 'counted_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @return BelongsToMany<Area, $this> */
    public function areas(): BelongsToMany
    {
        return $this->belongsToMany(Area::class, 'programme_areas');
    }

    /** @return BelongsToMany<User, $this> */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'programme_people');
    }

    /** @return HasMany<Link, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(Link::class);
    }

    /** @return array<string, mixed> What a funder sees. There is no name in it, and nothing to open. */
    public function toPage(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'funder' => $this->funder, 'about' => $this->about, 'from' => $this->from_on->toDateString(), 'to' => $this->to_on->toDateString(), 'goals' => (object) $this->goals, 'sums' => $this->sums, 'counted' => $this->counted_at?->toIso8601String(), 'closed' => $this->closed_at !== null, 'areas' => $this->areas->pluck('name')->sort()->values()->all(), 'smallest' => Count::SMALL];
    }
}
