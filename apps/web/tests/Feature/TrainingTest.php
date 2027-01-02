<?php

use App\Platform\History\HistoryEntry;
use App\Platform\Modules\ModuleManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Training\Advice;
use Modules\Training\CountNeeds;
use Modules\Training\Lesson;
use Modules\Training\LessonFile;
use Modules\Training\Needs;
use Modules\Training\StartContent;
use Modules\Training\Training;
use Modules\Training\TrainingDay;

beforeEach(function (): void {
    Storage::fake();
    app(ModuleManager::class)->switch('training', true);
    $this->at = places();
    $this->lerato = person('trainer', $this->at['ward'], 'Lerato');
    $this->admin = person('programme-administrator', null, 'Sibusiso');
    app(StartContent::class)->add();
    $this->eggs = Lesson::where('key', 'good-eggs')->sole();
    $this->eggs->update(['published_at' => now()]);
});

/** @param array<string, mixed> $more */
function learner(string $name, array $more = [], string $at = 'ward'): Farmer
{
    return app(Farmers::class)->add(test()->lerato, test()->at[$at], ['name' => $name, 'farms' => ['eggs'], ...$more]);
}

function planned(?string $day = null): TrainingDay
{
    return app(Training::class)->plan(test()->lerato, test()->eggs, test()->at['ward'], ['place' => 'School hall', 'on_day' => $day ?? today()->toDateString(), 'at_time' => '09:00']);
}

/** @return array<string, mixed> */
function lessonForm(array $more = []): array
{
    return ['picture' => 'egg', 'title' => ['en' => 'Eggs'], 'farms' => ['eggs'], 'months' => [1], 'minutes' => 3,
        'steps' => [['id' => 's1', 'picture' => 'egg', 'text' => ['en' => 'Fetch the eggs.']]],
        'questions' => [['id' => 'q1', 'text' => ['en' => 'When?'], 'right' => 0, 'options' => [['picture' => 'morning', 'text' => ['en' => 'Morning']], ['picture' => 'sun', 'text' => ['en' => 'Noon']]]]], ...$more];
}

it('brings lessons and advice as drafts, one time, and never writes over what somebody changed', function (): void {
    expect(Lesson::count())->toBe(8)->and(Lesson::open()->count())->toBe(1)->and(Advice::count())->toBe(9)->and(Advice::whereNotNull('published_at')->count())->toBe(0);
    $this->eggs->update(['title' => ['en' => 'Our eggs']]);
    expect(app(StartContent::class)->add())->toBe(0)->and($this->eggs->refresh()->name())->toBe('Our eggs');
});

it('has pictures, a right answer and one place for every text in the lessons it brings', function (): void {
    $drawn = file_get_contents(resource_path('js/art/art.ts'));
    foreach (Lesson::all() as $lesson) {
        expect($lesson->languages())->toBe(['en'])->and(array_unique(array_keys($lesson->texts())))->toHaveCount(count($lesson->texts()));
        $pictures = [$lesson->picture, ...array_column($lesson->steps, 'picture')];
        foreach ($lesson->questions as $question) {
            expect($question['right'])->toBeLessThan(count($question['options']));
            $pictures = [...$pictures, ...array_column($question['options'], 'picture')];
        }
        foreach ($pictures as $picture) {
            expect($drawn)->toContain("\t{$picture}: ");
        }
    }
});

it('only lets a person who writes lessons change them, and hides drafts from everybody else', function (): void {
    $draft = Lesson::where('key', 'fish-pond')->sole();
    $this->actingAs($this->lerato)->get('/hq/training/lessons')->assertInertia(fn (Page $page) => $page->has('lessons', 1)->where('write', false));
    $this->get("/hq/training/lessons/{$draft->id}")->assertNotFound();
    $this->put("/hq/training/lessons/{$this->eggs->id}", lessonForm())->assertForbidden();
    $this->actingAs($this->admin)->get('/hq/training/lessons')->assertInertia(fn (Page $page) => $page->has('lessons', 8));
    $this->put("/hq/training/lessons/{$draft->id}/open", ['open' => true])->assertSessionHasErrors('checkedBy');
    $this->put("/hq/training/lessons/{$draft->id}/open", ['open' => true, 'checkedBy' => 'Dr Mokoena'])->assertSessionHasNoErrors();
    expect($draft->refresh()->published_at)->not->toBeNull()->and(HistoryEntry::where('action', 'lesson.opened')->sole()->after)->toBe(['checked by' => 'Dr Mokoena']);
});

