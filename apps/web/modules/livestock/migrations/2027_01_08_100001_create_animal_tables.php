<?php

use App\Platform\Support\MonthParts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('animal_kinds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key', 60)->nullable()->unique();
            $table->string('picture', 30);
            $table->jsonb('name'); // {"en": "Laying hens", "zu": "..."}
            $table->string('farm', 20);
            $table->string('type', 8); // eggs, meat or fish
            // Hens: from which week they lay, until when, and eggs from 100 hens on the best and on the last day.
            $table->smallInteger('lay_from')->nullable();
            $table->smallInteger('lay_until')->nullable();
            $table->smallInteger('lay_best')->nullable();
            $table->smallInteger('lay_last')->nullable();
            // Meat and fish: after how many weeks, and how heavy one is.
            $table->smallInteger('ready_weeks')->nullable();
            $table->decimal('kg_each', 7, 3)->nullable();
            // More dead than this from 100 in a week is too many.
            $table->decimal('deaths_limit', 4, 1)->default(2);
            // Which vaccine on which day of life: [{"day": 7, "name": "..."}]. Only from a vet, never from us.
            $table->jsonb('plan')->default('[]');
            $table->timestampTz('published_at')->nullable();
            $table->string('checked_by', 120)->nullable();
            $table->timestampsTz();
        });

        // Only from the label, never from us.
        Schema::create('medicines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 80)->unique();
            $table->smallInteger('wait_eggs');
            $table->smallInteger('wait_meat');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
        });

        // A flock or a pond.
        Schema::create('animal_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farmer_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('kind_id')->constrained('animal_kinds')->restrictOnDelete();
            $table->string('area_path', 200);
            $table->string('name', 60)->nullable();
            $table->date('came_on');
            $table->date('born_on');
            $table->integer('came');
            $table->integer('number'); // alive now
            $table->integer('dead')->default(0);
            $table->integer('eggs')->default(0);
            $table->decimal('feed_kg', 10, 1)->default(0);
            $table->integer('sold')->default(0);
            $table->decimal('sold_kg', 10, 1)->default(0);
            // Because of a medicine: no eggs to eat or sell before this day, and no meat or fish.
            $table->date('eggs_safe_on')->nullable();
            $table->date('meat_safe_on')->nullable();
            $table->jsonb('given')->default('[]'); // names of the vaccines
            $table->date('ended_on')->nullable();
            $table->string('end_reason', 20)->nullable();
            $table->timestampsTz();
            $table->index('farmer_id');
        });
        DB::statement('CREATE INDEX animal_groups_alive ON animal_groups (area_path text_pattern_ops) WHERE ended_on IS NULL');

        DB::unprepared(<<<'SQL'
            CREATE TABLE animal_diary (
                id uuid NOT NULL,
                group_id uuid NOT NULL,
                farmer_id uuid NOT NULL,
                kind varchar(10) NOT NULL,
                on_day date NOT NULL,
                count integer,
                broken integer,
                kg numeric(10, 1),
                medicine varchar(80),
                temperature numeric(4, 1),
                colour varchar(10),
                too_early boolean NOT NULL DEFAULT false,
                by_id uuid,
                by_name varchar(255) NOT NULL,
                created_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (id, on_day)
            ) PARTITION BY RANGE (on_day);
            CREATE TABLE animal_diary_default PARTITION OF animal_diary DEFAULT;
            CREATE INDEX animal_diary_group ON animal_diary (group_id, on_day DESC);
            CREATE INDEX animal_diary_farmer ON animal_diary (farmer_id, on_day DESC);
        SQL);
        app(MonthParts::class)->prepare('animal_diary');

        Schema::create('animal_problems', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farmer_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('group_id')->constrained('animal_groups')->cascadeOnDelete();
            $table->string('area_path', 200);
            $table->string('kind', 12);
            $table->string('note', 300)->nullable();
            $table->string('photo_path', 200)->nullable();
            $table->string('answer', 400)->nullable();
            $table->string('answered_by', 255)->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->index('farmer_id');
            $table->index('group_id');
        });
        DB::statement('CREATE INDEX animal_problems_area ON animal_problems (area_path text_pattern_ops)');
        DB::statement('CREATE INDEX animal_problems_open ON animal_problems (created_at, id) WHERE closed_at IS NULL');

        // Many deaths on several farms of one ward at the same time.
        Schema::create('animal_alarms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->string('area_path', 200);
            $table->string('about', 8); // birds or fish
            $table->integer('farms');
            $table->string('done', 400)->nullable();
            $table->string('closed_by', 255)->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement('CREATE UNIQUE INDEX animal_alarms_open ON animal_alarms (area_id, about) WHERE closed_at IS NULL');

        // What comes, by ward, kind and week. Counted in the background.
        Schema::create('ward_animals', function (Blueprint $table) {
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('kind_id')->constrained('animal_kinds')->cascadeOnDelete();
            $table->date('week');
            $table->string('area_path', 200);
            $table->integer('amount'); // eggs, birds or fish
            $table->decimal('kg', 12, 1);
            $table->primary(['area_id', 'kind_id', 'week']);
            $table->index('week');
        });
    }

    public function down(): void
    {
        foreach (['ward_animals', 'animal_alarms', 'animal_problems', 'animal_diary', 'animal_groups', 'medicines', 'animal_kinds'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
