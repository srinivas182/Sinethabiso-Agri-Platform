<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('privacy_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 12)->unique();
            // No name here: after erasing, this row is the proof that we did it.
            $table->uuid('farmer_id')->index();
            $table->string('card', 12);
            $table->uuid('area_id');
            $table->string('area_path', 200);
            $table->string('kind', 8); // see, correct, erase or stop
            $table->string('words', 500)->nullable();
            $table->string('channel', 8); // page, app, office
            $table->uuid('asked_by_id')->nullable();
            $table->string('asked_by', 255);
            $table->string('state', 8)->default('open'); // open, agreed, done, refused or taken
            $table->date('due_on');
            $table->date('erase_on')->nullable();
            $table->string('answer', 500)->nullable();
            $table->string('done_by', 255)->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->timestampsTz();
            $table->index(['created_at', 'id']);
        });
        DB::statement("CREATE INDEX privacy_requests_open ON privacy_requests (due_on, id) WHERE state IN ('open', 'agreed')");
        // Two touches make one request.
        DB::statement("CREATE UNIQUE INDEX privacy_requests_one ON privacy_requests (farmer_id, kind) WHERE state IN ('open', 'agreed') AND kind = 'erase'");

        Schema::create('privacy_breaches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 12)->unique();
            $table->string('title', 120);
            $table->string('what', 1000);
            $table->jsonb('data')->default('[]'); // which kinds of data
            $table->string('people', 60); // about how many, in words
            $table->timestampTz('found_at');
            $table->string('stopped', 1000)->nullable();
            $table->timestampTz('stopped_at')->nullable();
            $table->string('regulator_number', 60)->nullable();
            $table->timestampTz('regulator_at')->nullable();
            $table->string('told', 1000)->nullable();
            $table->timestampTz('told_at')->nullable();
            $table->string('learned', 1000)->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->string('made_by', 255);
            $table->timestampsTz();
            $table->index(['created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('privacy_requests');
        Schema::dropIfExists('privacy_breaches');
    }
};
