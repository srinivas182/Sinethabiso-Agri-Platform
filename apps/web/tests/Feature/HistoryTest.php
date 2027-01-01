<?php

use App\Platform\History\History;
use App\Platform\History\HistoryEntry;
use App\Platform\History\HistoryPartitions;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('cannot be changed or deleted, not even with direct SQL', function (string $sql) {
    app(History::class)->record('test.made', 'thing', '1', 'A thing');

    expect(fn () => DB::transaction(fn () => DB::statement($sql)))->toThrow(QueryException::class, 'cannot be changed or deleted');
    expect(HistoryEntry::count())->toBe(1);
})->with([
    "UPDATE history_entries SET actor_name = 'Somebody else'",
    'DELETE FROM history_entries',
    'TRUNCATE history_entries',
]);

it('never writes down a secret', function () {
    $entry = app(History::class)->record('test.saved', 'thing', '1', 'A thing', null, [
        'name' => 'Brevo', 'api_key' => 'xkeysib-123', 'nested' => ['access_token' => 'abc', 'city' => 'Durban'],
    ]);

    expect($entry->fresh()->after)->toEqual([
        'name' => 'Brevo', 'api_key' => '(hidden)', 'nested' => ['access_token' => '(hidden)', 'city' => 'Durban'],
    ]);
});

it('puts each entry into the part of its month, and makes parts ahead', function () {
    app(History::class)->record('test.made', 'thing', '1', 'A thing');
    $part = DB::scalar('SELECT tableoid::regclass::text FROM history_entries');

    expect($part)->toBe('history_entries_'.now('UTC')->format('Y_m'))
        ->and(app(HistoryPartitions::class)->prepare())->toBe([]);

    $this->travel(1)->months();
    expect(app(HistoryPartitions::class)->prepare())->toHaveCount(1);
});

it('shows the newest first, and older ones on the next page', function () {
    foreach (range(1, 27) as $number) {
        $this->travel(1)->seconds();
        app(History::class)->record('test.made', 'thing', (string) $number, "Thing {$number}");
    }
    $this->actingAs(owner());
    $older = null;

    $this->get('/hq/history')->assertInertia(function ($page) use (&$older) {
        $page->has('entries', 25)->where('entries.0.subject', 'Thing 27');
        $older = $page->toArray()['props']['older'];
    });
    $this->get($older)->assertOk()->assertInertia(fn ($page) => $page->has('entries', 2)->where('entries.1.subject', 'Thing 1'));
});
