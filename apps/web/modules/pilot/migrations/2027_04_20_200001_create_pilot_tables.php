<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pilots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 80);
            $table->string('state', 5)->default('plan'); // plan, runs or over
            $table->date('from_on')->nullable();
            $table->smallInteger('weeks');
            $table->jsonb('goals'); // key => parts of a hundred
            $table->boolean('example')->default(false); // invented numbers, and every page says so
            $table->string('started_by', 255)->nullable();
            $table->string('why_anyway', 300)->nullable(); // started although something was missing
            $table->string('decision', 6)->nullable(); // go, repair or stop
            $table->string('why', 500)->nullable();
            $table->string('decided_by', 255)->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
        });
        // One at a time, so that nobody is asked twice.
        DB::statement("CREATE UNIQUE INDEX pilots_one ON pilots ((true)) WHERE state <> 'over'");

        Schema::create('pilot_wards', function (Blueprint $table) {
            $table->foreignUuid('pilot_id')->constrained('pilots')->cascadeOnDelete();
            $table->foreignUuid('area_id')->constrained('areas');
            $table->string('area_path', 200);
            $table->jsonb('steps')->default('{}'); // key => who and when
            $table->primary(['pilot_id', 'area_id']);
            $table->index('area_id');
        });

        // One short answer of each person in a week. It is read only added up.
        Schema::create('pilot_answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('pilot_id')->constrained('pilots')->cascadeOnDelete();
            $table->foreignUuid('area_id')->constrained('areas');
            $table->date('week'); // the Monday
            $table->foreignUuid('person_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('farmer');
            $table->string('easy', 4); // easy, so or hard
            $table->jsonb('wrong')->default('[]');
            $table->string('words', 300)->nullable(); // only of people who work here
            $table->timestampTz('created_at');
            $table->unique(['pilot_id', 'week', 'person_id']);
            $table->index('person_id');
        });

        // What was counted in a week. Some of it cannot be counted again later.
        Schema::create('pilot_weeks', function (Blueprint $table) {
            $table->foreignUuid('pilot_id')->constrained('pilots')->cascadeOnDelete();
            $table->date('week');
            $table->jsonb('numbers');
            $table->timestampTz('counted_at');
            $table->primary(['pilot_id', 'week']);
        });
    }

    public function down(): void
    {
        foreach (['pilot_weeks', 'pilot_answers', 'pilot_wards', 'pilots'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
