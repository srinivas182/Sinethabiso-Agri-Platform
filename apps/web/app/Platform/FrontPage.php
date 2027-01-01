<?php

namespace App\Platform;

use App\Platform\Modules\ModuleManager;
use Closure;
use Illuminate\Http\Request;

/** What a visitor sees at "/". A module can offer a page. Without one, the visitor goes to the sign-in. */
class FrontPage
{
    /** @var array<string, Closure> */
    private array $offers = [];

    public function offer(string $module, Closure $page): void
    {
        $this->offers[$module] = $page;
    }

    public function show(Request $request): mixed
    {
        foreach ($this->offers as $module => $page) {
            if (app(ModuleManager::class)->isOn($module)) {
                return $page($request);
            }
        }

        return redirect('/sign-in');
    }
}
