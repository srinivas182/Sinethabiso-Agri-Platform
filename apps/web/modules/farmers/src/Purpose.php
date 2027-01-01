<?php

namespace Modules\Farmers;

/** What we ask a farmer, one question for each purpose. The words are in texts/<language>/farmer.json. */
enum Purpose: string
{
    case Photo = 'photo';
    case Place = 'place';
    case Messages = 'messages';
    case Share = 'share';

    public function text(): string
    {
        return "farmer.consent.{$this->value}";
    }
}
