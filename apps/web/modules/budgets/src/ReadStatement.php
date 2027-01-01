<?php

namespace Modules\Budgets;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Reads a statement in the background, because one of a nation has a hundred thousand lines. */
class ReadStatement implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1200;

    public function __construct(private readonly string $file) {}

    public function handle(Bank $bank): void
    {
        $file = BankFile::with('account')->find($this->file);
        $file?->path !== null && $bank->read($file);
    }

    public function failed(?Throwable $why): void
    {
        BankFile::whereKey($this->file)->where('state', 'reading')->update(['state' => 'failed', 'message' => 'Something broke. Bring the file again.']);
    }
}
