<?php

use App\Models\User;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route as Door;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Farmers\Farmer;

/** @return list<Door> */
function doors(): array
{
    return array_values(array_filter(Route::getRoutes()->getRoutes(), fn (Door $one): bool => ! str_starts_with($one->uri(), '_')));
}

/** @return list<string> */
function guards(Door $door): array
{
    return array_map(fn ($one): string => is_string($one) ? $one : 'closure', $door->gatherMiddleware());
}

it('has a lock on every door, or says why it stands open', function (): void {
    // Everybody may come in here. Each one is meant to be so.
    $open = [
        '/' => 'the first page', 'up' => 'for the server', 'status' => 'for the load balancer', 'sign-in' => '', 'sign-in/code' => '', 'sign-in/phone' => '', 'sign-in/second' => '', 'sign-in/who' => '', 'welcome/{token}' => 'a secret address',
        'language' => 'only the own cookie', 'voice/{file}' => 'recorded texts of the pages', 'brand/{file}' => 'the logo', 'certificate/{number}' => 'without a name', 'slip/{number}' => 'without a name', 'plants/{code}' => 'without a name', 'results/{token}' => 'a secret address, without names',
        'demo' => '', 'help' => '', 'privacy' => '', 'install/{code}' => 'works once', 'market' => '', 'market/join' => '', 'market/join/code' => '', 'market/photo/{offer}' => 'food, never a person', 'partners' => 'a guide', 'partners/openapi.json' => 'a guide',
        'hooks/sms/{secret}' => 'a secret address', 'api/v1/care/begin' => 'works once', 'api/v1/lesson-files/{file}' => 'lessons are for everybody',
        'api/v1/sign-in/phone' => '', 'api/v1/sign-in/code' => '', 'api/v1/sign-in/who' => '', 'api/v1/sign-in/second' => '',
    ];
    // Signed in is enough, because the page shows only what belongs to this person. The test below tries to take what belongs to others.
    $own = '#^(my/|ask/|guides$|home$|me$|me/|second-step$|sign-out$|people/\{person\}/phones/|hq/(alerts|jobs|areas/choose|audit/points/|jobs/|animals/problems/|crops/problems/|weighing/slips/))#';
    $wrong = [];
    foreach (doors() as $door) {
        $all = implode(' ', guards($door));
        $uri = $door->uri();
        $known = str_contains($all, 'KnowDevice') || str_contains($all, 'KnowPartner') || str_contains($all, 'KnowCustomer') || str_contains($all, 'signed');
        $name = implode(',', $door->methods()).' '.$uri;
        if (isset($open[$uri])) {
            // Who can send something without a name can send a lot of it. Signing in counts its tries itself.
            if (array_diff($door->methods(), ['GET', 'HEAD']) !== [] && ! str_contains($all, 'throttle') && ! str_starts_with($uri, 'sign-in') && $uri !== 'welcome/{token}') {
                $wrong[] = "{$name} has no limit";
            }
        } elseif (! $known && preg_match('/(^| )auth( |$|:)/', $all) !== 1) {
            $wrong[] = "{$name} stands open";
        } elseif (! $known && ! str_contains($all, 'may:') && preg_match($own, $uri) !== 1) {
            $wrong[] = "{$name} asks for no right";
        }
    }
    expect($wrong)->toBe([]);
});

