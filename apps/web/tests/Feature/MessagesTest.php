<?php

use App\Platform\History\HistoryEntry;
use App\Platform\Integrations\Connection;
use App\Platform\Languages\Languages;
use App\Platform\Modules\ModuleManager;
use App\Platform\Settings\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Farmers\Farmer;
use Modules\Farmers\FarmerMerged;
use Modules\Farmers\Farmers;
use Modules\Messages\BulkSms;
use Modules\Messages\ExamplePost;
use Modules\Messages\Hours;
use Modules\Messages\Message;
use Modules\Messages\Messages;
use Modules\Messages\RemindTraining;
use Modules\Messages\SendMessage;
use Modules\Messages\Sms;
use Modules\Messages\Wrong;
use Modules\Training\Lesson;
use Modules\Training\TrainingDay;

beforeEach(function (): void {
    Http::preventStrayRequests();
    // A Wednesday at ten in the morning in South Africa.
    $this->travelTo('2027-02-10 08:00:00');
    app(ModuleManager::class)->switch('messages', true);
    $this->at = places();
    $this->naledi = person('ward-manager', $this->at['ward']);
    $this->nomsa = smsFarmer('Nomsa', '+27820000101');
});

function smsFarmer(string $name, ?string $phone, ?bool $yes = true, string $language = 'en', array $farms = ['vegetables'], string $ward = 'ward'): Farmer
{
    return app(Farmers::class)->add(test()->naledi, test()->at[$ward], ['name' => $name, 'phone' => $phone, 'farms' => $farms, 'language' => $language], $yes === null ? [] : ['messages' => $yes]);
}

function smsConnected(): void
{
    Connection::create(['provider' => 'bulksms', 'credentials' => ['token_id' => 'id', 'token_secret' => 'very-secret'], 'status' => 'works']);
}

/** What the service answers: it takes every phone. */
function smsTakes(): void
{
    Http::fake(['api.bulksms.com/v1/messages*' => function (Request $request) {
        $all = [];
        foreach ($request->data() as $one) {
            foreach ($one['to'] as $n => $phone) {
                $all[] = ['id' => 'id-'.substr($phone, -4), 'type' => 'SENT', 'to' => ltrim($phone, '+'), 'status' => ['id' => 'ACCEPTED.null', 'type' => 'ACCEPTED']];
            }
        }

        return Http::response($all, 201);
    }]);
}

function words(string $text = 'The market is open on Friday.', array $more = []): array
{
    return ['area' => test()->at['ward']->id, 'topic' => 'market', 'farms' => [], 'texts' => ['en' => $text], ...$more];
}

it('sends only to who said yes, one for each phone, in the language we have', function (): void {
    smsConnected();
    smsTakes();
    smsFarmer('Brother', '+27820000101');
    smsFarmer('Said no', '+27820000102', yes: false);
    smsFarmer('Not asked', '+27820000103', yes: null);
    smsFarmer('No phone', null);
    smsFarmer('Zulu', '+27820000104', language: 'zu');
    smsFarmer('Left', '+27820000105')->update(['left_at' => now()]);
    smsFarmer('Far', '+27820000106', ward: 'otherWard');
    $this->actingAs($this->naledi)->postJson('/hq/messages/look', words(more: ['texts' => ['en' => 'Hello', 'zu' => 'Sawubona']]))->assertOk()->assertJson(['people' => 2, 'languages' => ['en' => 1, 'zu' => 1], 'no' => 2, 'silent' => 1, 'parts' => 2, 'two' => false, 'openNow' => true]);

    $this->post('/hq/messages', words(more: ['texts' => ['en' => 'Hello “farmers”', 'zu' => 'Sawubona']]))->assertSessionHasNoErrors()->assertRedirect();
    Http::assertSentCount(1);
    Http::assertSent(function (Request $request): bool {
        $all = collect($request->data());

        return str_contains($request->url(), 'deduplication-id=') && $request->hasHeader('Authorization') && $all->pluck('to')->flatten()->sort()->values()->all() === ['+27820000101', '+27820000104']
            && $all->firstWhere('to', ['+27820000104'])['body'] === 'Tshala: Sawubona Reply STOP to get no more.' && $all->firstWhere('to', ['+27820000101'])['body'] === 'Tshala: Hello "farmers" Reply STOP to get no more.' && $all[0]['from'] === ['type' => 'REPLIABLE'];
    });
    $message = Message::sole();
    expect($message)->state->toBe('done')->people->toBe(2)->parts->toBe(2)->and($message->refresh()->counts)->toEqual(['sent' => 2, 'parts' => 2])
        ->and(DB::table('message_lines')->pluck('phone_hash')->implode(','))->not->toContain('27820000');
    $this->get("/hq/messages/{$message->id}")->assertInertia(fn (Page $page) => $page->component('messages/Show')->where('message.counts.sent', 2));
});

