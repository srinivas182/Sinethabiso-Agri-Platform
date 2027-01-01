<?php

namespace App\Http\Controllers;

use App\Platform\Modules\ModuleException;
use App\Platform\Modules\ModuleManager;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ModulesController
{
    public function index(ModuleRegistry $registry, ModuleManager $modules): Response
    {
        $names = array_map(fn ($module) => $module->name, $registry->all());
        $toNames = fn (array $keys) => array_map(fn (string $key) => $names[$key], $keys);

        return Inertia::render('hq/Modules', [
            'modules' => array_values(array_map(fn ($module) => [
                'key' => $module->key,
                'name' => $module->name,
                'description' => $module->description,
                'product' => $module->product,
                'icon' => $module->icon,
                'ready' => $module->ready,
                'on' => $modules->isOn($module->key),
                'sprint' => $module->sprint,
                'extension' => $module->isExtension,
                'needs' => $toNames($registry->needsOf($module->key)),
                'alsoChanges' => $module->ready
                    ? $toNames($modules->alsoChanges($module->key, ! $modules->isOn($module->key))) : [],
            ], $registry->all())),
        ]);
    }

    public function update(Request $request, string $key, ModuleRegistry $registry, ModuleManager $modules): RedirectResponse
    {
        $on = (bool) $request->validate(['on' => 'required|boolean'])['on'];
        abort_unless(isset($registry->all()[$key]), 404);

        try {
            $modules->switch($key, $on);
        } catch (ModuleException $problem) {
            throw ValidationException::withMessages(['module' => $problem->getMessage()]);
        }
        $name = $registry->find($key)->name;

        return back()->with('notice', $on ? "{$name} is on" : "{$name} is off. Its data is safe");
    }
}
