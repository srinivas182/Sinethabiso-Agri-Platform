<?php

use App\Models\User;
use App\Platform\History\HistoryEntry;
use App\Platform\Modules\ModuleException;
use App\Platform\Modules\ModuleManager;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Modules\ModuleServiceProvider;
use App\Platform\Modules\ModuleState;

function withDemoExtension(): void
{
    config(['tshala.extensions_path' => base_path('tests/Fixtures/extensions')]);
    app()->forgetInstance(ModuleRegistry::class);
    app()->forgetScopedInstances();
    app()->register(ModuleServiceProvider::class, force: true);
}

it('switches a module off, keeps its data and writes it down', function () {
    $this->actingAs(owner())->put('/hq/modules/change-history', ['on' => false])->assertSessionHas('notice');

    expect(ModuleState::find('change-history')->is_on)->toBeFalse();
    $entry = HistoryEntry::sole();
    expect($entry->action)->toBe('module.off')->and($entry->actor_name)->toBe('Asha')
        ->and($entry->before)->toBe(['on' => true])->and($entry->after)->toBe(['on' => false]);
    $this->get('/hq/history')->assertNotFound();
});

it('opens again at once when it is switched on', function () {
    $this->actingAs(owner());
    $this->put('/hq/modules/change-history', ['on' => false]);
    $this->put('/hq/modules/change-history', ['on' => true]);

    $this->get('/hq/history')->assertOk()->assertInertia(fn ($page) => $page->component('hq/History')->has('entries', 2));
});

it('does not switch on what is still being built', function () {
    $folder = sys_get_temp_dir().'/ext-'.Str::random(6);
    mkdir($folder.'/soon', recursive: true);
    file_put_contents($folder.'/soon/module.json', (string) json_encode(['key' => 'soon', 'name' => 'Soon', 'description' => 'Later', 'product' => 'shared', 'ready' => false]));
    config(['tshala.extensions_path' => $folder]);
    app()->forgetInstance(ModuleRegistry::class);
    app()->forgetScopedInstances();

    $this->actingAs(owner())->put('/hq/modules/soon', ['on' => true])->assertSessionHasErrors('module');

    expect(app(ModuleManager::class)->isOn('soon'))->toBeFalse();
});

it('writes nothing when nothing changes', function () {
    expect(app(ModuleManager::class)->switch('change-history', true))->toBe([])
        ->and(HistoryEntry::count())->toBe(0);
});

it('is closed for guests and for people who are not the owner', function (string $method, string $url) {
    $this->call($method, $url, ['on' => true])->assertRedirect('/sign-in');
    $this->actingAs(User::factory()->create())->call($method, $url, ['on' => true])->assertForbidden();
})->with([
    ['GET', '/hq'], ['GET', '/hq/modules'], ['PUT', '/hq/modules/change-history'], ['GET', '/hq/integrations'],
    ['PUT', '/hq/integrations/brevo'], ['DELETE', '/hq/integrations/brevo'], ['POST', '/hq/integrations/brevo/test'],
    ['GET', '/hq/health'], ['GET', '/hq/history'],
]);

it('runs an extension of one customer without touching the core', function () {
    withDemoExtension();
    $this->get('/demo-report')->assertNotFound();

    app(ModuleManager::class)->switch('demo-report', true);

    $this->get('/demo-report')->assertOk()->assertSee('A report of this customer');
});

it('switches needs on, and dependents off, together', function () {
    withDemoExtension();
    $modules = app(ModuleManager::class);
    $modules->switch('change-history', false);

    expect($modules->alsoChanges('demo-report', true))->toBe(['change-history'])
        ->and($modules->switch('demo-report', true))->toBe(['change-history', 'demo-report'])
        ->and($modules->switch('change-history', false))->toEqualCanonicalizing(['demo-report', 'change-history']);
});

it('says no to a module that does not exist', function () {
    expect(fn () => app(ModuleManager::class)->switch('ghost', true))->toThrow(ModuleException::class);
    $this->actingAs(owner())->put('/hq/modules/ghost', ['on' => true])->assertNotFound();
});
