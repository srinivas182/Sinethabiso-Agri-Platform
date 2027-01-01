<?php

namespace App\Platform\Modules;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

/**
 * Loads every ready module. Tables are always created, also for a module that is off,
 * so that switching on is instant. Routes use the "module:key" guard to stay closed while it is off.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class, fn () => new ModuleRegistry(
            config('tshala.modules_path'), config('tshala.extensions_path'),
        ));
        $this->app->scoped(ModuleManager::class);

        foreach ($this->app->make(ModuleRegistry::class)->all() as $module) {
            if ($module->isExtension) {
                $this->loadClassesOf($module);
            }
            if ($module->ready && $module->provider !== null) {
                $this->app->register($module->provider);
            }
        }
    }

    public function boot(): void
    {
        foreach ($this->app->make(ModuleRegistry::class)->all() as $module) {
            if (! $module->ready) {
                continue;
            }
            if (is_dir($module->path.'/migrations')) {
                $this->loadMigrationsFrom($module->path.'/migrations');
            }
            // For phones and other systems. The version is in the address: an old app keeps working after an update.
            if (is_file($module->path.'/api.php')) {
                $this->app->make('router')
                    ->middleware(['api', 'module:'.$module->key])->prefix('api/v1')
                    ->group($module->path.'/api.php');
            }
            if (is_file($module->path.'/routes.php')) {
                $this->app->make('router')
                    ->middleware(['web', 'module:'.$module->key])
                    ->group($module->path.'/routes.php');
            }
        }
    }

    /** Extensions are not known to Composer: "my-report" has its classes in src/ under Extensions\MyReport. */
    private function loadClassesOf(ModuleManifest $module): void
    {
        $prefix = 'Extensions\\'.Str::studly($module->key).'\\';
        spl_autoload_register(function (string $class) use ($prefix, $module): void {
            if (str_starts_with($class, $prefix)) {
                $file = $module->path.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
                if (is_file($file)) {
                    require $file;
                }
            }
        });
    }
}
