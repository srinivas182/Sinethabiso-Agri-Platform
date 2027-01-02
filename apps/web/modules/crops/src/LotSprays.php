<?php

namespace Modules\Crops;

use Illuminate\Support\Facades\DB;

/** Which sprays were used on the plants of one load, and if the waiting days were kept. */
class LotSprays
{
    /** So many days before the harvest we look back. */
    private const DAYS = 90;

    /**
     * @param  array{number: string, product: string, slips: list<array{farmer: string, day: string}>}  $load
     * @return list<array{key: string, picture: string, title: string, text: string, ok: bool}>
     */
    public function of(array $load): array
    {
        if (! str_starts_with($load['product'], 'crop:') || $load['slips'] === []) {
            return [];
        }
        $rows = DB::select(
            'SELECT d.spray, max(d.wait_days) AS wait, max(d.on_day) AS last, count(DISTINCT d.farmer_id) AS farms, bool_and(d.on_day + d.wait_days::int <= w.day) AS ok
             FROM unnest(?::uuid[], ?::date[]) AS w(farmer, day)
             JOIN crop_diary d ON d.farmer_id = w.farmer AND d.on_day <= w.day AND d.on_day > w.day - ?::int AND d.kind = \'spray\'
             JOIN plantings p ON p.id = d.planting_id AND p.crop_id = ?::uuid
             GROUP BY d.spray ORDER BY d.spray',
            ['{'.implode(',', array_column($load['slips'], 'farmer')).'}', '{'.implode(',', array_column($load['slips'], 'day')).'}', self::DAYS, substr($load['product'], 5)],
        );
        if ($rows === []) {
            return [['key' => 'sprays', 'picture' => 'spray', 'title' => 'No spray was written down', 'text' => 'In the '.self::DAYS.' days before the harvest', 'ok' => true]];
        }

        return array_map(fn (object $one): array => [
            'key' => 'spray', 'picture' => 'spray', 'title' => "{$one->spray} was used", 'text' => $one->ok ? "The {$one->wait} waiting days were kept" : "The {$one->wait} waiting days were not kept", 'ok' => (bool) $one->ok,
        ], array_values($rows));
    }
}
