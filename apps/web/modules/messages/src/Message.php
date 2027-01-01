<?php

namespace Modules\Messages;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Words for many farmers at once.
 *
 * @property string $id
 * @property string $area_id
 * @property string $area_path
 * @property list<string> $farms
 * @property string $topic
 * @property array<string, string> $texts
 * @property bool $urgent
 * @property string $state
 * @property string|null $about
 * @property string|null $why
 * @property int $people
 * @property int $parts
 * @property bool $example
 * @property Carbon $go_at
 * @property Carbon $day
 * @property string|null $cursor
 * @property int $batch
 * @property array<string, int> $counts
 * @property string|null $made_by_id
 * @property string $made_by
 * @property string|null $checked_by
 * @property Carbon|null $done_at
 * @property Carbon $created_at
 * @property-read Area $area
 */
class Message extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['about' => null, 'why' => null, 'cursor' => null, 'batch' => 0, 'counts' => '{}', 'made_by_id' => null, 'checked_by' => null, 'done_at' => null, 'example' => false, 'urgent' => false];

    protected function casts(): array
    {
        return ['farms' => 'array', 'texts' => 'array', 'counts' => 'array', 'urgent' => 'boolean', 'example' => 'boolean', 'go_at' => 'datetime', 'day' => 'date', 'done_at' => 'datetime'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'id' => $this->id, 'area' => $this->area->name, 'farms' => $this->farms, 'topic' => $this->topic, 'texts' => $this->texts, 'urgent' => $this->urgent, 'state' => $this->state, 'why' => $this->why,
            'people' => $this->people, 'parts' => $this->parts, 'example' => $this->example, 'goAt' => $this->go_at->toIso8601String(), 'by' => $this->made_by, 'checkedBy' => $this->checked_by, 'at' => $this->created_at->toIso8601String(),
            'counts' => (object) $this->counts,
        ];
    }
}
