<?php

use App\Models\User;
use App\Platform\History\HistoryEntry;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use App\Platform\People\Roles;
use Inertia\Testing\AssertableInertia as Page;

it('describes 24 roles that only use known abilities and never hold a forbidden pair', function (): void {
    $roles = app(Roles::class)->all();
    expect($roles)->toHaveCount(24);
    foreach ($roles as $role) {
        expect(array_diff($role->abilities, array_keys(Roles::ABILITIES)))->toBe([])
            ->and(Roles::clash($role->abilities))->toBeNull()
            ->and($role->level)->toBeIn(Area::LEVELS);
    }
});

it('lets a role work in its own area and below, and nowhere else', function (): void {
    $at = places();
    $manager = person('regional-manager', $at['region']);
    $access = app(Access::class);

    expect($access->may($manager, 'people.see', $at['region']))->toBeTrue()
        ->and($access->may($manager, 'people.see', $at['ward']))->toBeTrue()
        ->and($access->may($manager, 'people.see', $at['farWard']))->toBeFalse()
        ->and($access->may($manager, 'people.see', $at['province']))->toBeFalse()
        ->and($access->may($manager, 'modules.manage'))->toBeFalse();
});

it('ends a role on its last day', function (): void {
    $helper = person('field-officer', places()['ward']);
    Assignment::where('user_id', $helper->id)->update(['ends_on' => today()]);
    expect(app(Access::class)->may($helper, 'farmers.see'))->toBeTrue();

    $this->travel(1)->days();
    app(Access::class)->forget($helper);
    expect(app(Access::class)->may($helper, 'farmers.see'))->toBeFalse();
});

it('adds a person with a role, and writes it down', function (): void {
    $at = places();
    $this->actingAs(person('ward-manager', $at['ward']))->post('/hq/people', [
        'name' => 'Sipho', 'phone' => '082 123 4567', 'role' => 'field-officer', 'area' => $at['ward']->id,
    ])->assertSessionHasNoErrors();

    $sipho = User::where('name', 'Sipho')->sole();
    expect($sipho->phone)->toBe('+27821234567')
        ->and(app(Access::class)->may($sipho, 'weights.write', $at['ward']))->toBeTrue()
        ->and(HistoryEntry::where('subject_id', $sipho->id)->pluck('action')->all())->toEqualCanonicalizing(['person.added', 'role.given']);
});

it('stops a person from giving more than they may', function (string $giver, string $where, string $role, string $target): void {
    $at = [...places(), 'nation' => Area::nation()];
    $this->actingAs(person($giver, $at[$where]))->post('/hq/people', [
        'name' => 'Too Much', 'phone' => '0821234567', 'role' => $role, 'area' => $at[$target]->id,
    ])->assertSessionHasErrors('role');
    expect(User::where('name', 'Too Much')->exists())->toBeFalse();
})->with([
    'another ward' => ['ward-manager', 'ward', 'field-officer', 'otherWard'],
    'a second manager of the own ward' => ['ward-manager', 'ward', 'ward-manager', 'ward'],
    'the region above' => ['ward-manager', 'ward', 'trainer', 'region'],
    'money from a region' => ['regional-manager', 'region', 'payment-approver', 'nation'],
    'an administrator from a province' => ['provincial-manager', 'province', 'programme-administrator', 'nation'],
    'platform HQ from an administrator' => ['programme-administrator', 'nation', 'platform-hq', 'nation'],
    'a national role for one ward' => ['programme-administrator', 'nation', 'finance-manager', 'ward'],
]);

it('lets a regional manager add a ward manager below', function (): void {
    $at = places();
    $this->actingAs(person('regional-manager', $at['region']))
        ->post('/hq/people', ['name' => 'New', 'phone' => '0821234567', 'role' => 'ward-manager', 'area' => $at['ward']->id])->assertSessionHasNoErrors();
});

it('never lets a person change their own roles', function (): void {
    $admin = person('programme-administrator');
    $this->actingAs($admin)->post("/hq/people/{$admin->id}/roles", ['role' => 'finance-manager', 'area' => Area::nation()->id])->assertSessionHasErrors('role');
    $this->delete("/hq/people/{$admin->id}/roles/".Assignment::where('user_id', $admin->id)->value('id'))->assertSessionHasErrors('role');
    $this->put("/hq/people/{$admin->id}", ['do' => 'block', 'reason' => 'x'])->assertForbidden();
});

it('keeps two people for money, and the auditor alone', function (string $first, string $second): void {
    $someone = person($first, null, 'Someone');
    $this->actingAs(person('programme-administrator'))
        ->post("/hq/people/{$someone->id}/roles", ['role' => $second, 'area' => Area::nation()->id])->assertSessionHasErrors('role');
    expect($someone->assignments()->count())->toBe(1);
})->with([
    ['finance-manager', 'payment-approver'], ['payment-approver', 'finance-manager'],
    ['payment-approver', 'field-officer'], ['internal-auditor', 'trainer'], ['trainer', 'internal-auditor'],
]);

