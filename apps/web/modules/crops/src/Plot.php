<?php

namespace Modules\Crops;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $farmer_id
 * @property string $name
 * @property int|null $m2
 * @property list<array{float, float}>|null $shape
 * @property Carbon|null $closed_at
 */
class Plot extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['m2' => null, 'shape' => null, 'closed_at' => null];

    protected $hidden = ['shape'];

    protected function casts(): array
    {
        return ['shape' => 'array', 'closed_at' => 'datetime'];
    }

    /**
     * How big the land inside the corners is. Good enough for a field: the earth is flat there.
     *
     * @param  list<array{float, float}>  $corners  latitude, longitude
     */
    public static function size(array $corners): int
    {
        if (count($corners) < 3) {
            return 0;
        }
        $metre = 111_320;
        $shrink = cos(deg2rad($corners[0][0]));
        $twice = 0.0;
        foreach ($corners as $n => [$north, $east]) {
            [$nextNorth, $nextEast] = $corners[($n + 1) % count($corners)];
            // From the first corner, because big numbers lose the small difference.
            $x = ($east - $corners[0][1]) * $metre * $shrink;
            $y = ($north - $corners[0][0]) * $metre;
            $nextX = ($nextEast - $corners[0][1]) * $metre * $shrink;
            $nextY = ($nextNorth - $corners[0][0]) * $metre;
            $twice += $x * $nextY - $nextX * $y;
        }

        return (int) round(abs($twice) / 2);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'm2' => $this->m2, 'walked' => $this->shape !== null];
    }
}
