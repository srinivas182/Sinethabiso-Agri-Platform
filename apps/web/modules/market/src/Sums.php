<?php

namespace Modules\Market;

use Illuminate\Support\Facades\DB;

/** Sums by ward and month. They grow in the same transaction as the thing itself. */
class Sums
{
    /** @param array<string, int> $more offered, sold, refused, given, thrown, cents or cost */
    public static function add(string $area, string $path, string $product, array $more): void
    {
        $more = array_filter($more, fn (int $one): bool => $one !== 0);
        if ($more === []) {
            return;
        }
        $set = [];
        foreach (array_keys($more) as $name) {
            $set[$name] = DB::raw("market_months.{$name} + excluded.{$name}");
        }
        DB::table('market_months')->upsert([['month' => today()->startOfMonth()->toDateString(), 'area_id' => $area, 'area_path' => $path, 'product' => $product, ...$more]], ['month', 'area_id', 'product'], $set);
    }
}
