<?php

namespace App\Http\Controllers;

use App\Platform\Health\Health;
use App\Platform\Integrations\Catalog;
use App\Platform\Integrations\Connection;
use App\Platform\Modules\ModuleManager;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Start\Setup;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController
{
    public function __invoke(ModuleRegistry $registry, ModuleManager $modules, Catalog $catalog, Health $health, Setup $setup): Response|RedirectResponse
    {
        // The place of our own team begins with its customers.
        if ($modules->isOn('platform-hq')) {
            return redirect('/hq/customers');
        }
        $checks = $health->checks();
        $broken = array_values(array_filter($checks, fn (array $check) => ! $check['ok']));
        $connections = Connection::query()->pluck('status', 'provider');

        $needs = $setup->needs();

        return Inertia::render('hq/Overview', [
            'start' => ['next' => $setup->next(), 'steps' => count(Setup::STEPS), 'passed' => count($setup->passed()), 'done' => count(array_filter($needs, fn (array $one): bool => $one['done'])), 'needs' => count($needs)],
            'version' => config('tshala.version'),
            'health' => ['ok' => $broken === [], 'broken' => array_column($broken, 'name'), 'total' => count($checks)],
            'modules' => array_values(array_map(fn ($module) => [
                'key' => $module->key,
                'name' => $module->name,
                'product' => $module->product,
                'state' => ! $module->ready ? 'building' : ($modules->isOn($module->key) ? 'on' : 'off'),
            ], $registry->all())),
            'connections' => [
                'works' => $connections->filter(fn ($status) => $status === 'works')->count(),
                'fails' => $connections->filter(fn ($status) => $status === 'fails')->count(),
                'ready' => count(array_filter($catalog->all(), fn ($provider) => $provider->isReady())),
            ],
        ]);
    }
}
