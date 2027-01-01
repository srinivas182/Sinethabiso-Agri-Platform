<?php

namespace Modules\Weighing;

/** Something changed on the scale of this ward. Who works with weights counts again. */
class Weighed
{
    public function __construct(public readonly string $ward) {}
}
