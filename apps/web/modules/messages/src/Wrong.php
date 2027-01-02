<?php

namespace Modules\Messages;

use App\Platform\Field\SaysNo;
use RuntimeException;

/** Something that cannot be, in words for the person who tried it. */
class Wrong extends RuntimeException implements SaysNo
{
    public function __construct(string $words, public readonly string $field = 'message')
    {
        parent::__construct($words);
    }
}