it('gives nobody the things of another ward', function (): void {
    // A morning in the week. At night SMS wait for the morning, and the queue of the tests cannot wait.
    $this->travelTo(now('Africa/Johannesburg')->next('Tuesday')->setTime(10, 0));
    $this->artisan('tshala:demo')->assertSuccessful();
    app()->forgetScopedInstances();
    $ward = Area::where('name', 'Ward 12')->sole();
    // A person with every role of a ward, in a ward at the other end of the country. And a farmer there.
    $far = Area::nation()->addBelow('Far province')->addBelow('Far region')->addBelow('Far ward');
    $stranger = User::factory()->create(['name' => 'Stranger', 'is_staff' => true]);
    foreach (['ward-manager', 'field-officer', 'trainer', 'weighing-clerk'] as $role) {
        Assignment::create(['user_id' => $stranger->id, 'role' => $role, 'area_id' => $far->id]);
    }
    $officer = User::factory()->create(['name' => 'Far farmer', 'is_staff' => false]);
    Assignment::create(['user_id' => $officer->id, 'role' => 'farmer', 'area_id' => $far->id]);

    // Words that most forms take, so that the door says no and not the form.
    $form = ['yes' => true, 'why' => 'A reason', 'words' => 'Some words', 'reason' => 'A reason', 'answer' => 'An answer', 'note' => 'A note', 'name' => 'A name', 'kind' => 'other', 'day' => today()->toDateString(), 'what' => 'done', 'amount' => 1, 'number' => 1, 'code' => '123456', 'text' => 'Text'];
    $people = Farmer::where('area_id', $ward->id)->pluck('name')->all();
    $tried = 0;
    $wrong = [];
    foreach (doors() as $door) {
        if (! in_array('auth', guards($door), true) || $door->parameterNames() === []) {
            continue;
        }
        $action = $door->getActionName();
        if (! str_contains($action, '@')) {
            continue;
        }
        [$class, $method] = explode('@', $action);
        $things = [];
        $open = true;
        foreach ((new ReflectionMethod($class, $method))->getParameters() as $one) {
            $type = $one->getType();
            if ($type instanceof ReflectionNamedType && in_array($one->getName(), $door->parameterNames(), true) && is_subclass_of($type->getName(), Model::class)) {
                /** @var Model $model */
                $model = new ($type->getName());
                $table = $model->getTable();
                $query = $model->newQuery();
                if (Schema::hasColumn($table, 'area_path')) {
                    $query->where('area_path', $ward->path);
                } elseif ($model instanceof Area) {
                    $query->whereKey($ward->id);
                } elseif ($model instanceof User) {
                    $query->whereIn('id', Assignment::where('area_id', $ward->id)->select('user_id'));
                } elseif (Schema::hasColumn($table, 'farmer_id')) {
                    $query->whereIn('farmer_id', Farmer::where('area_id', $ward->id)->select('id'));
                }
                $open = $open && ! $model instanceof Area && ! $model instanceof User && ! Schema::hasColumn($table, 'area_path') && ! Schema::hasColumn($table, 'farmer_id');
                $things[$one->getName()] = $query->orderBy($model->getKeyName())->first();
            }
        }
        // Without something of Ward 12 there is nothing to try. Words and numbers in an address are tried by the tests of their module.
        if ($things === [] || in_array(null, $things, true)) {
            continue;
        }
        $fill = [];
        foreach ($door->parameterNames() as $name) {
            $fill[$name] = isset($things[$name]) ? $things[$name]->getRouteKey() : 'x';
        }
        foreach ([$stranger, $officer] as $who) {
            foreach (array_diff($door->methods(), ['HEAD']) as $verb) {
                Auth::forgetGuards();
                app()->forgetScopedInstances();
                DB::beginTransaction();
                $url = preg_replace_callback('/\{(\w+)\??\}/', fn (array $one): string => (string) $fill[$one[1]], $door->uri());
                Cache::flush(); // so that a limit does not say no in place of the door
                $this->actingAs($who);
                $answer = $this->json($verb, '/'.$url, $form);
                if ($verb === 'GET' && $answer->isRedirect()) {
                    $answer = $this->getJson((string) $answer->headers->get('Location'));
                }
                $status = $answer->getStatusCode();
                DB::rollBack();
                $tried++;
                // A lesson or a crop belongs to everybody and may be read, but nobody of Ward 12 may stand on that page.
                if ($verb === 'GET' && $status === 200 && $open && ! Str::contains((string) $answer->getContent(), ['Ward 12', ...$people])) {
                    continue;
                }
                // 422 is the "no" of a rule deeper inside. Anything below 400 would be a way in.
                if (! in_array($status, [403, 404, 422], true)) {
                    $wrong[] = "{$who->name} {$verb} {$door->uri()}: {$status}";
                }
            }
        }
    }
    expect($wrong)->toBe([])->and($tried)->toBeGreaterThan(300);
});
