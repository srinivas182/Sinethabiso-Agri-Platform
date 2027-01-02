<?php

namespace App\Http\Middleware;

use App\Platform\Brand\Brand;
use App\Platform\Modules\ModuleManager;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\People\Access;
use App\Platform\Screens\Badges;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            ...app(Badges::class)->all(),
            'customer' => config('tshala.customer'),
            'brand' => fn () => Arr::only(app(Brand::class)->get(), ['name', 'logo']),
            'me' => fn () => $request->user()?->only(['name', 'email', 'is_owner', 'language']),
            // What the menu and the buttons may show. The server checks again on each request.
            'may' => fn () => $request->user() === null ? [] : app(Access::class)->abilities($request->user()),
            'modulesOn' => fn () => $request->user() === null ? [] : array_values(array_filter(
                array_keys(app(ModuleRegistry::class)->all()),
                fn (string $key) => app(ModuleManager::class)->isOn($key),
            )),
            // Doors that are open without signing in.
            'doors' => fn () => ['help' => app(ModuleManager::class)->isOn('support'), 'privacy' => app(ModuleManager::class)->isOn('privacy')],
            'notice' => fn () => $request->session()->get('notice'),
        ];
    }
}
