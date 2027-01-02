<?php

namespace App\Providers;

use App\Platform\Brand\Brand;
use App\Platform\Field\AlertParts;
use App\Platform\Field\Audiences;
use App\Platform\Field\FieldParts;
use App\Platform\Field\LotFacts;
use App\Platform\Field\Numbers;
use App\Platform\Field\OddParts;
use App\Platform\Field\OwnFacts;
use App\Platform\Field\Produce;
use App\Platform\Field\ProofParts;
use App\Platform\Field\WardParts;
use App\Platform\Field\YesParts;
use App\Platform\FrontPage;
use App\Platform\History\Seals;
use App\Platform\Integrations\Catalog;
use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use App\Platform\People\PersonPhones;
use App\Platform\People\Roles;
use App\Platform\Privacy\PersonData;
use App\Platform\Safety\KeyParts;
use App\Platform\Screens\Badges;
use App\Platform\Settings\Settings;
use App\Platform\Start\StartParts;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Catalog::class);
        $this->app->singleton(FrontPage::class);
        $this->app->singleton(PersonPhones::class);
        $this->app->singleton(FieldParts::class);
        $this->app->singleton(Produce::class);
        $this->app->singleton(WardParts::class);
        $this->app->singleton(AlertParts::class);
        $this->app->singleton(YesParts::class);
        $this->app->singleton(ProofParts::class);
        $this->app->singleton(OddParts::class);
        $this->app->singleton(LotFacts::class);
        $this->app->singleton(OwnFacts::class);
        $this->app->singleton(Numbers::class);
        $this->app->singleton(PersonData::class);
        $this->app->singleton(StartParts::class);
        $this->app->singleton(Audiences::class);
        $this->app->singleton(Badges::class);
        $this->app->singleton(KeyParts::class, function (): KeyParts {
            $parts = new KeyParts;
            $parts->locked('users', ['second_step_secret', 'second_step_spare']);
            $parts->locked('integration_connections', ['credentials']);
            $parts->step('history_seals', fn (string $old, string $new): array => app(Seals::class)->move($old, $new));

            return $parts;
        });
        foreach ([Settings::class, Languages::class, Brand::class, Roles::class, Access::class] as $perRequest) {
            $this->app->scoped($perRequest);
        }
    }

    public function boot(): void
    {
        // Slow habits are found while building: one query per row, or a field that was not loaded.
        Model::shouldBeStrict(! $this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // For each phone, not for each address: a whole mobile network can share one address.
        RateLimiter::for('phones', fn (Request $request) => Limit::perMinute(120)->by($request->bearerToken() ? sha1($request->bearerToken()) : 'sign-in:'.$request->ip().':'.sha1((string) $request->input('phone', $request->input('ticket')))));

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
    }
}