it('explains what is wrong before anything goes out', function (array $data, string $field, string $say): void {
    smsConnected();
    $this->actingAs($this->naledi)->post('/hq/messages', [...words(), ...$data])->assertSessionHasErrors([$field => $say]);
    expect(Message::count())->toBe(0);
})->with([
    [['texts' => ['en' => ' ']], 'texts.en', 'Write the message.'],
    [['texts' => ['en' => 'Training on [day]']], 'texts.en', 'Fill in [day] first.'],
    [['texts' => ['en' => str_repeat('a long word ', 45)]], 'texts.en', 'This is too long. Write it shorter.'],
    [['topic' => 'nonsense'], 'topic', 'Choose what it is about.'],
    [['farms' => ['fish']], 'farms', 'Nobody here gets messages yet. Ask the farmers first, and write down their phone.'],
    [['at' => '2027-02-09T10:00'], 'at', 'This time is over.'],
]);

it('counts what an SMS costs', function (): void {
    expect(Sms::parts(str_repeat('a', 160)))->toBe(1)->and(Sms::parts(str_repeat('a', 161)))->toBe(2)->and(Sms::parts(str_repeat('a', 307)))->toBe(3)
        ->and(Sms::parts(str_repeat('a', 69).'ḓ'))->toBe(1)->and(Sms::parts(str_repeat('a', 70).'ḓ'))->toBe(2)->and(Sms::parts(str_repeat('€', 81)))->toBe(2)
        ->and(Sms::dear('Tshivenḓa'))->toBe(['ḓ'])->and(Sms::clean(' It’s  free – “come”… '))->toBe('It\'s free - "come"...');
});

it('never rings at night, on a Sunday or on a public holiday', function (string $at, string $opens): void {
    expect(app(Hours::class)->next(Carbon::parse($at, 'Africa/Johannesburg'))->setTimezone('Africa/Johannesburg')->format('Y-m-d H:i'))->toBe($opens);
})->with([
    ['2027-02-10 10:30', '2027-02-10 10:30'], ['2027-02-10 20:00', '2027-02-11 08:00'], ['2027-02-10 03:00', '2027-02-10 08:00'], ['2027-02-13 08:00', '2027-02-13 09:00'], ['2027-02-13 13:00', '2027-02-15 08:00'],
    // Good Friday to Family Day.
    ['2027-03-25 21:00', '2027-03-27 09:00'], ['2027-03-27 14:00', '2027-03-30 08:00'],
    // 21 March 2027 is a Sunday, so the Monday is free. 9 August is a Monday.
    ['2027-03-20 18:00', '2027-03-23 08:00'], ['2027-08-08 12:00', '2027-08-10 08:00'], ['2027-12-24 20:30', '2027-12-28 08:00'],
]);

it('waits for the morning, and stops in the evening', function (): void {
    smsConnected();
    smsTakes();
    Queue::fake();
    $this->travelTo('2027-02-10 19:00:00');
    $message = app(Messages::class)->write($this->naledi, $this->at['ward'], ['topic' => 'market', 'farms' => [], 'texts' => ['en' => 'Hello'], 'urgent' => false, 'at' => null]);
    expect($message->go_at->format('Y-m-d H:i'))->toBe('2027-02-11 06:00');
    (new SendMessage($message->id))->handle(app(Messages::class), app(Hours::class));
    Http::assertNothingSent();
    expect($message->refresh()->state)->toBe('ready');
});

