<?php

namespace Modules\Crops;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $key
 * @property string $picture
 * @property array<string, string> $name
 * @property string $farm
 * @property string $kind
 * @property int|null $days
 * @property int|null $weeks
 * @property list<int> $harvest_months
 * @property int|null $full_after_years
 * @property string|null $kg_per_plant
 * @property list<int> $months
 * @property Carbon|null $published_at
 * @property string|null $checked_by
 */
class Crop extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $attributes = ['key' => null, 'kind' => 'crop', 'days' => null, 'weeks' => null, 'harvest_months' => '[]', 'full_after_years' => null, 'kg_per_plant' => null, 'months' => '[]', 'published_at' => null, 'checked_by' => null];

    protected function casts(): array
    {
        return ['name' => 'array', 'harvest_months' => 'array', 'months' => 'array', 'published_at' => 'datetime'];
    }

    /** @param Builder<self> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    public function isTree(): bool
    {
        return $this->kind === 'tree';
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'id' => $this->id, 'picture' => $this->picture, 'name' => $this->name, 'farm' => $this->farm, 'kind' => $this->kind, 'days' => $this->days, 'weeks' => $this->weeks,
            'harvestMonths' => $this->harvest_months, 'fullAfterYears' => $this->full_after_years, 'kgPerPlant' => $this->kg_per_plant === null ? null : (float) $this->kg_per_plant,
            'months' => $this->months, 'open' => $this->published_at !== null, 'checkedBy' => $this->checked_by,
        ];
    }
}
