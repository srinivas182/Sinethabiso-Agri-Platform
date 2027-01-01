<?php

use App\Platform\History\HistoryEntry;
use App\Platform\People\Area;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(fn () => $this->actingAs(person('programme-administrator', null, 'Sibusiso')));

it('adds many areas from a pasted list, and skips what is there', function (): void {
    $nation = Area::nation();
    $this->post("/hq/areas/{$nation->id}", ['names' => "Gauteng\n  Limpopo \r\n\ngauteng\nKwaZulu-Natal"])->assertSessionHas('notice', '3 areas added');
    $this->post("/hq/areas/{$nation->id}", ['names' => "LIMPOPO\nFree State"])->assertSessionHas('notice', '1 area added. One was there already');

    expect(Area::where('level', 'province')->count())->toBe(4)
        ->and(HistoryEntry::where('action', 'area.added')->count())->toBe(2);
});

it('puts each area under the right path, and nothing below a ward', function (): void {
    $at = places();
    expect($at['ward']->isIn($at['province']->path))->toBeTrue()
        ->and($at['ward']->line()->pluck('name')->all())->toBe(['South Africa', 'KwaZulu-Natal', 'Region 7', 'Ward 12']);
    $this->post("/hq/areas/{$at['ward']->id}", ['names' => 'Street 1'])->assertNotFound();
});

it('renames, but never to a name that is there', function (): void {
    $at = places();
    $this->put("/hq/areas/{$at['ward']->id}", ['name' => 'ward 31'])->assertSessionHasErrors('name');
    $this->put("/hq/areas/{$at['ward']->id}", ['name' => 'WARD 12'])->assertSessionHasNoErrors();
    expect($at['ward']->fresh()->name)->toBe('WARD 12');
});

it('closes an area only when it is empty, and never erases it', function (): void {
    $at = places();
    $this->put("/hq/areas/{$at['region']->id}", ['closed' => true])->assertSessionHasErrors('closed');
    person('trainer', $at['ward']);
    $this->put("/hq/areas/{$at['ward']->id}", ['closed' => true])->assertSessionHasErrors('closed');
    $this->put("/hq/areas/{$at['farWard']->id}", ['closed' => true])->assertSessionHasNoErrors();

    expect($at['farWard']->fresh()->closed_at)->not->toBeNull();
    $this->post('/hq/people', ['name' => 'X', 'phone' => '0821234567', 'role' => 'trainer', 'area' => $at['farWard']->id])->assertSessionHasErrors('role');
});

it('offers the provinces only to an empty nation', function (): void {
    $this->get('/hq/areas')->assertInertia(fn (Page $page) => $page->has('suggestions', 9));
    places();
    $this->get('/hq/areas')->assertInertia(fn (Page $page) => $page->has('suggestions', 0)->where('below.0.inside', 2));
});
