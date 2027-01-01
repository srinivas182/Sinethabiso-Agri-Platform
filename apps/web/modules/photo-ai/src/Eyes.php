<?php

namespace Modules\PhotoAi;

/**
 * A service that looks at the photo of a plant.
 * It gets the photo and nothing else: no name, no phone, no place, no farm.
 */
interface Eyes
{
    public function key(): string;

    public function name(): string;

    /** @param string $crop The key of our crop, like "tomato" */
    public function knows(string $crop): bool;

    /**
     * @throws CannotLook
     */
    public function look(string $jpeg): Seen;

    /** Erases the photo at the service. */
    public function forget(string $token): void;
}
