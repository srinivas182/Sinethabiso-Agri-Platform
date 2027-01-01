<?php

namespace App\Platform\Brand;

use App\Platform\Settings\Settings;

/** The name, logo and two colours of one customer. Green, yellow and red for a status never change. */
class Brand
{
    public const DEFAULTS = ['name' => 'Tshala', 'main' => '#12804A', 'menu' => '#0B3B29', 'logo' => null];

    public function __construct(private readonly Settings $settings) {}

    /** @return array{name: string, main: string, menu: string, logo: string|null} */
    public function get(): array
    {
        return [...self::DEFAULTS, ...$this->settings->get('brand', [])];
    }

    /** @param array<string, string|null> $brand */
    public function put(array $brand): void
    {
        $this->settings->put('brand', array_intersect_key($brand, self::DEFAULTS));
    }

    /** The colours for the page. Every value was checked as #RRGGBB before it was saved. */
    public function css(): string
    {
        $brand = $this->get();

        return ':root{--color-main:'.$brand['main'].';--color-main-dark:'.Colour::darker($brand['main'])
            .';--color-on-main:'.Colour::textOn($brand['main']).';--color-menu:'.$brand['menu'].'}';
    }
}
