<?php

namespace Modules\Livestock;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Laying hens, ducks, tilapia and so on, with what we expect from them.
 *
 * @property string $id
 * @property string $picture
 * @property array<string, string> $name
 * @property string $farm
 * @property string $type
 * @property int|null $lay_from
 * @property int|null $lay_until
 * @property int|null $lay_best
 * @property int|null $lay_last
 * @property int|null $ready_weeks
 * @property string|null $kg_each
 * @property string $deaths_limit
 * @property list<array{day: int, name: string}> $plan
 * @property Carbon|null $published_at
 * @property string|null $checked_by
 */
class Kind extends Model
{
    use HasUuids;

    public const TYPES = ['eggs', 'meat', 'fish'];

    /** From the first egg to the best day it takes about six weeks. */
    private const CLIMB = 6;

    protected $table = 'animal_kinds';

    protected $guarded = ['id'];

    protected $attributes = [
        'key' => null, 'lay_from' => null, 'lay_until' => null, 'lay_best' => null, 'lay_last' => null, 'ready_weeks' => null, 'kg_each' => null, 'deaths_limit' => 2, 'plan' => '[]', 'published_at' => null, 'checked_by' => null,
    ];

    protected function casts(): array
    {
        return ['name' => 'array', 'plan' => 'array', 'published_at' => 'datetime'];
    }

    /** @param Builder<self> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    public function laysEggs(): bool
    {
        return $this->type === 'eggs';
    }

    /** Birds and fish do not make each other sick. */
    public function about(): string
    {
        return $this->type === 'fish' ? 'fish' : 'birds';
    }

    /** Eggs each day from one hen at this age: up fast, and then slowly down. */
    public function lays(float $weeks): float
    {
        if (! $this->laysEggs() || $this->lay_from === null || $this->lay_best === null || $weeks < $this->lay_from) {
            return 0.0;
        }
        $best = $this->lay_best / 100;
        $last = ($this->lay_last ?? $this->lay_best) / 100;
        $top = $this->lay_from + self::CLIMB;
        if ($weeks < $top) {
            return $best * (0.1 + 0.9 * ($weeks - $this->lay_from) / self::CLIMB);
        }
        $down = max(1, ($this->lay_until ?? $top) - $top);

        return $best - ($best - $last) * min(1, ($weeks - $top) / $down);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'id' => $this->id, 'picture' => $this->picture, 'name' => $this->name, 'farm' => $this->farm, 'type' => $this->type,
            'layFrom' => $this->lay_from, 'layUntil' => $this->lay_until, 'layBest' => $this->lay_best, 'layLast' => $this->lay_last,
            'readyWeeks' => $this->ready_weeks, 'kgEach' => $this->kg_each === null ? null : (float) $this->kg_each, 'deathsLimit' => (float) $this->deaths_limit,
            'plan' => $this->plan, 'open' => $this->published_at !== null, 'checkedBy' => $this->checked_by,
        ];
    }
}
