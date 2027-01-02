<?php

use App\Models\User;
use App\Platform\History\History;
use App\Platform\History\HistoryEntry;
use App\Platform\History\Seals;
use App\Platform\Integrations\Connection;
use App\Platform\People\Area;
use App\Platform\Safety\KeyParts;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Farmers\IdNumber;
use Modules\Messages\Messages;
use Modules\Payments\PayWay;
use Modules\Payments\Ways;

/** Like a server that starts again with other settings. */
function keys(string $now, string $before = ''): void
{
    config(['app.key' => $now, 'app.previous_keys' => array_filter([$before])]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');
    Model::encryptUsing(null);
}

beforeEach(function (): void {
    $this->old = 'base64:'.base64_encode(random_bytes(32));
    $this->new = 'base64:'.base64_encode(random_bytes(32));
    keys($this->old);
});

it('knows every place that is locked with the main key', function (): void {
    $known = app(KeyParts::class)->tables();
    $missing = [];
    foreach ([...glob(app_path('Models/*.php')) ?: [], ...glob(app_path('Platform/*/*.php')) ?: [], ...glob(base_path('modules/*/src/*.php')) ?: []] as $file) {
        $text = (string) file_get_contents($file);
        if (! preg_match_all("/'(\w+)' => 'encrypted/", $text, $all)) {
            continue;
        }
        preg_match('/^namespace (.+);/m', $text, $space);
        $class = $space[1].'\\'.basename($file, '.php');
        /** @var Model $model */
        $model = new $class;
        foreach ($all[1] as $column) {
            if (! in_array($column, $known[$model->getTable()] ?? [], true)) {
                $missing[] = "{$model->getTable()}.{$column}";
            }
        }
    }
    expect($missing)->toBe([]);
    // A print with the main key must be made again too. Whoever adds one adds it to the parts, and then here.
    $uses = collect([...glob(app_path('Platform/*/*.php')) ?: [], ...glob(base_path('modules/*/src/*.php')) ?: []])->filter(fn (string $file): bool => str_contains((string) file_get_contents($file), "config('app.key')"))->map(fn (string $file): string => basename($file))->sort()->values()->all();
    expect($uses)->toBe(['IdNumber.php', 'Messages.php', 'PhoneCodes.php', 'Runs.php', 'Seals.php', 'SignInWatch.php', 'Ways.php']);
});

it('locks everything again with a new key, and the old one opens nothing any more', function (): void {
    $ward = Area::nation()->addBelow('Limpopo')->addBelow('Region 7')->addBelow('Ward 12');
    $person = User::factory()->create(['second_step_secret' => 'SECRETWORD', 'second_step_spare' => ['11111111', '22222222']]);
    Connection::create(['provider' => 'brevo', 'credentials' => ['key' => 'a-key'], 'status' => 'works']);
    $number = '8001015009087';
    $thandi = app(Farmers::class)->add($person, $ward, ['name' => 'Thandi Mokoena', 'phone' => '+27820000001', 'id_number' => $number, 'farms' => ['eggs'], 'face' => 1, 'adults' => 1, 'children' => 0], []);
    $way = PayWay::create(['farmer_id' => $thandi->id, 'area_id' => $ward->id, 'area_path' => $ward->path, 'kind' => 'phone', 'details' => ['number' => '+27820000001'], 'last' => '0001', 'hash' => Ways::print('phone', ['number' => '+27820000001']), 'asked_by_id' => $person->id, 'asked_by' => 'Naledi']);
    DB::table('message_lines')->insert(['id' => (string) str()->uuid7(), 'day' => today()->toDateString(), 'message_id' => (string) str()->uuid7(), 'farmer_id' => $thandi->id, 'phone_hash' => Messages::hash('+27820000001'), 'language' => 'en', 'parts' => 1, 'batch' => 1]);
    app(History::class)->record('area.added', 'area', $ward->id, 'Ward 12');
    $seals = app(Seals::class);
    $seals->close(now()->addMinute());
    $seals->add();
    $this->travel(2)->minutes();
    $sum = $seals->state()['sum'];

    // Not before the new key is there, and never with two old ones.
    $this->artisan('tshala:key')->assertFailed();
    keys($this->new, $this->old);
    $this->artisan('tshala:key')->assertSuccessful();
    // Stopped in the middle and started again: nothing breaks.
    $this->artisan('tshala:key')->assertSuccessful();

    keys($this->new);
    expect($person->fresh()->second_step_secret)->toBe('SECRETWORD')->and($person->fresh()->second_step_spare)->toBe(['11111111', '22222222'])
        ->and(Connection::first()->credentials)->toBe(['key' => 'a-key'])
        ->and($thandi->fresh()->id_number)->toBe($number)->and(Farmer::where('id_hash', IdNumber::hash($number))->value('id'))->toBe($thandi->id)
        ->and($way->fresh()->details)->toBe(['number' => '+27820000001'])->and($way->fresh()->hash)->toBe(Ways::print('phone', ['number' => '+27820000001']))
        ->and(DB::table('message_lines')->value('phone_hash'))->toBe(Messages::hash('+27820000001'))
        ->and(app(Seals::class)->check())->toBe(0)->and(app(Seals::class)->known($sum))->not->toBeNull()
        ->and(HistoryEntry::where('action', 'key.changed')->count())->toBe(2)
        ->and(json_encode(HistoryEntry::where('action', 'key.changed')->get()))->not->toContain(substr($this->new, 7, 20));
    keys($this->old);
    expect(fn () => $thandi->fresh()->id_number)->toThrow(DecryptException::class);
});

it('does not make a broken history good, and waits for a payment on its way', function (): void {
    app(History::class)->record('area.added', 'area', Area::nation()->id, 'South Africa');
    $seals = app(Seals::class);
    $seals->close(now()->addMinute());
    $seals->add();
    $this->travel(2)->minutes();
    DB::table('history_seals')->update(['seal' => str_repeat('a', 64)]);
    keys($this->new, $this->old);
    $this->artisan('tshala:key')->assertExitCode(3);
    expect(app(Seals::class)->check())->toBe(1);

    $user = User::factory()->create();
    DB::table('pay_runs')->insert(['id' => (string) str()->uuid7(), 'name' => 'May', 'area_id' => Area::nation()->id, 'until_on' => today()->toDateString(), 'how' => 'file', 'state' => 'agreed', 'wards' => 0, 'farmers' => 0, 'gross' => 0, 'net' => 0, 'left_out' => '{}', 'made_by_id' => $user->id, 'made_by' => 'Johan', 'created_at' => now(), 'updated_at' => now()]);
    $this->artisan('tshala:key ready')->expectsOutputToContain('1 payment list is on the way')->assertFailed();
});
