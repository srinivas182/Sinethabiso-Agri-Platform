<?php

namespace Modules\PhotoAi;

use LogicException;

/** For tests and the demo. It looks at nothing and always says the same, and every page calls it an example. */
class ExampleEyes implements Eyes
{
    public function __construct()
    {
        if (app()->isProduction()) {
            throw new LogicException('The example must never answer a real farmer.');
        }
    }

    public function key(): string
    {
        return 'example';
    }

    public function name(): string
    {
        return 'an example';
    }

    public function knows(string $crop): bool
    {
        return in_array($crop, ['tomato', 'potato', 'onion', 'maize', 'orange'], true);
    }

    public function look(string $jpeg): Seen
    {
        return new Seen(true, [
            ['key' => 'early-blight', 'name' => 'Early blight', 'latin' => 'Alternaria solani', 'sure' => 72],
            ['key' => 'septoria', 'name' => 'Septoria leaf spot', 'latin' => 'Septoria lycopersici', 'sure' => 17],
            ['key' => 'healthy', 'name' => 'Healthy', 'latin' => null, 'sure' => 6],
        ]);
    }

    public function forget(string $token): void {}
}
