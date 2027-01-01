<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_states', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->boolean('is_on');
            $table->timestamps();
        });

        Schema::create('integration_connections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('provider', 60)->unique();
            $table->text('credentials'); // encrypted
            $table->string('status', 20)->default('untested');
            $table->string('message', 300)->nullable();
            $table->timestampTz('tested_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_connections');
        Schema::dropIfExists('module_states');
    }
};
