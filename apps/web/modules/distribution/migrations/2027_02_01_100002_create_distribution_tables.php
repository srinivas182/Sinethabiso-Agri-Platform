<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What is given besides plants: seed, feed, compost.
        Schema::create('goods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 60);
            $table->string('unit', 20); // bag, packet, piece
            $table->string('picture', 30);
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
        });
        Schema::create('goods_stock', function (Blueprint $table) {
            $table->foreignUuid('nursery_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('goods_id')->constrained('goods')->cascadeOnDelete();
            $table->integer('left');
            $table->primary(['nursery_id', 'goods_id']);
        });

        // What a farmer would like. "thing" is crop:<id> or goods:<id>.
        Schema::create('wishes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farmer_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('area_id')->constrained();
            $table->string('area_path', 200);
            $table->string('thing', 50);
            $table->date('week'); // a Monday
            $table->unsignedInteger('asked');
            $table->string('state', 6)->default('open'); // open, set, done or gone
            $table->string('by_name', 255);
            $table->timestampsTz();
            $table->index('farmer_id');
        });
        DB::statement("CREATE INDEX wishes_open ON wishes (area_path text_pattern_ops, thing, week) WHERE state = 'open'");

        Schema::create('trips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('nursery_id')->constrained();
            $table->string('area_path', 200);
            $table->foreignUuid('driver_id')->constrained('users');
            $table->date('day');
            $table->string('car', 40)->nullable();
            $table->string('state', 7)->default('planned'); // planned, driving or done
            $table->jsonb('loaded')->default('{}'); // what the driver counted into the car
            $table->string('by_name', 255);
            $table->timestampTz('done_at')->nullable();
            $table->timestampsTz();
            $table->index(['driver_id', 'day']);
            $table->index(['nursery_id', 'day']);
        });
        Schema::create('trip_stops', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('trip_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('turn');
            $table->foreignUuid('area_id')->nullable()->constrained(); // a ward
            $table->foreignUuid('to_nursery_id')->nullable()->constrained('nurseries');
            $table->string('place', 80);
            $table->string('at_time', 5)->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->index('trip_id');
        });

        DB::statement('CREATE INDEX wishes_ward ON wishes (area_path, created_at)');

        // What one person gets, from one batch. Here every plant is followed from the nursery to the farm and back.
        Schema::create('allotments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('wish_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('farmer_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('to_nursery_id')->nullable()->constrained('nurseries');
            $table->foreignUuid('area_id')->constrained();
            $table->string('area_path', 200);
            $table->foreignUuid('nursery_id')->constrained();
            $table->string('thing', 50);
            $table->foreignUuid('batch_id')->nullable()->constrained();
            $table->unsignedInteger('amount');
            $table->string('state', 5)->default('set'); // set, given or back
            $table->foreignUuid('stop_id')->nullable()->constrained('trip_stops')->nullOnDelete();
            $table->unsignedInteger('got')->nullable();
            $table->unsignedInteger('broken')->default(0);
            $table->string('proof', 5)->nullable(); // card, sign, other or staff
            $table->string('proof_name', 80)->nullable(); // somebody else who took it home
            $table->text('sign')->nullable(); // lines of a finger, erased with the farmer
            $table->timestampTz('given_at')->nullable();
            $table->string('given_by', 255)->nullable();
            $table->uuid('planting_id')->nullable();
            $table->date('planted_on')->nullable();
            $table->unsignedInteger('died')->nullable();
            $table->string('died_why', 10)->nullable();
            $table->timestampsTz();
            $table->index('farmer_id');
            $table->index('batch_id');
            $table->index('stop_id');
            $table->index('wish_id');
        });
        DB::statement("CREATE INDEX allotments_set ON allotments (nursery_id, thing) WHERE state = 'set'");
        DB::statement('CREATE INDEX allotments_area ON allotments (area_id, created_at)');

        // The same, counted by ward, so that a nation never adds up millions of rows.
        Schema::create('ward_giving', function (Blueprint $table) {
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->string('area_path', 200);
            $table->string('thing', 50);
            $table->bigInteger('asked');
            $table->bigInteger('waits');
            $table->bigInteger('ready');
            $table->bigInteger('given');
            $table->bigInteger('farmers');
            $table->bigInteger('planted');
            $table->bigInteger('died');
            $table->primary(['area_id', 'thing']);
        });
        DB::statement('CREATE INDEX ward_giving_area ON ward_giving (area_path text_pattern_ops)');
    }

    public function down(): void
    {
        foreach (['ward_giving', 'allotments', 'trip_stops', 'trips', 'wishes', 'goods_stock', 'goods'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