it('saves a lesson, and explains what is missing', function (): void {
    $this->actingAs($this->admin)->post('/hq/training/lessons', lessonForm())->assertSessionHasNoErrors();
    expect(Lesson::whereNull('key')->sole())->published_at->toBeNull()->months->toBe([1]);
    $this->post('/hq/training/lessons', lessonForm(['title' => ['en' => '']]))->assertSessionHasErrors('title.en');
    $this->post('/hq/training/lessons', lessonForm(['steps' => []]))->assertSessionHasErrors('steps');
    $bad = lessonForm();
    $bad['questions'][0]['right'] = 5;
    $this->post('/hq/training/lessons', $bad)->assertSessionHasErrors('questions.0.right');
    $this->post('/hq/training/lessons', lessonForm(['title' => ['en' => 'Eggs', 'xx' => 'Oh']]))->assertSessionHasErrors('title');
});

it('keeps videos and voices, looks inside the file, and erases a voice when its text changes', function (): void {
    $sound = fn () => realFile('a.webm', hex2bin('1a45dfa39f4286810142f7810142f2810442f381084282847765626d42878104428581021853806701ffffffffffffff').str_repeat("\0", 200));
    $url = "/hq/training/lessons/{$this->eggs->id}";
    $this->actingAs($this->admin)->post("{$url}/files", ['kind' => 'sound', 'language' => 'en', 'part' => 's1', 'file' => $sound()])->assertSessionHasNoErrors();
    $this->post("{$url}/files", ['kind' => 'sign', 'language' => 'en', 'file' => $sound()])->assertSessionHasNoErrors();
    $this->post("{$url}/files", ['kind' => 'video', 'language' => 'en', 'file' => realFile('film.mp4', '<?php echo 1;')])->assertSessionHasErrors('file');
    $this->post("{$url}/files", ['kind' => 'sound', 'language' => 'en', 'part' => 's99', 'file' => $sound()])->assertSessionHasErrors('part');
    expect(LessonFile::where('kind', 'sign')->sole()->language)->toBe('sfs');

    $voice = LessonFile::where('kind', 'sound')->sole();
    auth()->logout();
    $this->get("/api/v1/lesson-files/{$voice->id}")->assertOk()->assertHeader('Content-Type', 'audio/webm');

    $this->actingAs($this->admin)->put($url, lessonForm());
    expect(LessonFile::pluck('kind')->all())->toBe(['sign']);
    Storage::assertMissing($voice->path);
});

it('plans a day in the own ward only, with an open lesson', function (): void {
    $form = ['lesson' => $this->eggs->id, 'ward' => $this->at['ward']->id, 'place' => 'School hall', 'day' => today()->toDateString(), 'time' => '09:00'];
    $this->actingAs($this->lerato)->post('/hq/training/days', $form)->assertSessionHasNoErrors();
    $this->post('/hq/training/days', [...$form, 'ward' => $this->at['farWard']->id])->assertSessionHasErrors('ward');
    $this->post('/hq/training/days', [...$form, 'lesson' => Lesson::where('key', 'fish-pond')->value('id')])->assertSessionHasErrors('lesson');
    $this->post('/hq/training/days', [...$form, 'day' => today()->subDay()->toDateString()])->assertSessionHasErrors('day');
    $this->get('/hq/training')->assertInertia(fn (Page $page) => $page->has('days', 1)->where('days.0.place', 'School hall'));
    $this->actingAs(person('trainer', $this->at['farWard']))->get('/hq/training/days/'.TrainingDay::sole()->id)->assertNotFound();
});

