<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photo_looks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('problem_id')->index();
            $table->uuid('farmer_id')->index();
            $table->string('area_path', 200);
            $table->string('crop', 40);
            $table->string('service', 20);
            $table->boolean('example')->default(false);
            $table->string('status', 8)->default('waiting'); // waiting, done or failed
            $table->string('message', 300)->nullable();
            $table->jsonb('suggestions')->default('[]');
            $table->string('token', 200)->nullable(); // until the photo is erased at the service
            $table->string('right', 80)->nullable(); // the key that the officer chose, or "none"
            $table->boolean('agreed')->nullable();
            $table->timestampTz('sent_at')->nullable(); // only these cost money
            $table->string('asked_by', 255);
            $table->string('decided_by', 255)->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->index('created_at');
        });
        DB::statement('CREATE INDEX photo_looks_to_erase ON photo_looks (created_at) WHERE token IS NOT NULL');
        // Two touches never pay twice.
        DB::statement("CREATE UNIQUE INDEX photo_looks_one ON photo_looks (problem_id) WHERE status <> 'failed'");
    }

    public function down(): void
    {
        Schema::dropIfExists('photo_looks');
    }
};
