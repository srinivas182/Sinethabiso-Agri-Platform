<?php

namespace Modules\Farmers;

/** Two records became one. A module that keeps something for the double moves it, in the same transaction. */
class FarmerMerged
{
    public function __construct(public readonly Farmer $keep, public readonly Farmer $double) {}
}
