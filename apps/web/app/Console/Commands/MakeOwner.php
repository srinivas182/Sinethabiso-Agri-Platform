<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Platform\History\History;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class MakeOwner extends Command
{
    protected $signature = 'tshala:owner {email} {name}';

    protected $description = 'Make the first owner of this installation, or give an owner a new password';

    public function handle(History $history): int
    {
        $password = $this->secret('Password, at least 12 characters');
        $check = Validator::make(
            ['email' => $this->argument('email'), 'password' => $password],
            ['email' => 'required|email', 'password' => ['required', Password::min(12)]],
        );
        if ($check->fails()) {
            $this->error($check->errors()->first());

            return self::FAILURE;
        }

        DB::transaction(function () use ($history, $password): void {
            $user = User::firstOrNew(['email' => mb_strtolower((string) $this->argument('email'))]);
            $user->fill(['name' => (string) $this->argument('name'), 'password' => $password]);
            $user->is_owner = true;
            $user->save();
            $history->record('owner.made', 'person', $user->id, $user->name);
        });
        $this->info('Done. You can sign in now.');

        return self::SUCCESS;
    }
}
