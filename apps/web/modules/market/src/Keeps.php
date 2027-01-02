<?php

namespace Modules\Market;

use App\Platform\Settings\Settings;

/** How many days food stays good after the harvest. These numbers are ours until somebody who knows food changes them. */
class Keeps
{
    private const DAYS = ['spinach' => 4, 'cabbage' => 14, 'tomato' => 7, 'carrot' => 21, 'onion' => 60, 'potato' => 60, 'maize' => 5, 'beans' => 5, 'peach' => 6, 'orange' => 21, 'avocado' => 7, 'pumpkin' => 60, 'egg' => 21];

    private const OTHER = 5;

    public function __construct(private readonly Settings $settings) {}

    public function days(string $product, string $picture): int
    {
        return (int) ($this->settings->get('market.keeps', [])[$product] ?? self::DAYS[$picture] ?? self::OTHER);
    }
}
