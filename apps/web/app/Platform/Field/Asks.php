<?php

namespace App\Platform\Field;

use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * One kind of thing that waits for a yes. The module that owns it still decides by its own rules,
 * so the page with all of them can never do more than the page of the module.
 *
 * @phpstan-type Yes array{id: string, picture: string, title: string, text: string, cents?: int|null, at: string, warn?: string|null, good?: string|null, photo?: string|null, code?: bool, first?: string|null, look?: string|null, seen?: bool}
 */
interface Asks
{
    /**
     * What waits for this person, the oldest first.
     *
     * "code": the six numbers are needed. "look": it can only be decided on its own page. "warn": what this person should see first.
     *
     * @return list<Yes>
     */
    public function waiting(User $me, int $most): array;

    public function count(User $me): int;

    /** @return string What happened, in a few words */
    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string;

    /**
     * What waits for too long.
     *
     * @return iterable<array{area: string, n: int, right: string}>
     */
    public function late(Carbon $before): iterable;

    /** @return string|null Where the photo of it is kept, when this person may see it */
    public function photo(User $me, string $id): ?string;
}
