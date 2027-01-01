<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lessons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Only for the lessons that came with the platform, so that they are not added twice.
            $table->string('key', 60)->nullable()->unique();
            $table->string('picture', 30);
            // Texts hold every language: {"en": "...", "zu": "..."}
            $table->jsonb('title');
            $table->jsonb('steps');
            $table->jsonb('questions');
            // Empty means: for every farmer, and the whole year.
            $table->jsonb('farms')->default('[]');
            $table->jsonb('months')->default('[]');
            $table->smallInteger('minutes')->default(4);
            // A lesson is a draft until a person who knows the subject has read it.
            $table->timestampTz('published_at')->nullable();
            $table->string('checked_by', 120)->nullable();
            $table->timestampsTz();
        });

        Schema::create('lesson_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('lesson_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // video, sign, sound
            $table->string('language', 8);
            $table->string('part', 12)->default(''); // a step or a question, for a sound
            $table->string('path', 200);
            $table->string('type', 40);
            $table->integer('size');
            $table->timestampsTz();
            $table->unique(['lesson_id', 'kind', 'language', 'part']);
        });

        Schema::create('training_days', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('lesson_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('area_id')->constrained()->restrictOnDelete();
            $table->string('area_path', 200);
            $table->string('place', 120);
            $table->date('on_day');
            $table->string('at_time', 5)->nullable();
            $table->foreignUuid('trainer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('trainer_name', 255);
            $table->integer('came')->default(0);
            $table->timestampTz('done_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->index(['on_day', 'id']);
        });
        DB::statement('CREATE INDEX training_days_area ON training_days (area_path text_pattern_ops, on_day)');

        Schema::create('training_guests', function (Blueprint $table) {
            $table->foreignUuid('training_day_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('farmer_id')->constrained()->cascadeOnDelete();
            $table->boolean('came');
            // The newest mark counts, whichever phone is online first.
            $table->timestampTz('marked_at');
            $table->primary(['training_day_id', 'farmer_id']);
            $table->index('farmer_id');
        });

        // One line for each farmer and lesson: what she heard and what she knows.
        Schema::create('farmer_lessons', function (Blueprint $table) {
            $table->foreignUuid('farmer_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lesson_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('came_at')->nullable();
            $table->timestampTz('passed_at')->nullable();
            $table->smallInteger('right')->nullable();
            $table->smallInteger('of')->nullable();
            $table->string('certificate', 12)->nullable()->unique();
            $table->timestampsTz();
            $table->primary(['farmer_id', 'lesson_id']);
            $table->index('lesson_id');
        });

        // How many farmers of a ward still need a lesson. Counted in the background, so that a nation is as fast as a ward.
        Schema::create('ward_needs', function (Blueprint $table) {
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lesson_id')->constrained()->cascadeOnDelete();
            $table->string('area_path', 200);
            $table->integer('farmers');
            $table->primary(['area_id', 'lesson_id']);
            $table->index(['lesson_id', 'farmers']);
        });

        Schema::create('advice', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key', 60)->nullable()->unique();
            $table->string('picture', 30);
            $table->jsonb('text');
            $table->jsonb('farms')->default('[]');
            $table->jsonb('months')->default('[]');
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->string('area_path', 200);
            $table->foreignUuid('lesson_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->string('checked_by', 120)->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        foreach (['advice', 'ward_needs', 'farmer_lessons', 'training_guests', 'training_days', 'lesson_files', 'lessons'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
