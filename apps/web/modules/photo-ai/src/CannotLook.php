<?php

namespace Modules\PhotoAi;

use RuntimeException;

/** The service gave no answer, in words for the officer. */
class CannotLook extends RuntimeException
{
    public function __construct(string $words, public readonly bool $again = false)
    {
        parent::__construct($words);
    }
}
