<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One line for each ward. A page for a nation reads these, and never a farmer.
        Schema::create('ward_state', function (Blueprint $table) {
            $table->foreignUuid('area_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('area_path', 200);
            $table->string('state', 5); // bad, watch, good or none
            $table->decimal('score', 5, 1);
            $table->jsonb('numbers');
            $table->timestampTz('counted_at');
        });
        DB::statement('CREATE INDEX ward_state_area ON ward_state (area_path text_pattern_ops)');

        // The same once a week, to see if a ward goes up or down.
        Schema::create('ward_weeks', function (Blueprint $table) {
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->date('week');
            $table->decimal('score', 5, 1);
            $table->jsonb('numbers');
            $table->primary(['area_id', 'week']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ward_weeks');
        Schema::dropIfExists('ward_state');
    }
};
