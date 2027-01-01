<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batches', function (Blueprint $table) {
            $table->uuid('parent_id')->nullable()->index(); // came from another nursery
            $table->timestampTz('stopped_at')->nullable(); // also for plants that are at the farmers already
        });
    }

    public function down(): void
    {
        Schema::table('batches', fn (Blueprint $table) => $table->dropColumn(['parent_id', 'stopped_at']));
    }
};
