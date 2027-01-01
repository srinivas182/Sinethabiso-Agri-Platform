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
        // Where people bring their food.
        Schema::create('weigh_points', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->string('area_path', 200);
            $table->string('name', 80);
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->index('area_id');
        });

        // The number of a slip starts with its day, so a slip is found in one monthly part: 270109-K7QM4-XZPRT.
        DB::unprepared(<<<'SQL'
            CREATE TABLE weighings (
                number varchar(20) NOT NULL,
                weighed_on date NOT NULL,
                farmer_id uuid NOT NULL,
                area_id uuid NOT NULL,
                area_path varchar(200) NOT NULL,
                point_id uuid,
                product varchar(60) NOT NULL,
                name jsonb NOT NULL,
                picture varchar(30) NOT NULL,
                unit varchar(5) NOT NULL,
                crates jsonb NOT NULL,
                tare numeric(8, 2) NOT NULL DEFAULT 0,
                net numeric(10, 2) NOT NULL,
                first_net numeric(10, 2) NOT NULL,
                source varchar(6) NOT NULL DEFAULT 'hand',
                hold_until date,
                hold_why varchar(10),
                grade varchar(8),
                reason varchar(10),
                photo_path varchar(200),
                graded_by_id uuid,
                graded_by varchar(255),
                graded_at timestamptz,
                lot varchar(20),
                cancelled_at timestamptz,
                by_id uuid NOT NULL,
                by_name varchar(255) NOT NULL,
                weighed_at timestamptz NOT NULL,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (number, weighed_on)
            ) PARTITION BY RANGE (weighed_on);
            CREATE TABLE weighings_default PARTITION OF weighings DEFAULT;
            CREATE INDEX weighings_farmer ON weighings (farmer_id, weighed_on DESC);
            CREATE INDEX weighings_area ON weighings (area_path text_pattern_ops, weighed_on);
            CREATE INDEX weighings_newest ON weighings (weighed_on DESC, number DESC);
            CREATE INDEX weighings_by ON weighings (by_id, weighed_on DESC);
            CREATE INDEX weighings_lot ON weighings (lot) WHERE lot IS NOT NULL;
            CREATE INDEX weighings_to_grade ON weighings (weighed_at, number) WHERE grade IS NULL AND cancelled_at IS NULL;
        SQL);
        app(MonthParts::class)->prepare('weighings');

        // Somebody says that a weight is wrong. Another person decides, and the old weight stays to be seen.
        Schema::create('weighing_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->index();
            $table->string('area_path', 200);
            $table->string('kind', 8); // weight, cancel or question
            $table->decimal('was', 10, 2);
            $table->decimal('now', 10, 2)->nullable();
            $table->string('reason', 300);
            $table->uuid('asked_by_id');
            $table->string('asked_by', 255);
            $table->boolean('accepted')->nullable();
            $table->string('answer', 300)->nullable();
            $table->string('decided_by', 255)->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement('CREATE INDEX weighing_changes_open ON weighing_changes (area_path text_pattern_ops) WHERE decided_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX weighing_changes_one ON weighing_changes (number) WHERE decided_at IS NULL');

        // Food that leaves together. From here the way goes back to every farm.
        Schema::create('lots', function (Blueprint $table) {
            $table->string('number', 20)->primary(); // L270109-K7QM4-XZPRT
            $table->foreignUuid('area_id')->constrained()->restrictOnDelete();
            $table->string('area_path', 200);
            $table->foreignUuid('point_id')->nullable()->constrained('weigh_points')->restrictOnDelete();
            $table->string('product', 60);
            $table->jsonb('name');
            $table->string('picture', 30);
            $table->string('unit', 5);
            $table->string('grade', 8);
            $table->decimal('net', 12, 2);
            $table->integer('slips');
            $table->integer('farms');
            $table->string('by_name', 255);
            $table->timestampsTz();
        });
        DB::statement('CREATE INDEX lots_area ON lots (area_path text_pattern_ops, created_at)');

        // What was weighed, by ward, place, product and day. Counted in the background.
        Schema::create('ward_weights', function (Blueprint $table) {
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('area_path', 200);
            $table->uuid('point_id')->nullable();
            $table->string('product', 60);
            $table->string('name', 80);
            $table->string('picture', 30);
            $table->string('unit', 5);
            $table->decimal('good', 12, 2);
            $table->decimal('refused', 12, 2);
            $table->decimal('waiting', 12, 2);
            $table->integer('slips');
            $table->index(['area_id', 'day']);
            $table->index('day');
        });
    }

    public function down(): void
    {
        foreach (['ward_weights', 'lots', 'weighing_changes', 'weighings', 'weigh_points'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
