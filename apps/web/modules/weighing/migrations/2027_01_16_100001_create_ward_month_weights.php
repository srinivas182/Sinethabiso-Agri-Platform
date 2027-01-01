<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ward_month_weights', function (Blueprint $table) {
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->string('area_path', 200);
            $table->string('product', 60);
            $table->decimal('amount', 14, 2);
            $table->primary(['area_id', 'month', 'product']);
            $table->index('month');
        });
        DB::statement("INSERT INTO ward_month_weights SELECT area_id, date_trunc('month', day)::date, max(area_path), product, sum(good + waiting) FROM ward_weights GROUP BY 1, 2, 4");
    }

    public function down(): void
    {
        Schema::dropIfExists('ward_month_weights');
    }
};
