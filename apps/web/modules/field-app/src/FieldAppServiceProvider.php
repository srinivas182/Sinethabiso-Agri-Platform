<?php

namespace Modules\FieldApp;

use App\Platform\People\PersonPhones;
use Illuminate\Support\ServiceProvider;

class FieldAppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->make(PersonPhones::class)->offer('field-app', DevicesController::of(...));
    }
}
