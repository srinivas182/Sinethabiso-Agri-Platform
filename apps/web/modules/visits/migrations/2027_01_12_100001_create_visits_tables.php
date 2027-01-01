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
        DB::unprepared(<<<'SQL'
            CREATE TABLE visits (
                id uuid NOT NULL,
                visited_on date NOT NULL,
                farmer_id uuid NOT NULL,
                area_id uuid NOT NULL,
                area_path varchar(200) NOT NULL,
                state varchar(5) NOT NULL,
                about jsonb NOT NULL DEFAULT '[]',
                note varchar(300),
                next_on date,
                card boolean NOT NULL DEFAULT false,
                by_id uuid NOT NULL,
                by_name varchar(255) NOT NULL,
                visited_at timestamptz NOT NULL,
                created_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (id, visited_on)
            ) PARTITION BY RANGE (visited_on);
            CREATE TABLE visits_default PARTITION OF visits DEFAULT;
            CREATE INDEX visits_farmer ON visits (farmer_id, visited_on DESC);
            CREATE INDEX visits_area ON visits (area_path text_pattern_ops, visited_on);
            CREATE INDEX visits_newest ON visits (visited_on DESC, id DESC);
        SQL);
        app(MonthParts::class)->prepare('visits');

        // The last visit of each farmer, so that nobody looks through years of visits to find who waits longest.
        Schema::create('farmer_rounds', function (Blueprint $table) {
            $table->foreignUuid('farmer_id')->primary()->constrained()->cascadeOnDelete();
            $table->date('last_on');
            $table->string('last_state', 5);
            $table->string('last_by', 255);
            $table->date('next_on')->nullable();
        });

        // "jobs" is the table of the queue.
        Schema::create('tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->string('area_path', 200);
            $table->string('kind', 10);
            $table->string('words', 200)->nullable();
            $table->foreignUuid('farmer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('for_id')->constrained('users')->cascadeOnDelete();
            $table->string('for_name', 255);
            $table->date('due_on');
            $table->uuid('given_by_id');
            $table->string('given_by', 255);
            $table->timestampTz('done_at')->nullable();
            $table->string('done_by', 255)->nullable();
            $table->string('answer', 300)->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->index('farmer_id');
        });
        DB::statement('CREATE INDEX tasks_open_for ON tasks (for_id, due_on) WHERE done_at IS NULL AND cancelled_at IS NULL');
        DB::statement('CREATE INDEX tasks_open_in ON tasks (area_path text_pattern_ops, due_on) WHERE done_at IS NULL AND cancelled_at IS NULL');
        DB::statement('CREATE INDEX tasks_area ON tasks (area_path text_pattern_ops, due_on)');
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('farmer_rounds');
        Schema::dropIfExists('visits');
    }
};
