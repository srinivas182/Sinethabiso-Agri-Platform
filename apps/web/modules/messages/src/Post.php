<?php

namespace Modules\Messages;

/** A service that brings SMS. */
interface Post
{
    /**
     * @param  list<array{words: string, to: list<string>}>  $texts
     * @param  int  $once  The same number for the same batch: sent again after a broken line, nobody gets it twice
     * @return array<string, array{id: string, state: string}> Phone => what became of it
     *
     * @throws CannotSend
     */
    public function send(array $texts, int $once): array;

    /** Tells the service where it finds us for answers and for what has arrived. */
    public function listen(string $url): void;
}
