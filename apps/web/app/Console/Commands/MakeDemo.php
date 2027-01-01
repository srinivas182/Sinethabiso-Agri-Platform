<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Platform\Health\Health;
use App\Platform\Health\WorkerBeat;
use App\Platform\Modules\ModuleManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** An owner with a known password, for tests and previews. It refuses to run in production. */
class MakeDemo extends Command
{
    protected $signature = 'tshala:demo';

    protected $description = 'Make a demo owner for tests and previews';

    public function handle(ModuleManager $modules): int
    {
        if (app()->isProduction()) {
            $this->error('Not in production.');

            return self::FAILURE;
        }
        $user = User::firstOrNew(['email' => 'asha@example.com']);
        $user->fill(['name' => 'Asha', 'password' => 'a-long-test-password']);
        $user->is_owner = true;
        $user->save();
        if (! $modules->isOn('landing')) {
            $modules->switch('landing', true);
        }
        Cache::put(Health::SCHEDULER_BEAT, now()->toIso8601String(), 3600);
        (new WorkerBeat)->handle();

        return self::SUCCESS;
    }
}
