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
        Schema::create('crops', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key', 60)->nullable()->unique();
            $table->string('picture', 30);
            $table->jsonb('name'); // {"en": "Spinach", "zu": "..."}
            $table->string('farm', 20);
            $table->string('kind', 8)->default('crop'); // crop or tree
            // A crop: days until the first harvest, and for how many weeks it gives.
            $table->smallInteger('days')->nullable();
            $table->smallInteger('weeks')->nullable();
            // A tree: the months in which it gives, and after how many years it gives everything.
            $table->jsonb('harvest_months')->default('[]');
            $table->smallInteger('full_after_years')->nullable();
            $table->decimal('kg_per_plant', 8, 3)->nullable();
            $table->jsonb('months')->default('[]');
            $table->timestampTz('published_at')->nullable();
            $table->string('checked_by', 120)->nullable();
            $table->timestampsTz();
        });

        // Only from the label of the product, never from us.
        Schema::create('sprays', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 80)->unique();
            $table->smallInteger('wait_days');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('plots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farmer_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->integer('m2')->nullable();
            // The corners that somebody walked. Only with the yes of the farmer, and erased with a no.
            $table->jsonb('shape')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->index('farmer_id');
        });

        Schema::create('plantings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farmer_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plot_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('crop_id')->constrained()->restrictOnDelete();
            $table->string('area_path', 200);
            $table->string('variety', 60)->nullable();
            $table->date('planted_on');
            $table->integer('plants')->nullable();
            $table->smallInteger('lost')->default(0); // percent
            // What was picked since the start of this harvest time.
            $table->decimal('season_kg', 10, 1)->default(0);
            $table->date('season_from')->nullable();
            // No picking before this day, because of a spray.
            $table->date('safe_on')->nullable();
            $table->date('ended_on')->nullable();
            $table->string('end_reason', 20)->nullable();
            $table->timestampsTz();
            $table->index('farmer_id');
        });
        DB::statement('CREATE INDEX plantings_growing ON plantings (area_path text_pattern_ops) WHERE ended_on IS NULL');

        DB::unprepared(<<<'SQL'
            CREATE TABLE crop_diary (
                id uuid NOT NULL,
                planting_id uuid NOT NULL,
                farmer_id uuid NOT NULL,
                kind varchar(10) NOT NULL,
                on_day date NOT NULL,
                kg numeric(10, 1),
                spray varchar(80),
                wait_days smallint,
                too_early boolean NOT NULL DEFAULT false,
                by_id uuid,
                by_name varchar(255) NOT NULL,
                created_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (id, on_day)
            ) PARTITION BY RANGE (on_day);
            CREATE TABLE crop_diary_default PARTITION OF crop_diary DEFAULT;
            CREATE INDEX crop_diary_planting ON crop_diary (planting_id, on_day DESC);
            CREATE INDEX crop_diary_farmer ON crop_diary (farmer_id, on_day DESC);
        SQL);
        app(MonthParts::class)->prepare('crop_diary');

        Schema::create('crop_problems', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farmer_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('planting_id')->constrained()->cascadeOnDelete();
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
            $table->index('planting_id');
        });
        DB::statement('CREATE INDEX crop_problems_area ON crop_problems (area_path text_pattern_ops)');
        DB::statement('CREATE INDEX crop_problems_open ON crop_problems (created_at, id) WHERE closed_at IS NULL');

        // The harvest that comes, by ward, crop and week. Counted in the background.
        Schema::create('ward_harvest', function (Blueprint $table) {
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('crop_id')->constrained()->cascadeOnDelete();
            $table->date('week');
            $table->string('area_path', 200);
            $table->decimal('kg', 12, 1);
            $table->integer('farmers');
            $table->primary(['area_id', 'crop_id', 'week']);
            $table->index('week');
        });
    }

    public function down(): void
    {
        foreach (['ward_harvest', 'crop_problems', 'crop_diary', 'plantings', 'plots', 'sprays', 'crops'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