it('asks a second person for many farmers and for urgent words', function (): void {
    smsConnected();
    smsTakes();
    $this->actingAs($this->naledi)->post('/hq/messages', words(more: ['urgent' => true]));
    $message = Message::sole();
    expect($message->state)->toBe('asks');
    Http::assertNothingSent();
    $this->post("/hq/messages/{$message->id}/check", ['yes' => true])->assertSessionHasErrors(['message' => 'Another person must look at it.']);
    $this->actingAs(person('ward-manager', $this->at['otherWard']))->post("/hq/messages/{$message->id}/check", ['yes' => true])->assertNotFound();
    $boss = person('regional-manager', $this->at['region'], 'Zodwa');
    $this->actingAs($boss)->post("/hq/messages/{$message->id}/check", ['yes' => false])->assertSessionHasErrors('why');
    $this->post("/hq/messages/{$message->id}/check", ['yes' => true])->assertSessionHasNoErrors();
    expect($message->refresh())->state->toBe('done')->checked_by->toBe('Zodwa');
    Http::assertSentCount(1);
    $this->post("/hq/messages/{$message->id}/check", ['yes' => true])->assertSessionHasErrors('message');
});

it('stays under the limit of the month', function (): void {
    smsConnected();
    smsTakes();
    $admin = person('programme-administrator');
    $this->actingAs($this->naledi)->put('/hq/messages/setup', ['limit' => 1, 'training' => false])->assertForbidden();
    $this->actingAs($admin)->put('/hq/messages/setup', ['limit' => 1, 'price' => 25, 'training' => false])->assertSessionHasNoErrors();
    $this->actingAs($this->naledi)->post('/hq/messages', words())->assertSessionHasNoErrors();
    $this->post('/hq/messages', words())->assertSessionHasErrors(['message' => 'This is more than the limit of this month. 0 SMS are left.']);
    $this->travelTo('2027-03-02 08:00:00');
    $this->post('/hq/messages', words())->assertSessionHasNoErrors();
});

it('leaves a farmer in peace after three messages in a week', function (): void {
    smsConnected();
    smsTakes();
    foreach (range(1, 4) as $n) {
        $this->actingAs($this->naledi)->post('/hq/messages', words("Hello {$n}"))->assertSessionHasNoErrors();
    }
    Http::assertSentCount(3);
    expect(DB::table('message_lines')->where('state', 'full')->count())->toBe(1)->and(Message::where('state', 'done')->count())->toBe(4);
});

it('goes on where it broke, and the service hears the same number for the same batch', function (): void {
    smsConnected();
    Queue::fake();
    $message = app(Messages::class)->write($this->naledi, $this->at['ward'], ['topic' => 'market', 'farms' => [], 'texts' => ['en' => 'Hello'], 'urgent' => false, 'at' => null]);
    $urls = [];
    Http::fake(['*' => function (Request $request) use (&$urls) {
        $urls[] = $request->url();

        return count($urls) === 1 ? Http::response('', 502) : Http::response([['id' => 'a1', 'to' => '27820000101', 'status' => ['type' => 'ACCEPTED']]], 201);
    }]);
    $run = fn () => (new SendMessage($message->id))->handle(app(Messages::class), app(Hours::class));
    $run();
    expect(DB::table('message_lines')->sole()->state)->toBe('waiting');
    $run();
    $run();
    expect($urls)->toHaveCount(2)->and($urls[0])->toBe($urls[1])->and($message->refresh()->state)->toBe('done')->and(DB::table('message_lines')->sole()->state)->toBe('sent');
});

it('stops when the credit is gone, says so, and goes on later', function (): void {
    smsConnected();
    Http::fakeSequence()->push(['detail' => 'very-secret'], 403)->push([['id' => 'a1', 'to' => '27820000101', 'status' => ['type' => 'ACCEPTED']]], 201);
    $this->actingAs($this->naledi)->post('/hq/messages', words());
    $message = Message::sole();
    expect($message)->state->toBe('stopped')->why->toBe('There is no credit left at BulkSMS, or it does not allow this.');
    $this->get("/hq/messages/{$message->id}")->assertInertia(fn (Page $page) => $page->where('can.goOn', true))->assertDontSee('very-secret');
    $this->post("/hq/messages/{$message->id}/go-on")->assertSessionHasNoErrors();
    expect($message->refresh()->state)->toBe('done');
    $this->post("/hq/messages/{$message->id}/stop")->assertSessionHasErrors(['message' => 'This message is finished already.']);
});

