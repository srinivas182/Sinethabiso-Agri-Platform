<?php

namespace App\Platform\Field;

/**
 * One kind of thing that an auditor can look at, step by step: who did it, who checked it, and when.
 *
 * @phpstan-type Step array{words: string, who: string|null, at: string|null, ok: bool}
 * @phpstan-type Trail array{title: string, text: string, cents: int|null, href: string|null, steps: list<Step>, checks: list<array{ok: bool, words: string}>}
 */
interface Proof
{
    /**
     * Chooses by chance. The same seed always chooses the same, so that somebody else can do it again.
     *
     * @return array{total: int, rows: list<array{id: string, label: string, cents: int|null}>}
     */
    public function pick(string $path, string $from, string $to, int $n, string $seed): array;

    /** @return Trail|null Null when it is not there any more */
    public function trail(string $id): ?array;
}
