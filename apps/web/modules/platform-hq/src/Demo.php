<?php

namespace Modules\PlatformHq;

use App\Models\User;
use App\Platform\Brand\Brand;
use App\Platform\Care\Care;
use App\Platform\Modules\ModuleManager;
use Illuminate\Support\Facades\DB;

/** Invented customers, to look at the pages. Never in production. */
class Demo
{
    public function __construct(private readonly ModuleManager $modules, private readonly Releases $releases, private readonly Customers $customers, private readonly Brand $brand) {}

    public function fill(): void
    {
        if (app()->isProduction()) {
            throw new Wrong('Not in production.');
        }
        $owner = User::firstOrNew(['email' => 'asha@example.com']);
        $owner->fill(['name' => 'Asha', 'password' => 'a-long-test-password']);
        $owner->is_owner = true;
        $owner->save();
        $this->modules->switch('platform-hq', true);
        if (Customer::query()->exists()) {
            return;
        }
        $this->brand->put([...$this->brand->get(), 'name' => 'Tshala HQ', 'main' => '#1B6ECB', 'menu' => '#12304F']);

        // Two invented people who sign. The secret halves are thrown away at the end of this function.
        $pairs = ['asha' => sodium_crypto_sign_keypair(), 'sahil' => sodium_crypto_sign_keypair()];
        foreach ($pairs as $id => $pair) {
            $pem = "-----BEGIN PUBLIC KEY-----\n".base64_encode(hex2bin('302a300506032b6570032100').sodium_crypto_sign_publickey($pair))."\n-----END PUBLIC KEY-----\n";
            $this->releases->addKey($id, $id === 'asha' ? 'Asha' : 'Sahil (example)', $pem);
        }
        $notes = [
            '0.20.0' => ['Farmers can ask by voice, and hear a sentence that an expert checked.'],
            '0.21.0' => ['Farmers see everything we know about them.', 'Funders see results without names.'],
            '0.22.0' => ['Updates come by themselves, and only when the signature is right.', 'Every week a backup is tried.'],
            '0.22.1' => ['The list of jobs opens faster.'],
        ];
        foreach ($notes as $version => $lines) {
            $files = ['compose.yml' => 'example', 'tshala' => 'example'];
            $text = (string) json_encode(['format' => 1, 'version' => $version, 'number' => Care::number($version), 'build' => 'example', 'image' => 'ghcr.io/example/tshala@sha256:'.hash('sha256', $version), 'from' => 0, 'ends' => today()->addDays(90)->toDateString(), 'urgent' => false, 'files' => array_map(fn (string $one): string => hash('sha256', $one), $files), 'notes' => $lines]);
            $this->releases->add((string) json_encode(['manifest' => base64_encode($text), 'signatures' => array_map(fn (string $pair): string => base64_encode(sodium_crypto_sign_detached($text, sodium_crypto_sign_secretkey($pair))), $pairs), 'files' => array_map(base64_encode(...), $files)]), 'Asha');
        }
        foreach (['0.20.0' => ['all', 40], '0.21.0' => ['all', 12], '0.22.0' => ['few', 2]] as $version => [$stage, $days]) {
            DB::table('platform_releases')->where('version', $version)->update(['stage' => $stage, 'stage_at' => now()->subDays($days), 'created_at' => now()->subDays($days + 2)]);
        }

        $farm = ['change-history', 'farmers', 'field-app', 'training', 'crops', 'livestock', 'weighing', 'visits', 'dashboards', 'messages', 'alerts', 'privacy', 'support'];
        $all = [
            ['Tshala test platform', 'test.example.com', 'test', '0.22.0', 2, true, true, 61, 4],
            ['Green Valley Farms', 'farms.green-valley.example', 'few', '0.22.0', 3, true, true, 48, 6],
            ['Ubuntu Growers', 'app.ubuntu-growers.example', 'few', '0.22.0', 5, true, true, 120, 9],
            ['Limpopo Fruit Programme', 'fruit.limpopo.example', 'all', '0.21.0', 52, true, true, 33, 2],
            ['Coast Egg Cooperative', 'eggs.coast.example', 'all', '0.21.0', 6, false, true, 75, 7],
            ['Karoo Women in Farming', 'karoo.example.com', 'all', '0.21.0', 4, true, true, 90, 3],
            ['Northern Fish Ponds', 'ponds.north.example', 'all', '0.20.0', 7, true, true, 41, 5],
        ];
        foreach ($all as $n => [$name, $address, $channel, $version, $hours, $elsewhere, $works, $free, $practice]) {
            [$customer] = $this->customers->add(['name' => $name, 'address' => $address, 'country' => 'South Africa', 'contact' => 'Example person, 082 000 0000', 'channel' => $channel]);
            $customer->update(['code_hash' => null, 'token_hash' => hash('sha256', 'demo-'.$n)]);
            $this->customers->hello($customer, [
                'version' => $version, 'number' => Care::number($version), 'build' => 'example', 'go' => 'later', 'hold' => null, 'modules' => $farm,
                'checks' => array_map(fn (string $key): array => ['key' => $key, 'ok' => true], ['database', 'memory', 'files', 'worker', 'clock', 'modules']),
                'backup' => ['at' => now()->subHours($hours)->toIso8601String(), 'mb' => 180 + 90 * $n, 'elsewhere' => $elsewhere],
                'practice' => ['at' => now()->subDays($practice)->toIso8601String(), 'seconds' => 40 + 12 * $n, 'ok' => true], 'free_gb' => $free,
                'last' => ['number' => Care::number($version), 'result' => 'done', 'why' => null, 'at' => now()->subDays($version === '0.22.0' ? 2 : ($version === '0.21.0' ? 11 : 38))->toIso8601String()],
            ]);
        }
        Customer::where('name', 'Northern Fish Ponds')->update(['seen_at' => now()->subHours(5), 'state' => 'quiet', 'place' => Customer::PLACES['quiet'], 'trouble' => json_encode(['We hear nothing from this server.'])]);
        $this->customers->add(['name' => 'Sunrise Schools Gardens', 'address' => 'gardens.sunrise.example', 'country' => 'South Africa', 'contact' => null, 'channel' => 'all']);
    }
}
