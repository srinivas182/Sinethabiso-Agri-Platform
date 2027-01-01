<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How much of one product an area wants to bring in from one month to another.
        Schema::create('plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->string('product', 60);
            $table->string('name', 80);
            $table->string('picture', 30);
            $table->string('unit', 5);
            $table->date('from_on');
            $table->date('to_on');
            $table->decimal('amount', 14, 0);
            $table->string('set_by', 255);
            $table->timestampsTz();
            $table->unique(['area_id', 'product', 'from_on', 'to_on']);
        });
        Schema::table('ward_weeks', fn (Blueprint $table) => $table->index('week'));
    }

    public function down(): void
    {
        Schema::table('ward_weeks', fn (Blueprint $table) => $table->dropIndex(['week']));
        Schema::dropIfExists('plans');
    }
};
