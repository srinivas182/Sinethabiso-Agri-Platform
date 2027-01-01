<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 120);
            $table->string('kind', 20);
            $table->uuid('area_id')->nullable();
            $table->string('tone', 4); // bad or wait
            $table->string('picture', 30);
            $table->string('title', 200);
            $table->string('text', 200);
            $table->string('href', 200);
            $table->timestampTz('created_at');
            $table->timestampTz('seen_at')->nullable();
            $table->timestampTz('told_at')->nullable(); // by email or SMS
            $table->timestampTz('gone_at')->nullable(); // it is solved
        });
        DB::statement('CREATE UNIQUE INDEX alerts_once ON alerts (user_id, key) WHERE gone_at IS NULL');
        DB::statement('CREATE INDEX alerts_gone ON alerts (gone_at) WHERE gone_at IS NOT NULL');

        Schema::create('alert_choices', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('email', 3)->default('day'); // now, day or no
            $table->boolean('sms')->default(false);
        });

        // The week of a ward, with the words and the name of who leads it.
        Schema::create('ward_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->string('area_path', 200);
            $table->date('week');
            $table->jsonb('numbers');
            $table->string('state', 5);
            $table->string('good', 500)->nullable();
            $table->string('need', 500)->nullable();
            $table->uuid('made_by_id')->nullable();
            $table->string('made_by', 255);
            $table->timestampTz('made_at');
            $table->string('read_by', 255)->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->string('answer', 500)->nullable();
            $table->unique(['area_id', 'week']);
            $table->index('week');
        });

        Schema::create('report_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->string('every', 7); // week, month or quarter
            $table->date('last_on')->nullable();
            $table->unique(['user_id', 'area_id', 'every']);
            $table->index('every');
        });

        // A month or a quarter as it was. Later corrections do not change it.
        Schema::create('kept_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->string('area_path', 200);
            $table->string('every', 7);
            $table->date('from_on');
            $table->date('to_on');
            $table->jsonb('page');
            $table->timestampTz('created_at');
            $table->unique(['area_id', 'every', 'from_on']);
        });
    }

    public function down(): void
    {
        foreach (['kept_reports', 'report_orders', 'ward_reports', 'alert_choices', 'alerts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