it('marks who came, takes it back, and the newest mark counts', function (): void {
    $day = planned();
    $thandi = learner('Thandi');
    $url = "/hq/training/days/{$day->id}";
    $this->actingAs($this->lerato)->post("{$url}/came", ['farmer' => $thandi->id, 'came' => true])->assertSessionHasNoErrors();
    $this->post("{$url}/came", ['farmer' => $thandi->id, 'came' => true]);
    expect($day->refresh()->came)->toBe(1)->and(DB::table('farmer_lessons')->sole()->came_at)->not->toBeNull();
    // An older mark from a phone that comes online late.
    app(Training::class)->came($this->lerato, $day, $thandi, false, now()->subHour());
    expect($day->refresh()->came)->toBe(1);
    $this->travel(1)->minutes();
    $this->post("{$url}/came", ['farmer' => $thandi->id, 'came' => false]);
    expect($day->refresh()->came)->toBe(0)->and(DB::table('farmer_lessons')->sole()->came_at)->toBeNull();
    $far = learner('Far', at: 'farWard');
    $this->post("{$url}/came", ['farmer' => $far->id, 'came' => true])->assertNotFound();
    expect(HistoryEntry::where('action', 'training.came')->pluck('subject_name')->all())->toBe([$thandi->number]);
});

it('finishes a day, and cancels one only when nobody came', function (): void {
    $day = planned();
    $url = "/hq/training/days/{$day->id}";
    $this->actingAs($this->lerato)->post("{$url}/cancel", ['reason' => ''])->assertSessionHasErrors('reason');
    app(Training::class)->came($this->lerato, $day, learner('Thandi'), true);
    $this->post("{$url}/cancel", ['reason' => 'Rain'])->assertSessionHasErrors('reason');
    $this->put("{$url}/done", ['done' => true])->assertSessionHas('notice');
    expect($day->refresh()->done_at)->not->toBeNull();
    $other = planned(today()->addWeek()->toDateString());
    $this->post("/hq/training/days/{$other->id}/came", ['farmer' => learner('Early')->id, 'came' => true])->assertSessionHasErrors('came');
    $this->post("/hq/training/days/{$other->id}/cancel", ['reason' => 'Rain'])->assertSessionHasNoErrors();
    $this->put("/hq/training/days/{$other->id}/done", ['done' => true])->assertNotFound();
});

it('knows who still needs a lesson', function (): void {
    $came = learner('Came');
    $passed = learner('Passed');
    learner('Needs');
    learner('Fish only', ['farms' => ['fish']]);
    learner('Far', at: 'farWard');
    app(Farmers::class)->leave(learner('Left'), true, null);
    $training = app(Training::class);
    $training->came($this->lerato, planned(), $came, true);
    $training->learn($this->lerato, $passed, $this->eggs, [0, 1, 0]);

    $this->actingAs($this->lerato)->get("/hq/training/need/{$this->eggs->id}")->assertInertia(fn (Page $page) => $page->has('farmers', 1)->where('farmers.0.name', 'Needs'));
    $this->get('/hq/training')->assertInertia(fn (Page $page) => $page->missing('need')->loadDeferredProps(fn (Page $later) => $later->has('need', 1)->where('need.0.farmers', 1)));
});

it('shows a manager of many wards where most farmers wait, from numbers counted in the background', function (): void {
    foreach (['Ward 40', 'Ward 41'] as $name) {
        $this->at['region']->addBelow($name);
    }
    learner('One');
    learner('Two');
    learner('Three', at: 'otherWard');
    app(CountNeeds::class)->handle(app(Needs::class), app(ModuleManager::class));
    $themba = person('regional-manager', $this->at['region'], 'Themba');
    $this->actingAs($themba)->get("/hq/training/need/{$this->eggs->id}")->assertInertia(fn (Page $page) => $page->component('training/NeedWards')
        ->where('farmers', 3)->where('wards.0.name', 'Ward 12')->where('wards.0.farmers', 2)->has('wards', 2));
    $this->get("/hq/training/need/{$this->eggs->id}?ward={$this->at['otherWard']->id}")->assertInertia(fn (Page $page) => $page->component('training/Need')->has('farmers', 1));
    // It counts again by itself when somebody learned it.
    app(Training::class)->learn($this->lerato, Farmer::where('name', 'Three')->sole(), $this->eggs, [0, 1, 0]);
    $this->get("/hq/training/need/{$this->eggs->id}")->assertInertia(fn (Page $page) => $page->where('farmers', 2)->has('wards', 1));
});

