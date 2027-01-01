<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('token_hash', 64)->unique();
            $table->string('app_version', 20)->nullable();
            $table->timestampTz('signed_in_at');
            $table->timestampTz('seen_at')->nullable();
            // The phone erases everything the next time it is online, and says so.
            $table->timestampTz('erase_at')->nullable();
            $table->timestampTz('erased_at')->nullable();
            $table->timestampsTz();
            $table->index('user_id');
        });

        // Every piece of work a phone sends has its own id. The same id a second time gets the same answer.
        Schema::create('field_actions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('device_id');
            $table->string('kind', 30);
            $table->string('status', 12);
            $table->jsonb('result');
            $table->timestampTz('done_on_phone_at');
            $table->timestampTz('received_at');
            $table->index(['user_id', 'received_at']);
        });
        Schema::table('farmers', fn (Blueprint $table) => $table->index(['updated_at', 'id'], 'farmers_changed'));
    }

    public function down(): void
    {
        if (Schema::hasTable('farmers')) {
            Schema::table('farmers', fn (Blueprint $table) => $table->dropIndex('farmers_changed'));
        }
        Schema::dropIfExists('field_actions');
        Schema::dropIfExists('devices');
    }
};
