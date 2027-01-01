<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Finds a part of a name among millions of people.
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        Schema::create('areas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('parent_id')->nullable();
            $table->string('level', 12);
            $table->string('name', 120);
            // Every area above, and itself: "/nation/province/region/ward/". One comparison finds all below.
            $table->string('path', 200)->unique();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->index('parent_id');
        });
        Schema::table('areas', fn (Blueprint $table) => $table->foreign('parent_id')->references('id')->on('areas')->restrictOnDelete());
        DB::statement('CREATE INDEX areas_path_below ON areas (path text_pattern_ops)');
        DB::statement('CREATE UNIQUE INDEX areas_name_once ON areas (parent_id, lower(name))');
        DB::statement("ALTER TABLE areas ADD CONSTRAINT areas_level CHECK (level IN ('nation','province','region','ward') AND (level = 'nation') = (parent_id IS NULL))");

        $nation = (string) Str::uuid7();
        DB::table('areas')->insert([
            'id' => $nation, 'parent_id' => null, 'level' => 'nation', 'name' => config('tshala.country'),
            'path' => "/{$nation}/", 'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
            // Not unique on purpose: families share a phone.
            $table->string('phone', 20)->nullable()->index();
            // False for a person who is only a farmer. Keeps the lists of the office fast among millions.
            $table->boolean('is_staff')->default(true);
            $table->timestampTz('blocked_at')->nullable();
            $table->string('blocked_reason', 300)->nullable();
            $table->text('second_step_secret')->nullable(); // encrypted
            $table->timestampTz('second_step_at')->nullable();
            $table->text('second_step_spare')->nullable(); // hashes, encrypted
            $table->timestampTz('signed_out_at')->nullable();
            $table->string('invite_hash', 64)->nullable()->unique();
            $table->timestampTz('invite_until')->nullable();
        });
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_can_be_reached CHECK (email IS NOT NULL OR phone IS NOT NULL)');
        DB::statement('CREATE INDEX users_name_part ON users USING gin (name gin_trgm_ops)');
        DB::statement('CREATE INDEX users_in_order ON users (name, id)');
        DB::statement('CREATE INDEX users_staff_in_order ON users (name, id) WHERE is_staff');

        Schema::create('assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 40);
            $table->foreignUuid('area_id')->constrained()->restrictOnDelete();
            $table->date('ends_on')->nullable();
            $table->foreignUuid('made_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['user_id', 'role', 'area_id']);
            $table->index(['area_id', 'role']);
            $table->index('role');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignments');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_can_be_reached');
        DB::statement('DROP INDEX IF EXISTS users_name_part');
        DB::statement('DROP INDEX IF EXISTS users_in_order');
        DB::statement('DROP INDEX IF EXISTS users_staff_in_order');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'phone', 'is_staff', 'blocked_at', 'blocked_reason', 'second_step_secret', 'second_step_at',
                'second_step_spare', 'signed_out_at', 'invite_hash', 'invite_until',
            ]);
        });
        Schema::dropIfExists('areas');
    }
};
