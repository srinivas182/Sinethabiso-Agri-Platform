<?php

namespace Modules\Farmers;

use App\Models\User;
use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $number
 * @property string|null $user_id
 * @property string $area_id
 * @property string $area_path
 * @property string $name
 * @property string|null $phone
 * @property string $language
 * @property string|null $id_number
 * @property string|null $id_hash
 * @property int|null $born
 * @property string|null $sex
 * @property int|null $adults
 * @property int|null $children
 * @property list<string> $farms
 * @property int $face
 * @property string|null $photo_path
 * @property string|null $latitude
 * @property string|null $longitude
 * @property array<string, bool> $answers
 * @property Carbon|null $left_at
 * @property string|null $merged_into
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Area $area
 */
class Farmer extends Model
{
    use HasUuids;

    /** What a farmer can grow or keep. Each one has a picture. */
    public const FARMS = ['vegetables', 'grain', 'fruit', 'eggs', 'chickens', 'fish', 'seedlings'];

    public const FACES = 8;

    /** In place of the name of somebody who wanted to be forgotten. */
    public const FORGOTTEN = 'Forgotten farmer';

    protected $guarded = ['id'];

    protected $hidden = ['id_number', 'id_hash', 'latitude', 'longitude', 'photo_path'];

    protected $attributes = [
        'user_id' => null, 'phone' => null, 'language' => 'en', 'id_number' => null, 'id_hash' => null, 'born' => null, 'sex' => null,
        'adults' => null, 'children' => null, 'farms' => '[]', 'face' => 0, 'photo_path' => null, 'latitude' => null, 'longitude' => null,
        'answers' => '{}', 'left_at' => null, 'merged_into' => null,
    ];

    protected function casts(): array
    {
        return ['id_number' => 'encrypted', 'farms' => 'array', 'answers' => 'array', 'left_at' => 'datetime'];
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

    /** @return HasMany<Consent, $this> */
    public function consents(): HasMany
    {
        return $this->hasMany(Consent::class);
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function said(Purpose $purpose): ?bool
    {
        return $this->answers[$purpose->value] ?? null;
    }

    /** @param Builder<self> $query */
    public function scopeHere(Builder $query): void
    {
        $query->whereNull('farmers.left_at')->whereNull('farmers.merged_into');
    }

    /**
     * @param  Builder<self>  $query
     * @param  list<string>  $paths
     */
    public function scopeIn(Builder $query, array $paths): void
    {
        Area::below($query, $paths, 'farmers.area_path');
    }
}