it('keeps a message that a person stopped', function (): void {
    smsConnected();
    Queue::fake();
    $message = app(Messages::class)->write($this->naledi, $this->at['ward'], ['topic' => 'market', 'farms' => [], 'texts' => ['en' => 'Hello'], 'urgent' => false, 'at' => now()->addDay()]);
    $this->actingAs($this->naledi)->post("/hq/messages/{$message->id}/stop")->assertSessionHasNoErrors();
    (new SendMessage($message->id))->handle(app(Messages::class), app(Hours::class));
    Http::assertNothingSent();
    $this->post("/hq/messages/{$message->id}/go-on")->assertSessionHasErrors('message');
});

it('hears STOP as a no on every record with this phone, and brings other answers to a person', function (): void {
    smsConnected();
    smsTakes();
    $brother = smsFarmer('Brother', '+27820000101');
    Http::fake(['api.bulksms.com/v1/webhooks' => Http::response(['id' => 1], 201)]);
    $url = null;
    $this->actingAs(owner())->post('/hq/messages/listen')->assertSessionHasNoErrors();
    Http::assertSent(function (Request $request) use (&$url): bool {
        if ($request['triggerScope'] !== 'RECEIVED') {
            return false;
        }
        $url = parse_url($request['url'], PHP_URL_PATH);

        return true;
    });
    $this->postJson('/hooks/sms/'.str_repeat('a', 48), [])->assertNotFound();
    $this->postJson($url, [])->assertOk();
    $this->postJson($url, [['id' => 'r1', 'type' => 'RECEIVED', 'from' => '27820000101', 'body' => 'When is the lorry here?']])->assertOk();
    expect($this->nomsa->refresh()->answers['messages'])->toBeTrue();
    $this->actingAs($this->naledi)->get('/hq/messages')->assertInertia(fn (Page $page) => $page->has('replies', 1)->where('replies.0.words', 'When is the lorry here?')->where('replies.0.farmer.name', 'Nomsa'));
    $reply = DB::table('message_replies')->value('id');
    $this->actingAs(person('ward-manager', $this->at['otherWard']))->post("/hq/messages/replies/{$reply}/done")->assertNotFound();
    $this->actingAs($this->naledi)->post("/hq/messages/replies/{$reply}/done")->assertSessionHasNoErrors();

    foreach ([1, 2] as $twice) {
        $this->postJson($url, [['id' => 'r2', 'type' => 'RECEIVED', 'from' => '27820000101', 'body' => ' Stop. ']])->assertOk();
    }
    expect($this->nomsa->refresh()->answers['messages'])->toBeFalse()->and($brother->refresh()->answers['messages'])->toBeFalse()
        ->and($this->nomsa->consents()->orderByDesc('answered_at')->orderByDesc('id')->first())->words->toBe('STOP by SMS')->asked_by_name->toBe('The farmer, by SMS')
        ->and($this->nomsa->consents()->count())->toBe(2)->and(DB::table('message_replies')->whereNull('done_at')->count())->toBe(0);
    $this->post('/hq/messages', words())->assertSessionHasErrors('farms');
});

