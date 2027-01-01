<?php

use App\Platform\History\HistoryEntry;
use App\Platform\Integrations\Connection;
use App\Platform\Modules\ModuleManager;
use App\Platform\Settings\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Crops;
use Modules\Crops\Problem;
use Modules\Farmers\Farmers;
use Modules\PhotoAi\AskPhoto;
use Modules\PhotoAi\ExampleEyes;
use Modules\PhotoAi\ForgetPhoto;
use Modules\PhotoAi\Look;
use Modules\PhotoAi\PhotoAi;
use Modules\PhotoAi\Wrong;

beforeEach(function (): void {
    Storage::fake();
    Http::preventStrayRequests();
    foreach (['crops', 'photo-ai'] as $module) {
        app(ModuleManager::class)->switch($module, true);
    }
    $this->at = places();
    $this->sipho = person('field-officer', $this->at['ward'], 'Sipho');
    app(Crops\StartContent::class)->add();
    Crops\Crop::query()->update(['published_at' => now()]);
    $this->thandi = app(Farmers::class)->add($this->sipho, $this->at['ward'], ['name' => 'Thandi Nkosi', 'phone' => '+27821234567', 'farms' => ['vegetables']]);
    $this->problem = spotty('tomato');
});

function spotty(string $crop, bool $photo = true): Problem
{
    $farm = app(Crops\Farm::class);
    if ($photo) {
        Storage::put("problems/{$crop}.jpg", 'the photo');
    }

    return $farm->problem(test()->sipho, $farm->plant(test()->sipho, test()->thandi, Crops\Crop::where('key', $crop)->sole(), ['planted_on' => '2026-12-01', 'plants' => 20]), 'spots', null, photo: $photo ? "problems/{$crop}.jpg" : null);
}

function connected(): void
{
    Connection::create(['provider' => 'kindwise', 'credentials' => ['api_key' => 'secret-key'], 'status' => 'works']);
}

function seen(array $diseases = [['id' => 'a1', 'name' => 'early blight', 'scientific_name' => 'Alternaria solani', 'probability' => 0.81, 'details' => ['treatment' => ['chemical' => ['Spray 20 ml']]]], ['id' => 'b2', 'name' => 'late blight', 'probability' => 0.12], ['id' => 'c3', 'name' => 'x', 'probability' => 0.01]], bool $plant = true): array
{
    return ['access_token' => 'tok/1', 'result' => ['is_plant' => ['binary' => $plant, 'probability' => 0.9], 'disease' => ['suggestions' => $diseases]]];
}

it('sends the photo and nothing else, erases it there, and never brings a dose', function (): void {
    connected();
    Http::fake(['*/identification/tok%2F1' => Http::response('true'), '*/identification' => Http::response(seen(), 201)]);
    $this->actingAs($this->sipho)->post("/hq/photo-ai/ask/{$this->problem->id}", ['no_person' => true])->assertSessionHasNoErrors();

    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request->hasHeader('Api-Key', 'secret-key') && $request->data() === ['images' => [base64_encode('the photo')], 'similar_images' => false] && ! str_contains($request->url(), 'details'));
    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE');
    Http::assertSentCount(2);
    $look = Look::sole();
    expect($look)->status->toBe('done')->token->toBeNull()->suggestions->toEqual([['key' => 'a1', 'name' => 'Early blight', 'latin' => 'Alternaria solani', 'sure' => 81], ['key' => 'b2', 'name' => 'Late blight', 'latin' => null, 'sure' => 12]])
        ->and(json_encode($look->getAttributes()))->not->toContain('ml');
    $this->get('/hq/crops/problems')->assertInertia(fn (Page $page) => $page->where('problems.0.ai.look.suggestions.0.sure', 81)->where('problems.0.ai.ask', false))->assertDontSee('secret-key');
    // Two touches never pay twice.
    $this->post("/hq/photo-ai/ask/{$this->problem->id}", ['no_person' => true])->assertSessionHasErrors(['ai' => 'Somebody asked already.']);
});

it('needs an officer who looked first, in the own ward', function (): void {
    connected();
    $this->actingAs($this->sipho)->post("/hq/photo-ai/ask/{$this->problem->id}")->assertSessionHasErrors(['no_person' => 'Look first if a person is in the photo.']);
    $this->actingAs(person('field-officer', $this->at['farWard']))->post("/hq/photo-ai/ask/{$this->problem->id}", ['no_person' => true])->assertNotFound();
    $this->actingAs($this->thandi->refresh()->user)->post("/hq/photo-ai/ask/{$this->problem->id}", ['no_person' => true])->assertForbidden();
    expect(Look::count())->toBe(0);
});

