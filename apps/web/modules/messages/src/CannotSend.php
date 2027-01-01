<?php

namespace Modules\Messages;

use RuntimeException;

class CannotSend extends RuntimeException
{
    public function __construct(string $words, public readonly bool $again = false)
    {
        parent::__construct($words);
    }
}
