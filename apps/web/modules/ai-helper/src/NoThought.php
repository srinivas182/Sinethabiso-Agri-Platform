<?php

namespace Modules\AiHelper;

use RuntimeException;

/** The outside service gave no answer that we can use. */
class NoThought extends RuntimeException
{
    public function __construct(string $words, public readonly bool $again = false)
    {
        parent::__construct($words);
    }
}