it('shows the farmer only what the officer wrote', function (): void {
    app(Settings::class)->put('photo-ai.example', true);
    $this->actingAs($this->sipho)->post("/hq/photo-ai/ask/{$this->problem->id}", ['no_person' => true]);
    $look = Look::sole();
    expect($look->example)->toBeTrue();
    $this->actingAs($this->thandi->refresh()->user)->get('/my/farm')->assertOk()->assertDontSee('blight');

    $this->actingAs($this->sipho)->post("/hq/photo-ai/looks/{$look->id}", ['right' => 'nonsense'])->assertSessionHasErrors('ai');
    $this->post("/hq/photo-ai/looks/{$look->id}", ['right' => 'septoria'])->assertSessionHasNoErrors();
    expect($look->refresh())->agreed->toBeFalse()->decided_by->toBe('Sipho');
    $this->post("/hq/photo-ai/looks/{$look->id}", ['right' => 'early-blight'])->assertSessionHasNoErrors();
    expect($look->refresh()->agreed)->toBeTrue()->and(HistoryEntry::where('action', 'photo.decided')->first()->subject_name)->toBe($this->thandi->number);
    $this->actingAs(person('programme-administrator'))->get('/hq/photo-ai')->assertInertia(fn (Page $page) => $page->component('photo-ai/Index')->where('example', true)->where('crops.0', ['name' => 'Tomato', 'picture' => 'tomato', 'asked' => 1, 'decided' => 1, 'agreed' => 1, 'none' => 0])->where('used', 0));
});

it('never runs the example in production', function (): void {
    app(Settings::class)->put('photo-ai.example', true);
    $this->app['env'] = 'production';
    expect(app(PhotoAi::class)->eyes())->toBeNull()->and(fn () => new ExampleEyes)->toThrow(LogicException::class);
    $this->app['env'] = 'testing';
});

it('works as before without a key, and for a crop that it does not know', function (): void {
    $this->actingAs($this->sipho)->get('/hq/crops/problems')->assertInertia(fn (Page $page) => $page->where('problems.0.ai', null));
    connected();
    $spinach = spotty('spinach');
    $bare = spotty('potato', photo: false);
    $this->get('/hq/crops/problems')->assertInertia(fn (Page $page) => $page->where('problems', fn ($all) => $all->firstWhere('id', $spinach->id)['ai']['knows'] === false && $all->firstWhere('id', $bare->id)['ai'] === null && $all->firstWhere('id', test()->problem->id)['ai']['ask'] === true));
    expect(fn () => app(PhotoAi::class)->ask($this->sipho, $spinach))->toThrow(Wrong::class, 'does not know this crop');
});

it('never erases the message of a form while a photo loads', function (): void {
    $this->actingAs($this->sipho)->from('/hq/crops/problems')->post("/hq/crops/problems/{$this->problem->id}/answer", ['answer' => ''])->assertSessionHasErrors('answer');
    // A page would count as the next one, and the message would be gone after it. A photo does not count.
    $this->get("/hq/crops/problems/{$this->problem->id}/photo")->assertOk();
    $this->get("/hq/crops/problems/{$this->problem->id}/photo")->assertOk();
    expect(session('_flash.old'))->toContain('errors');
});

it('stops at the limit of the month', function (): void {
    connected();
    Queue::fake();
    $admin = person('programme-administrator');
    $this->actingAs($admin)->put('/hq/photo-ai/limit', ['limit' => -1])->assertSessionHasErrors('limit');
    $this->put('/hq/photo-ai/limit', ['limit' => 1])->assertSessionHasNoErrors();
    $wait = app(PhotoAi::class)->ask($this->sipho, $this->problem)->toPage()['wait'];
    $this->getJson($wait)->assertOk()->assertExactJson(['ready' => false])->assertCookieMissing(config('session.cookie'));
    Look::query()->update(['status' => 'done', 'sent_at' => now()]);
    $this->getJson($wait)->assertExactJson(['ready' => true]);
    $this->getJson(strtok($wait, '?'))->assertForbidden();
    expect(fn () => app(PhotoAi::class)->ask($this->sipho, spotty('potato')))->toThrow(Wrong::class, 'used up');
    Queue::assertPushed(AskPhoto::class, 1);
    $this->travel(1)->months();
    app(PhotoAi::class)->ask($this->sipho, spotty('onion'));
    expect(Look::count())->toBe(2);
});

it('says in plain words what went wrong, and lets somebody ask again', function (int $status, string $words): void {
    connected();
    Http::fake(['*' => Http::response(['detail' => 'secret-key is bad'], $status)]);
    $look = app(PhotoAi::class)->ask($this->sipho, $this->problem)->refresh();
    if ($look->status === 'waiting') {
        // The queue tries three times. Then it gives up.
        (new AskPhoto($look->id))->failed(null);
    }
    expect($look->refresh())->status->toBe('failed')->message->toContain($words)->message->not->toContain('secret-key');
    expect(app(PhotoAi::class)->beside([$this->problem->load('planting.crop')])[$this->problem->id]['ask'])->toBeTrue();
})->with([[401, 'does not accept our key'], [400, 'cannot use this photo'], [503, 'answer'], [429, 'answer']]);

