<?php

namespace App\Platform\Field;

use Illuminate\Database\Query\Builder;

trait PicksByChance
{
    /**
     * @param  string  $id  The column with the number. Our own name, never input.
     * @return array{int, list<mixed>} How many there are, and the chosen ones
     */
    private function chance(Builder $query, string $id, int $n, string $seed): array
    {
        $total = (clone $query)->count();

        // The order of these sums has nothing to do with who or how much, and the same seed gives the same order.
        return [$total, (clone $query)->orderByRaw("md5({$id}::text || ?)", [$seed])->limit($n)->pluck($id)->all()];
    }
}