it('does not show people of another area', function (): void {
    $at = places();
    $near = person('field-officer', $at['ward'], 'Near');
    $far = person('field-officer', $at['farWard'], 'Far');
    $manager = person('regional-manager', $at['region'], 'Themba');

    $this->actingAs($manager)->get('/hq/people')->assertInertia(fn (Page $page) => $page->has('people', 2)->where('people.0.name', 'Near'));
    $this->get('/hq/people?search=far')->assertInertia(fn (Page $page) => $page->has('people', 0));
    $this->get("/hq/people/{$near->id}")->assertOk();
    $this->get("/hq/people/{$far->id}")->assertNotFound();
    $this->post("/hq/people/{$far->id}/roles", ['role' => 'trainer', 'area' => $at['ward']->id])->assertNotFound();
    $this->put("/hq/people/{$far->id}", ['do' => 'block', 'reason' => 'x'])->assertForbidden();
});

it('protects the people with national roles from a manager in the same ward', function (): void {
    $at = places();
    $both = person('field-officer', $at['ward'], 'Both');
    Assignment::create(['user_id' => $both->id, 'role' => 'programme-administrator', 'area_id' => Area::nation()->id]);

    $this->actingAs(person('ward-manager', $at['ward']))->put("/hq/people/{$both->id}", ['do' => 'block', 'reason' => 'x'])->assertForbidden();
    $this->put('/hq/people/'.owner()->id, ['do' => 'block', 'reason' => 'x'])->assertForbidden();
});

it('blocks a person at once, with a reason', function (): void {
    $at = places();
    $sipho = person('field-officer', $at['ward'], 'Sipho');
    $this->actingAs(person('ward-manager', $at['ward']));
    $this->put("/hq/people/{$sipho->id}", ['do' => 'block'])->assertSessionHasErrors('reason');
    $this->put("/hq/people/{$sipho->id}", ['do' => 'block', 'reason' => 'Lost phone'])->assertSessionHasNoErrors();

    expect(HistoryEntry::where('action', 'person.blocked')->sole()->reason)->toBe('Lost phone');
    $this->actingAs($sipho->fresh())->get('/home')->assertRedirect('/sign-in');
    $this->assertGuest();
});

it('shows each page only to roles that may see it', function (string $role, array $open, array $closed): void {
    $this->actingAs(person($role));
    foreach ($open as $address) {
        $this->get($address)->assertOk();
    }
    foreach ($closed as $address) {
        $this->get($address)->assertForbidden();
    }
})->with([
    ['programme-administrator', ['/home', '/me', '/hq/people', '/hq/people/new', '/hq/areas', '/hq/roles', '/hq/brand', '/hq/languages'], ['/hq', '/hq/modules', '/hq/integrations', '/hq/health', '/hq/history']],
    ['internal-auditor', ['/home', '/hq/history', '/hq/people'], ['/hq/people/new', '/hq/areas', '/hq/roles', '/hq/brand']],
    ['farmer', ['/home', '/me'], ['/hq', '/hq/people', '/hq/history', '/hq/areas', '/hq/roles', '/hq/languages', '/hq/areas/choose']],
]);

it('changes what a role may do, but not the fixed things and never a forbidden pair', function (): void {
    $this->actingAs(person('programme-administrator'));
    $trainer = app(Roles::class)->find('trainer')->abilities;
    $this->put('/hq/roles/trainer', ['abilities' => [...$trainer, 'farmers.write']])->assertSessionHasNoErrors();
    expect(app(Roles::class)->find('trainer')->abilities)->toContain('farmers.write');

    $this->put('/hq/roles/trainer', ['abilities' => [...$trainer, 'integrations.manage']])->assertSessionHasErrors('abilities');
    $this->put('/hq/roles/payment-approver', ['abilities' => ['payments.approve', 'payments.see', 'weights.write']])->assertSessionHasErrors('abilities');
    $this->put('/hq/roles/programme-administrator', ['abilities' => ['people.see']])->assertSessionHasErrors('abilities');

    $this->put('/hq/roles/trainer', ['standard' => true])->assertSessionHasNoErrors();
    expect(app(Roles::class)->find('trainer')->abilities)->toBe($trainer);
});

it('finds a forbidden pair in people who hold two roles', function (): void {
    $both = person('payment-approver', null, 'Dineo');
    Assignment::create(['user_id' => $both->id, 'role' => 'national-executive', 'area_id' => Area::nation()->id]);

    $this->actingAs(person('programme-administrator'))
        ->put('/hq/roles/national-executive', ['abilities' => ['people.see', 'reports.see', 'payments.prepare']])->assertSessionHasErrors('abilities');
});

it('keeps farmers out of the list of the office, until somebody asks for them', function (): void {
    $at = places();
    $thandi = person('farmer', $at['ward'], 'Thandi');
    expect($thandi->fresh()->is_staff)->toBeFalse();
    $this->actingAs(person('ward-manager', $at['ward']));
    $this->get('/hq/people')->assertInertia(fn (Page $page) => $page->has('people', 1));
    $this->get('/hq/people?role=farmer')->assertInertia(fn (Page $page) => $page->has('people', 1)->where('people.0.name', 'Thandi'));

    // A farmer who also teaches works in the office list too.
    $this->post("/hq/people/{$thandi->id}/roles", ['role' => 'trainer', 'area' => $at['ward']->id])->assertSessionHasNoErrors();
    $this->get('/hq/people')->assertInertia(fn (Page $page) => $page->has('people', 2));
});
