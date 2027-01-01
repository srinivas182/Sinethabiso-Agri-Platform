<?php

namespace Modules\Training;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One sentence for the right farmers, in the right months, in the right place.
 *
 * @property string $id
 * @property string $picture
 * @property array<string, string> $text
 * @property list<string> $farms
 * @property list<int> $months
 * @property string $area_id
 * @property string $area_path
 * @property string|null $lesson_id
 * @property Carbon|null $published_at
 * @property string|null $checked_by
 * @property Carbon $updated_at
 * @property-read Area $area
 */
class Advice extends Model
{
    use HasUuids;

    protected $table = 'advice';

    protected $guarded = ['id'];

    protected $attributes = ['farms' => '[]', 'months' => '[]', 'lesson_id' => null, 'published_at' => null, 'checked_by' => null];

    protected function casts(): array
    {
        return ['text' => 'array', 'farms' => 'array', 'months' => 'array', 'published_at' => 'datetime'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * For a ward: its own advice and that of every area above it.
     *
     * @param  Builder<self>  $query
     */
    public function scopeFor(Builder $query, string $path): void
    {
        $query->whereNotNull('published_at')->whereRaw("? LIKE area_path || '%'", [$path]);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'id' => $this->id, 'picture' => $this->picture, 'text' => $this->text, 'farms' => $this->farms, 'months' => $this->months,
            'area' => ['id' => $this->area_id, 'name' => $this->area->name], 'lesson' => $this->lesson_id, 'open' => $this->published_at !== null, 'checkedBy' => $this->checked_by,
        ];
    }
}
