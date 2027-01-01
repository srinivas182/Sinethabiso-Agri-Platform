<?php

namespace Modules\Crops;

/** The photo of a sick plant is here. It may come long after the question, over a slow network. */
final readonly class PhotoKept
{
    public function __construct(public Problem $problem) {}
}
