<?php

namespace Modules\Messages;

use RuntimeException;

/** Something that cannot be, in words for the person who tried it. */
class Wrong extends RuntimeException
{
    public function __construct(string $words, public readonly string $field = 'message')
    {
        parent::__construct($words);
    }
}
