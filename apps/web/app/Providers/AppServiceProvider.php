<?php

namespace App\Providers;

use App\Platform\Brand\Brand;
use App\Platform\FrontPage;
use App\Platform\Integrations\Catalog;
use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use App\Platform\People\Roles;
use App\Platform\Settings\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Catalog::class);
        $this->app->singleton(FrontPage::class);
        foreach ([Settings::class, Languages::class, Brand::class, Roles::class, Access::class] as $perRequest) {
            $this->app->scoped($perRequest);
        }
    }

    public function boot(): void
    {
        // Slow habits are found while building: one query per row, or a field that was not loaded.
        Model::shouldBeStrict(! $this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
    }
}
