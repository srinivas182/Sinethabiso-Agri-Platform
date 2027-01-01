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
        Schema::create('nurseries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('area_id')->constrained();
            $table->string('area_path', 200);
            $table->string('name', 60);
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement('CREATE INDEX nurseries_area ON nurseries (area_path text_pattern_ops)');

        // A tunnel, a bench, a field of shade cloth.
        Schema::create('nursery_places', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('nursery_id')->constrained();
            $table->string('name', 60);
            $table->string('kind', 10); // warm, tunnel, shade or open
            $table->unsignedInteger('trays')->nullable(); // how many fit
            $table->date('watered_on')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->index('nursery_id');
        });

        // How each crop grows in a nursery. A draft until a person who knows nurseries opens it.
        Schema::create('growing_ways', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('crop_id')->unique()->constrained();
            $table->unsignedSmallInteger('cells'); // in one tray
            $table->unsignedSmallInteger('sprout_days');
            $table->unsignedSmallInteger('sprout_percent'); // of a hundred seeds
            $table->unsignedSmallInteger('ready_days');
            $table->unsignedSmallInteger('harden_days')->default(0);
            $table->unsignedSmallInteger('hold_days'); // how long they stay good after that
            $table->unsignedSmallInteger('feed_every')->nullable();
            $table->jsonb('steps')->default('[]'); // for trees: cut, graft, and so on
            $table->timestampTz('published_at')->nullable();
            $table->string('checked_by', 120)->nullable();
            $table->timestampsTz();
        });

        Schema::create('seed_lots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('nursery_id')->constrained();
            $table->foreignUuid('crop_id')->constrained();
            $table->string('variety', 60)->nullable();
            $table->string('supplier', 80)->nullable();
            $table->string('number', 60); // what is written on the packet
            $table->unsignedInteger('seeds');
            $table->integer('left');
            $table->unsignedSmallInteger('percent')->nullable(); // what the packet promises
            $table->date('best_before')->nullable();
            $table->string('by_name', 255);
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->index(['nursery_id', 'crop_id']);
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 11)->unique(); // B-XXXX-XXXX, on the label
            $table->foreignUuid('nursery_id')->constrained();
            $table->string('area_path', 200);
            $table->foreignUuid('crop_id')->constrained();
            $table->string('variety', 60)->nullable();
            $table->foreignUuid('seed_lot_id')->nullable()->constrained();
            $table->foreignUuid('place_id')->nullable()->constrained('nursery_places');
            $table->string('state', 8); // planned, growing, ready, stopped or ended
            $table->jsonb('way'); // the growing numbers as they were on that day
            $table->date('sow_on');
            $table->date('sown_on')->nullable();
            $table->date('ready_on');
            $table->date('old_on');
            $table->unsignedInteger('trays');
            $table->unsignedInteger('seeds');
            $table->unsignedInteger('alive');
            $table->date('counted_on')->nullable();
            $table->date('fed_on')->nullable();
            $table->date('safe_on')->nullable(); // because of a spray
            $table->jsonb('steps_done')->default('[]');
            $table->date('look_on')->nullable(); // the officer wants to see it again
            $table->string('released_by', 255)->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->string('end_reason', 20)->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();
            $table->index(['nursery_id', 'state']);
            $table->index('seed_lot_id');
        });
        DB::statement("CREATE INDEX batches_open ON batches (area_path text_pattern_ops) WHERE state IN ('planned', 'growing', 'ready')");

        // Everything that was done to a batch or a place. Parted by month.
        DB::unprepared(<<<'SQL'
            CREATE TABLE nursery_diary (
                id uuid NOT NULL,
                created_at timestamptz NOT NULL DEFAULT now(),
                nursery_id uuid NOT NULL,
                batch_id uuid,
                place_id uuid,
                kind varchar(10) NOT NULL,
                on_day date NOT NULL,
                amount integer,
                words varchar(200),
                wait_days smallint,
                by_id uuid NOT NULL,
                by_name varchar(255) NOT NULL,
                PRIMARY KEY (id, created_at)
            ) PARTITION BY RANGE (created_at);
            CREATE INDEX nursery_diary_batch ON nursery_diary (batch_id, created_at DESC) WHERE batch_id IS NOT NULL;
            CREATE INDEX nursery_diary_place ON nursery_diary (place_id, on_day) WHERE place_id IS NOT NULL;
            CREATE TABLE nursery_diary_rest PARTITION OF nursery_diary DEFAULT;
        SQL);
        app(MonthParts::class)->prepare('nursery_diary');

        Schema::create('batch_checks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('batch_id')->constrained();
            $table->jsonb('points'); // roots, leaves, pests, size and outside: true is good
            $table->string('result', 5); // yes, later or no
            $table->string('note', 300)->nullable();
            $table->string('photo_path', 200)->nullable();
            $table->uuid('by_id');
            $table->string('by_name', 255);
            $table->timestampTz('created_at');
            $table->index('batch_id');
        });

        // What a ward or a region needs, by week.
        Schema::create('seedling_needs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('area_id')->constrained();
            $table->string('area_path', 200);
            $table->foreignUuid('crop_id')->constrained();
            $table->date('week'); // a Monday
            $table->unsignedInteger('plants');
            $table->string('by_name', 255);
            $table->timestampsTz();
            $table->unique(['area_id', 'crop_id', 'week']);
            $table->index('week');
        });
        DB::statement('CREATE INDEX seedling_needs_area ON seedling_needs (area_path text_pattern_ops, week)');
    }

    public function down(): void
    {
        foreach (['seedling_needs', 'batch_checks', 'nursery_diary', 'batches', 'seed_lots', 'growing_ways', 'nursery_places', 'nurseries'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
