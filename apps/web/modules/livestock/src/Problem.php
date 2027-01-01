<?php

namespace Modules\Livestock;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Farmers\Farmer;

/**
 * @property string $id
 * @property string $farmer_id
 * @property string $group_id
 * @property string $area_path
 * @property string $kind
 * @property string|null $note
 * @property string|null $photo_path
 * @property string|null $answer
 * @property string|null $answered_by
 * @property Carbon|null $answered_at
 * @property Carbon|null $closed_at
 * @property Carbon $created_at
 * @property-read Group $group
 * @property-read Farmer $farmer
 */
class Problem extends Model
{
    use HasUuids;

    /** What somebody can see. It is never the name of a sickness: that is for a vet. */
    public const BIRDS = ['cough', 'droppings', 'tired', 'few-eggs', 'animals', 'other'];

    public const FISH = ['gasping', 'fish-spots', 'water', 'other'];

    /** Made by the system. */
    public const DEATHS = 'deaths';

    public const TOO_EARLY = 'too-early';

    protected $table = 'animal_problems';

    protected $guarded = [];

    protected $attributes = ['note' => null, 'photo_path' => null, 'answer' => null, 'answered_by' => null, 'answered_at' => null, 'closed_at' => null];

    protected $hidden = ['photo_path'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<Farmer, $this> */
    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }
}
