<?php

namespace Modules\Messages;

use LogicException;

/** For tests and the demo. Nothing leaves this computer, and every page says so. */
class ExamplePost implements Post
{
    public function __construct()
    {
        if (app()->isProduction()) {
            throw new LogicException('The example must never stand in for real messages.');
        }
    }

    public function send(array $texts, int $once): array
    {
        $all = [];
        foreach ($texts as $one) {
            foreach ($one['to'] as $phone) {
                // One in ten phones is off, like in real life.
                $all[$phone] = ['id' => 'example-'.substr(hash('sha256', $phone.$once), 0, 24), 'state' => hexdec(substr(hash('sha256', $phone), 0, 6)) % 10 === 0 ? 'failed' : 'arrived'];
            }
        }

        return $all;
    }

    public function listen(string $url): void {}
}
