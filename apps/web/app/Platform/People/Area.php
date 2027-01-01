<?php

namespace App\Platform\People;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property string $id
 * @property string|null $parent_id
 * @property string $level
 * @property string $name
 * @property string $path
 * @property Carbon|null $closed_at
 */
class Area extends Model
{
    use HasUuids;

    /** From wide to small. */
    public const LEVELS = ['nation', 'province', 'region', 'ward'];

    protected $fillable = ['parent_id', 'level', 'name', 'path', 'closed_at'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    public static function nation(): self
    {
        return self::where('level', 'nation')->sole();
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function levelBelow(): ?string
    {
        return self::LEVELS[array_search($this->level, self::LEVELS, true) + 1] ?? null;
    }

    public function isIn(string $path): bool
    {
        return str_starts_with($this->path, $path);
    }

    /** @return Collection<int, self> This area and every area above it, the nation first */
    public function line(): Collection
    {
        $ids = array_values(array_filter(explode('/', $this->path)));

        return self::whereIn('id', $ids)->get()->sortBy(fn (self $area) => strlen($area->path))->values();
    }

    public function addBelow(string $name): self
    {
        $area = new self(['parent_id' => $this->id, 'level' => $this->levelBelow(), 'name' => $name]);
        $area->id = $area->newUniqueId();
        $area->path = $this->path.$area->id.'/';
        $area->save();

        return $area;
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @param  list<string>  $paths
     */
    public static function below(Builder $query, array $paths, string $column = 'areas.path'): void
    {
        $query->where(function ($query) use ($paths, $column): void {
            $query->whereRaw('false');
            foreach ($paths as $path) {
                $query->orWhere($column, 'like', $path.'%');
            }
        });
    }
}