it('keeps trying to erase the photo, and says so', function (): void {
    connected();
    Http::fake(['*/identification/*' => Http::sequence()->push('', 500)->push('', 404), '*/identification' => Http::response(seen(plant: false))]);
    Queue::fake([ForgetPhoto::class]);
    $look = app(PhotoAi::class)->ask($this->sipho, $this->problem)->refresh();
    expect($look)->status->toBe('failed')->message->toBe('The service sees no plant in this photo.')->token->toBe('tok/1');
    $this->travel(2)->hours();
    $this->actingAs(person('programme-administrator'))->get('/hq/photo-ai')->assertInertia(fn (Page $page) => $page->where('still', 1));
    expect(fn () => (new ForgetPhoto($look->id))->handle(app(PhotoAi::class)))->toThrow(RuntimeException::class);
    app(PhotoAi::class)->eraseTheRest();
    Queue::assertPushed(ForgetPhoto::class, 2);
    (new ForgetPhoto($look->id))->handle(app(PhotoAi::class));
    expect($look->refresh()->token)->toBeNull();
});

it('works from a phone: ask, hear, decide and answer', function (): void {
    app(ModuleManager::class)->switch('field-app', true);
    app(Settings::class)->put('photo-ai.example', true);
    $this->sipho->update(['phone' => '+27820000002']);
    $token = signInPhone();
    $tomato = Crops\Crop::where('key', 'tomato')->value('id');
    $this->withToken($token)->getJson('/api/v1/sync')->assertJsonPath('news.photoAi.value.example', true)->assertJsonFragment([$tomato]);
    $id = $this->problem->id;
    $sent = sendWork($token, piece('photo.ask', ['problem' => $id]), piece('photo.ask', ['problem' => $id, 'no_person' => true]), piece('photo.decide', ['problem' => $id, 'right' => 'none']), piece('photo.decide', ['problem' => $id, 'right' => 'none', 'answer' => 'Give less water']));
    expect(array_map(fn (array $one): string => $one['message'] ?? $one['status'], $sent))->toBe(['Look first if a person is in the photo.', 'done', 'Write what the farmer can do.', 'done']);
    $this->withToken($token)->getJson('/api/v1/sync')->assertJsonPath("farmers.0.seen.{$id}.right", 'none')->assertJsonPath('farmers.0.farm.plantings.0.problems.0.answer', 'Give less water');
});

it('asks from a phone before the photo has arrived', function (): void {
    app(ModuleManager::class)->switch('field-app', true);
    app(Settings::class)->put('photo-ai.example', true);
    $this->sipho->update(['phone' => '+27820000002']);
    $bare = spotty('potato', photo: false);
    $unknown = spotty('spinach', photo: false);
    $token = signInPhone();
    // No for the one that it does not know, and still no work is stuck on the phone.
    expect(array_column(sendWork($token, piece('photo.ask', ['problem' => $bare->id, 'no_person' => true]), piece('photo.ask', ['problem' => $unknown->id, 'no_person' => true])), 'status'))->toBe(['done', 'done']);
    expect(Look::where('problem_id', $unknown->id)->sole())->status->toBe('failed')->message->toBe('The photo AI does not know this crop.');
    expect(Look::where('problem_id', $bare->id)->sole()->status)->toBe('waiting');
    Storage::put('problems/late.jpg', 'late');
    app(Crops\Farm::class)->keepPhoto($bare, 'problems/late.jpg');
    expect(Look::where('problem_id', $bare->id)->sole()->status)->toBe('done');
});

it('lets somebody ask again when no answer came in three days', function (): void {
    connected();
    Queue::fake();
    $ai = app(PhotoAi::class);
    $ai->ask($this->sipho, $this->problem);
    $this->travel(4)->days();
    expect($ai->beside([$this->problem->load('planting.crop')])[$this->problem->id])->ask->toBeTrue()->look->status->toBe('failed');
    $ai->ask($this->sipho, $this->problem);
    expect(Look::count())->toBe(2);
});

it('tests a key without paying for a photo', function (): void {
    Http::fake(['*/usage_info' => Http::response(['active' => true, 'remaining' => ['day' => null, 'total' => 1234]])]);
    $this->actingAs(owner())->put('/hq/integrations/kindwise', ['api_key' => 'k']);
    expect(Connection::where('provider', 'kindwise')->sole()->message)->toBe('The connection works. 1 234 photos are left.');
});
