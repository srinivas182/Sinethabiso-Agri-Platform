<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_calls', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 12)->unique();
            $table->uuid('person_id')->nullable()->index();
            $table->uuid('farmer_id')->nullable()->index();
            $table->string('name', 80);
            $table->string('phone', 20);
            $table->string('about', 20);
            $table->string('words', 500)->nullable();
            $table->string('state', 5)->default('open'); // open, busy or done
            $table->uuid('by_id')->nullable();
            $table->string('by', 255)->nullable();
            $table->string('answer', 500)->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->timestampsTz();
            $table->index(['created_at', 'id']);
        });
        DB::statement("CREATE INDEX support_calls_open ON support_calls (created_at, id) WHERE state <> 'done'");
        // Who looked at whom, why, and with which yes.
        Schema::create('support_looks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('agent_id')->constrained('users')->cascadeOnDelete();
            $table->string('agent', 255);
            $table->foreignUuid('person_id')->constrained('users')->cascadeOnDelete();
            $table->string('why', 200);
            $table->string('asked', 10); // the question that the person answered right
            $table->timestampTz('until');
            $table->timestampTz('created_at');
            $table->index(['person_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_looks');
        Schema::dropIfExists('support_calls');
    }
};
