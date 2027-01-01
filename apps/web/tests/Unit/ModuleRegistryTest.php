<?php

use App\Platform\Modules\ModuleException;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Facades\File;

function modulesIn(array $modules): ModuleRegistry
{
    $path = sys_get_temp_dir().'/tshala-'.uniqid();
    foreach ($modules as $folder => $data) {
        File::ensureDirectoryExists("{$path}/{$folder}");
        file_put_contents("{$path}/{$folder}/module.json", is_string($data) ? $data : json_encode([
            'key' => $folder, 'name' => ucfirst($folder), 'description' => 'Test', 'product' => 'field', ...$data,
        ]));
    }

    return new ModuleRegistry($path, $path.'/none');
}

it('finds all 18 modules of the blueprint, and they fit together', function () {
    $planned = array_filter(app(ModuleRegistry::class)->all(), fn ($module) => ! $module->isExtension);

    expect(count($planned))->toBeGreaterThanOrEqual(18);
});

it('lists needs in the order they must be switched on', function () {
    $registry = modulesIn(['a' => ['needs' => ['b']], 'b' => ['needs' => ['c']], 'c' => []]);

    expect($registry->needsOf('a'))->toBe(['c', 'b'])
        ->and($registry->dependentsOf('c'))->toEqualCanonicalizing(['a', 'b']);
});

it('refuses modules that do not fit, and says why', function (array $modules, string $message) {
    expect(fn () => modulesIn($modules)->all())->toThrow(ModuleException::class, $message);
})->with([
    'circle' => [['a' => ['needs' => ['b']], 'b' => ['needs' => ['a']]], 'circle'],
    'missing need' => [['a' => ['needs' => ['ghost']]], 'ghost'],
    'same key twice' => [['a' => [], 'b' => ['key' => 'a']], 'Two modules'],
    'broken file' => [['a' => '{oops'], 'not valid JSON'],
    'bad key' => [['a' => ['key' => '../evil']], 'small letters'],
    'unknown product' => [['a' => ['product' => 'space']], 'unknown product'],
]);
