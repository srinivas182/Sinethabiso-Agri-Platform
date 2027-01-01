<?php

namespace Modules\Visits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Farmers\Farmer;

/**
 * Somebody was at a farm.
 *
 * @property string $id
 * @property Carbon $visited_on
 * @property string $farmer_id
 * @property string $area_id
 * @property string $area_path
 * @property string $state
 * @property list<string> $about
 * @property string|null $note
 * @property Carbon|null $next_on
 * @property bool $card
 * @property string $by_id
 * @property string $by_name
 * @property Carbon $visited_at
 * @property-read Farmer $farmer
 */
class Visit extends Model
{
    public const STATES = ['good', 'watch', 'help'];

    public const ABOUT = ['crops', 'animals', 'water', 'advice', 'papers', 'other'];

    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $attributes = ['about' => '[]', 'note' => null, 'next_on' => null, 'card' => false];

    protected function casts(): array
    {
        return ['visited_on' => 'date', 'next_on' => 'date', 'about' => 'array', 'card' => 'boolean', 'visited_at' => 'datetime'];
    }

    /** @return BelongsTo<Farmer, $this> */
    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'day' => $this->visited_on->toDateString(), 'state' => $this->state, 'about' => $this->about, 'note' => $this->note, 'next' => $this->next_on?->toDateString(), 'card' => $this->card, 'by' => $this->by_name];
    }
}
