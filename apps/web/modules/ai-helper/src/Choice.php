<?php

namespace Modules\AiHelper;

/** What the service chose. There is no place in it for a sentence of its own. */
final readonly class Choice
{
    /**
     * @param  string  $kind  danger, person, own, lesson or unknown
     * @param  list<string>  $passages  Ids of our own sentences
     */
    public function __construct(public string $kind, public ?string $topic = null, public array $passages = [], public int $in = 0, public int $out = 0) {}
}
