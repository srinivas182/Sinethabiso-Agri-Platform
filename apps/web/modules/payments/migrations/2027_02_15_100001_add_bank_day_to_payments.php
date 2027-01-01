<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The day on which a bank statement showed it.
        DB::statement('ALTER TABLE payments ADD COLUMN banked_on date');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE payments DROP COLUMN banked_on');
    }
};
