<?php

namespace Modules\Budgets;

use Closure;
use Illuminate\Validation\ValidationException;

/** Puts our own words for a mistake on the page. */
trait Tries
{
    private function try(Closure $do): mixed
    {
        try {
            return $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['work' => $wrong->getMessage()]);
        }
    }
}