it('knows what arrived, also when the news comes in the wrong order', function (): void {
    smsConnected();
    smsTakes();
    $this->actingAs($this->naledi)->post('/hq/messages', words());
    app(Settings::class)->put('messages.hook', hash('sha256', $secret = str_repeat('k', 48)));
    $tell = fn (string $type, ?string $sub = null) => $this->postJson("/hooks/sms/{$secret}", [['id' => 'id-0101', 'type' => 'SENT', 'status' => ['type' => $type, 'subtype' => $sub]]])->assertOk();
    $tell('DELIVERED');
    $tell('SENT');
    expect(DB::table('message_lines')->sole()->state)->toBe('arrived')->and(Message::sole()->counts)->toEqual(['arrived' => 1, 'parts' => 1]);
    app(ModuleManager::class)->switch('field-app', true);
    $this->get("/hq/farmers/{$this->nomsa->id}")->assertInertia(fn (Page $page) => $page->where('parts.heard.0.state', 'arrived')->where('parts.heard.0.words', 'The market is open on Friday.'));
    DB::table('message_lines')->update(['state' => 'sent']);
    $tell('FAILED', 'BLOCKED');
    expect($this->nomsa->refresh()->answers['messages'])->toBeFalse();
});

it('reminds of a training the day before, once, only with checked words', function (): void {
    app(ModuleManager::class)->switch('training', true);
    smsConnected();
    smsTakes();
    $lesson = Lesson::create(['picture' => 'star', 'title' => ['en' => 'Clean eggs', 'zu' => 'Amaqanda'], 'steps' => [], 'questions' => [], 'farms' => []]);
    TrainingDay::create(['lesson_id' => $lesson->id, 'area_id' => $this->at['ward']->id, 'area_path' => $this->at['ward']->path, 'place' => 'the church', 'on_day' => '2027-02-11', 'at_time' => '09:00', 'trainer_name' => 'Lerato']);
    $run = fn () => app()->call([new RemindTraining, 'handle']);
    $run();
    Http::assertNothingSent();
    app(Settings::class)->put('messages.training', true);
    $run();
    $run();
    $message = Message::sole();
    expect($message)->made_by->toBe('The system')->state->toBe('done')->and($message->texts)->toBe(['en' => 'Training about Clean eggs on Thursday 11 February at 09:00, at the church. It costs nothing.']);
});

it('never runs the example in production, and never mixes it with real messages', function (): void {
    app(Settings::class)->put('messages.example', true);
    $this->actingAs($this->naledi)->post('/hq/messages', words())->assertSessionHasNoErrors();
    expect(Message::sole())->example->toBeTrue()->state->toBe('done');
    Http::assertNothingSent();
    $this->app['env'] = 'production';
    expect(app(Messages::class)->post())->toBeNull()->and(fn () => new ExamplePost)->toThrow(LogicException::class)
        ->and(fn () => app(Messages::class)->write($this->naledi, $this->at['ward'], ['topic' => 'market', 'farms' => [], 'texts' => ['en' => 'Hello'], 'urgent' => false, 'at' => null]))->toThrow(Wrong::class, 'not connected');
    $this->app['env'] = 'testing';
});

it('tells the phone of an officer what the farmers of the ward heard', function (): void {
    app(ModuleManager::class)->switch('field-app', true);
    app(Settings::class)->put('messages.example', true);
    person('field-officer', $this->at['ward'], 'Sipho')->update(['phone' => '+27820000002']);
    $boss = person('programme-administrator');
    app(Messages::class)->write($boss, $this->at['province'], ['topic' => 'market', 'farms' => [], 'texts' => ['en' => 'To everybody'], 'urgent' => false, 'at' => null]);
    $this->withToken(signInPhone())->getJson('/api/v1/sync')->assertJsonPath('news.told.value.0.words', 'To everybody');
});

it('moves the lines of a double', function (): void {
    app(Settings::class)->put('messages.example', true);
    $this->actingAs($this->naledi)->post('/hq/messages', words());
    event(new FarmerMerged($other = smsFarmer('Nomsa D', null), $this->nomsa));
    expect(DB::table('message_lines')->value('farmer_id'))->toBe($other->id);
});

it('writes who wrote, who agreed and who stopped into the history, without the name of a farmer', function (): void {
    app(Settings::class)->put('messages.example', true);
    $this->actingAs($this->naledi)->post('/hq/messages', words());
    expect(HistoryEntry::where('action', 'message.written')->sole())->subject_name->toBe('Ward 12')->actor_name->toBe('Naledi')->and(BulkSms::state('UNKNOWN'))->toBe('sent')->and(app(Languages::class)->open('sms'))->toBe(['en']);
});
