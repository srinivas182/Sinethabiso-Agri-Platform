<?php

use App\Platform\History\HistoryEntry;
use App\Platform\Modules\ModuleManager;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Landing\DemoRequest;

$asked = ['name' => 'Naledi', 'organisation' => 'Green Valley', 'contact' => '082 123 4567', 'size' => 'to-5000'];

beforeEach(fn () => app(ModuleManager::class)->switch('landing', true));

it('is the front page when it is on, and the sign-in when it is off', function (): void {
    $this->get('/')->assertOk()->assertInertia(fn (Page $page) => $page->component('Landing')->where('site.language', 'en'));

    app(ModuleManager::class)->switch('landing', false);
    $this->get('/')->assertRedirect('/sign-in');
    $this->post('/demo', [])->assertNotFound();
});

it('stays away from search engines until the launch', function (): void {
    $this->get('/')->assertSee('noindex');
    config(['tshala.launched' => true]);
    $this->get('/')->assertDontSee('noindex');
});

it('keeps a request', function (string $contact) use ($asked): void {
    $this->post('/demo', [...$asked, 'contact' => $contact])->assertSessionHasNoErrors()->assertSessionHas('demo-sent', true);
    expect(DemoRequest::sole()->contact)->toBe($contact);
})->with(['082 123 4567', '+27 82 123 4567', '(011) 555-0100', 'naledi@example.co.za']);

it('explains a mistake with a text that can be translated', function (string $field, string $value) use ($asked): void {
    $this->post('/demo', [...$asked, $field => $value])->assertSessionHasErrors([$field => "site.form.{$field}.problem"]);
    $known = json_decode(file_get_contents(base_path('texts/en/site.json')), true);
    expect($known)->toHaveKey("site.form.{$field}.problem");
    expect(DemoRequest::count())->toBe(0);
})->with([['name', ''], ['organisation', ''], ['contact', 'call me'], ['contact', '12'], ['size', 'huge']]);

it('lets a robot believe that it worked', function () use ($asked): void {
    $this->post('/demo', [...$asked, 'website' => 'https://spam.example'])->assertSessionHas('demo-sent', true);
    expect(DemoRequest::count())->toBe(0);
});

it('shows the list to the owner, and writes no personal data in the history', function () use ($asked): void {
    $request = DemoRequest::create($asked);
    $this->get('/hq/demo-requests')->assertRedirect('/sign-in');

    $this->actingAs(owner())->get('/hq/demo-requests')->assertInertia(fn (Page $page) => $page->where('waiting', 1)->where('requests.0.name', 'Naledi'));
    $this->put("/hq/demo-requests/{$request->id}", ['status' => 'called'])->assertSessionHasNoErrors();

    expect($request->fresh()->status)->toBe('called')
        ->and(HistoryEntry::where('subject_type', 'demo-request')->sole()->toJson())->not->toContain('Naledi')->not->toContain('082');
});

it('erases a request after a year, as the form promises', function () use ($asked): void {
    DemoRequest::create($asked)->forceFill(['created_at' => now()->subMonths(13)])->save();
    DemoRequest::create($asked);

    expect(DemoRequest::eraseOld())->toBe(1)->and(DemoRequest::count())->toBe(1);
});
