<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programmes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('funder', 120);
            $table->string('about', 400)->nullable();
            $table->date('from_on');
            $table->date('to_on');
            $table->jsonb('goals')->default('{}');
            $table->jsonb('sums')->nullable(); // counted each night, already without small groups
            $table->timestampTz('counted_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
        });
        Schema::create('programme_areas', function (Blueprint $table) {
            $table->foreignUuid('programme_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('area_id')->constrained()->restrictOnDelete();
            $table->primary(['programme_id', 'area_id']);
        });
        Schema::create('programme_people', function (Blueprint $table) {
            $table->foreignUuid('programme_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['programme_id', 'user_id']);
            $table->index('user_id');
        });
        Schema::create('programme_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')->constrained()->cascadeOnDelete();
            $table->string('for', 120);
            $table->string('hash', 64)->unique();
            $table->date('ends_on');
            $table->integer('opened')->default(0);
            $table->timestampTz('opened_at')->nullable();
            $table->timestampTz('stopped_at')->nullable();
            $table->string('made_by', 255);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        foreach (['programme_links', 'programme_people', 'programme_areas', 'programmes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