it('gives a certificate for two of three right answers, once, and a pass stays', function (): void {
    $thandi = learner('Thandi');
    $training = app(Training::class);
    expect($training->learn($this->lerato, $thandi, $this->eggs, [1, 0, 0]))->passed->toBeFalse()->certificate->toBeNull();
    $first = $training->learn($this->lerato, $thandi, $this->eggs, [0, 1, 1]);
    expect($first)->right->toBe(2)->passed->toBeTrue()->certificate->toMatch('/^C-[2-9A-Z]{4}-[2-9A-Z]{4}$/');
    expect($training->learn($this->lerato, $thandi, $this->eggs, [1, 0, 1])['certificate'])->toBe($first['certificate'])
        ->and(DB::table('farmer_lessons')->sole()->right)->toBe(2);

    $this->actingAs($this->lerato)->get("/hq/farmers/{$thandi->id}/certificates/{$this->eggs->id}")->assertInertia(fn (Page $page) => $page->where('name', 'Thandi')->where('number', $first['certificate']));
    auth()->logout();
    // A stranger hears that it is real, and never whose it is.
    $this->get('/certificate/'.strtolower($first['certificate']))->assertInertia(fn (Page $page) => $page->where('lesson', 'Clean eggs sell better')->missing('name'))->assertDontSee('Thandi');
    $this->get('/certificate/C-2222-2222')->assertInertia(fn (Page $page) => $page->where('lesson', null));
});

it('shows a farmer the lessons and the advice of this month for what she farms', function (): void {
    $this->travelTo('2027-01-15 10:00');
    Lesson::query()->update(['published_at' => now()]);
    Advice::query()->update(['published_at' => now()]);
    $thandi = learner('Thandi', ['phone' => '+27821234567']);
    $near = Advice::where('key', 'heat-hens')->sole();
    $near->update(['area_id' => $this->at['farWard']->id, 'area_path' => $this->at['farWard']->path]);

    $this->actingAs($thandi->user)->get('/my/lessons')->assertInertia(fn (Page $page) => $page->has('advice', 0)
        ->where('lessons', fn ($lessons) => $lessons->pluck('name')->sort()->values()->all() === ['Clean eggs sell better', 'Clean hands, clean food', 'Healthy chickens']));
    $near->update(['area_id' => $this->at['region']->id, 'area_path' => $this->at['region']->path]);
    $this->get('/my/lessons')->assertInertia(fn (Page $page) => $page->has('advice', 1)->where('advice.0.picture', 'can'));
    $this->travelTo('2027-06-15 10:00');
    $this->withSession(['signed_in_at' => now()->getTimestamp()]);
    $this->get('/my/lessons')->assertInertia(fn (Page $page) => $page->where('advice.0.picture', 'house'));

    $this->postJson("/my/lessons/{$this->eggs->id}", ['answers' => [0, 1, 0]])->assertOk()->assertJsonPath('passed', true);
    $this->get("/my/lessons/{$this->eggs->id}/certificate")->assertInertia(fn (Page $page) => $page->where('name', 'Thandi'));
});

it('writes advice for an area, and checks it before farmers see it', function (): void {
    $form = ['picture' => 'rain', 'text' => ['en' => 'Heavy rain comes. Open your drains.'], 'farms' => ['vegetables'], 'months' => [1, 2], 'area' => $this->at['region']->id];
    $this->actingAs($this->admin)->post('/hq/training/advice', $form)->assertSessionHasNoErrors();
    $advice = Advice::whereNull('key')->sole();
    expect($advice)->published_at->toBeNull()->area_path->toBe($this->at['region']->path);
    $this->put("/hq/training/advice/{$advice->id}/open", ['open' => true, 'checkedBy' => 'Dr Mokoena'])->assertSessionHasNoErrors();
    $this->post('/hq/training/advice', [...$form, 'text' => ['en' => '']])->assertSessionHasErrors('text.en');
    $this->actingAs($this->lerato)->get('/hq/training/advice')->assertForbidden();
});

