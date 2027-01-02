<?php

namespace Modules\Weighing;

/** Food of one place and one grade got a number together. */
class LotMade
{
    public function __construct(public readonly Lot $lot, public readonly ?string $place) {}
}
