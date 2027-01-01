<?php

namespace App\Platform\Integrations;

/** Makes one harmless call to an outside service to see if the keys work. It never sends a message or moves money. */
interface Tester
{
    /** @param array<string, string> $credentials */
    public function test(array $credentials): TestResult;
}
