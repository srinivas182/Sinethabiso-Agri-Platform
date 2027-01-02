<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Server tests do not need the built screens.
        $this->withoutVite();
    }

    /** Somebody who acts has just signed in, also after the clock of a test went on for weeks. */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $this->withSession(['signed_in_at' => now()->getTimestamp()]);

        return parent::actingAs($user, $guard);
    }
}