it('moves what a double learned to the record that stays', function (): void {
    [$keep, $double] = [learner('Thandi'), learner('Thandi N')];
    $number = app(Training::class)->learn($this->lerato, $double, $this->eggs, [0, 1, 0])['certificate'];
    app(Training::class)->came($this->lerato, planned(), $double, true);
    app(Farmers::class)->merge($keep, $double);
    expect(DB::table('farmer_lessons')->where('farmer_id', $keep->id)->sole()->certificate)->toBe($number)
        ->and(DB::table('training_guests')->sole()->farmer_id)->toBe($keep->id);
});

describe('on the phone', function (): void {
    beforeEach(function (): void {
        app(ModuleManager::class)->switch('field-app', true);
        $this->lerato->update(['phone' => '+27820000003']);
        $this->token = signInPhone('0820000003');
    });

    it('gives a trainer the lessons, the days and the farmers, and only once', function (): void {
        learner('Thandi');
        planned();
        $first = $this->withToken($this->token)->getJson('/api/v1/sync')->assertOk()->assertJsonPath('me.write', false)->assertJsonCount(1, 'farmers')
            ->assertJsonCount(1, 'news.lessons.value')->assertJsonCount(1, 'news.days.value')->json('news');
        $has = http_build_query(['has' => array_map(fn (array $one) => $one['mark'], $first)]);
        expect($this->getJson("/api/v1/sync?{$has}")->assertOk()->json('news'))->toBe([]);
        app(ModuleManager::class)->switch('training', false);
        $this->getJson("/api/v1/sync?{$has}")->assertJsonPath('news.lessons.value', null)->assertJsonPath('news.lessons.mark', 'off');
    });

    it('does a whole training day that was written down without network, and a second time changes nothing', function (): void {
        $thandi = learner('Thandi');
        $id = (string) Str::uuid7();
        $work = [
            piece('training.add', ['id' => $id, 'lesson' => $this->eggs->id, 'area' => $this->at['ward']->id, 'place' => 'Under the tree', 'day' => today()->toDateString()]),
            piece('training.came', ['training' => $id, 'farmer' => $thandi->id, 'came' => true]),
            piece('training.done', ['training' => $id, 'done' => true]),
            piece('lesson.done', ['farmer' => $thandi->id, 'lesson' => $this->eggs->id, 'answers' => [0, 1, 0]]),
        ];
        expect(array_column(sendWork($this->token, ...$work), 'status'))->toBe(['done', 'done', 'done', 'done']);
        sendWork($this->token, ...$work);
        expect(TrainingDay::sole())->came->toBe(1)->done_at->not->toBeNull()->trainer_name->toBe('Lerato')->and(DB::table('farmer_lessons')->count())->toBe(1);
        $this->getJson('/api/v1/sync')->assertJsonPath("farmers.0.learned.{$this->eggs->id}", 'passed')->assertJsonPath('news.days.value.0.guests', [$thandi->id]);
    });

    it('gives advice with the wards it is for', function (): void {
        Advice::query()->whereIn('key', ['heat-hens', 'pick-fruit'])->update(['published_at' => now()]);
        Advice::where('key', 'pick-fruit')->update(['area_id' => $this->at['otherRegion']->id, 'area_path' => $this->at['otherRegion']->path]);
        $this->withToken($this->token)->getJson('/api/v1/sync')->assertJsonCount(1, 'news.advice.value')->assertJsonPath('news.advice.value.0.wards', null);
    });

    it('says in plain words what a phone may not do', function (): void {
        $far = learner('Far', at: 'farWard');
        $results = sendWork($this->token,
            piece('training.add', ['id' => (string) Str::uuid7(), 'lesson' => $this->eggs->id, 'area' => $this->at['farWard']->id, 'place' => 'X', 'day' => today()->toDateString()]),
            piece('training.came', ['training' => (string) Str::uuid7(), 'farmer' => $far->id, 'came' => true]),
            piece('lesson.done', ['farmer' => $far->id, 'lesson' => $this->eggs->id, 'answers' => [0]]),
            piece('farmer.change', ['farmer' => learner('Near')->id, 'was' => [], 'now' => ['name' => 'Other']]),
        );
        expect(array_column($results, 'status'))->toBe(array_fill(0, 4, 'refused'))->and($results[0]['message'])->toBe('You do not give training in this ward any more.');
    });
});
