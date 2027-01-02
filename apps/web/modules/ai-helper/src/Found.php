<?php

namespace Modules\AiHelper;

final readonly class Found
{
    /**
     * @param  string  $kind  danger, person, own, lesson or unknown
     * @param  list<string>  $passages
     */
    public function __construct(public string $kind, public ?string $topic = null, public array $passages = []) {}
}
