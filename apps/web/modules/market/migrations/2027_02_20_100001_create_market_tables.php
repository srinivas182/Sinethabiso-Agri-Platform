<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A load from the scale that buyers can see. The number is the number of the load, so the way goes back to every farm.
        Schema::create('market_offers', function (Blueprint $table): void {
            $table->string('number', 20)->primary();
            $table->foreignUuid('area_id')->constrained('areas');
            $table->string('area_path', 200);
            $table->string('place', 120);
            $table->string('product', 60);
            $table->jsonb('name');
            $table->string('picture', 30);
            $table->string('unit', 5);
            $table->string('grade', 8);
            $table->integer('total');
            $table->integer('left');
            $table->integer('farms');
            $table->smallInteger('off')->default(0);
            $table->integer('cost')->default(0);
            $table->string('photo_path', 200)->nullable();
            $table->date('picked_on');
            $table->date('good_until');
            $table->string('state', 7)->default('open'); // open, sold, given, thrown, stopped
            $table->string('why', 200)->nullable();
            $table->string('by_name');
            $table->timestampsTz();
        });
        // The database itself refuses to sell what is not there.
        DB::statement('ALTER TABLE market_offers ADD CONSTRAINT market_left CHECK ("left" >= 0 AND "left" <= total)');
        DB::statement("CREATE INDEX market_offers_open ON market_offers (product, grade, good_until, number) WHERE state = 'open' AND \"left\" > 0");
        DB::statement('CREATE INDEX market_offers_area ON market_offers (area_path text_pattern_ops, created_at)');
        DB::statement("CREATE INDEX market_offers_old ON market_offers (good_until) WHERE state = 'open'");

        Schema::create('market_prices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('product', 60);
            $table->string('grade', 1);
            $table->integer('cents');
            $table->date('from_on');
            $table->string('state', 7)->default('asks');
            $table->uuid('set_by_id');
            $table->string('set_by');
            $table->string('agreed_by')->nullable();
            $table->timestamptz('agreed_at')->nullable();
            $table->string('why', 200)->nullable();
            $table->timestampsTz();
            $table->index(['product', 'grade', 'from_on']);
        });

        Schema::create('buyers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('kind', 10);
            $table->string('phone', 20)->nullable();
            $table->string('address', 200);
            $table->foreignUuid('area_id')->constrained('areas');
            $table->string('area_path', 200);
            $table->bigInteger('limit_cents')->default(0);
            $table->bigInteger('asks_cents')->nullable();
            $table->uuid('asks_by_id')->nullable();
            $table->string('asks_by')->nullable();
            $table->timestamptz('asks_at')->nullable();
            $table->string('limit_by')->nullable();
            $table->smallInteger('days')->default(7);
            $table->bigInteger('credit_cents')->default(0);
            $table->string('state', 7)->default('open'); // open or stopped
            $table->string('by_name');
            $table->timestampsTz();
            $table->index('name');
        });
        DB::statement('CREATE INDEX buyers_asks ON buyers (asks_at) WHERE asks_cents IS NOT NULL');
        Schema::create('buyer_people', function (Blueprint $table): void {
            $table->foreignUuid('buyer_id')->constrained('buyers')->cascadeOnDelete();
            $table->foreignUuid('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->index('buyer_id');
        });

        Schema::create('market_standing', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('buyer_id')->constrained('buyers')->cascadeOnDelete();
            $table->string('product', 60);
            $table->string('grade', 1);
            $table->integer('amount');
            $table->smallInteger('weekday'); // 1 is Monday
            $table->date('last_on')->nullable();
            $table->string('said', 160)->nullable();
            $table->timestamptz('ended_at')->nullable();
            $table->string('by_name');
            $table->timestampsTz();
            $table->index(['weekday', 'product', 'grade']);
            $table->index('buyer_id');
        });

        Schema::create('market_drives', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('driver_id')->constrained('users');
            $table->date('day');
            $table->string('car', 40)->nullable();
            $table->string('state', 7)->default('planned'); // planned, driving, done
            $table->jsonb('loaded')->default('{}');
            $table->string('by_name');
            $table->timestamptz('done_at')->nullable();
            $table->timestampsTz();
            $table->index(['driver_id', 'day']);
            $table->index('day');
        });

        Schema::create('market_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique(); // B270115-K7QM4-XZPRT
            $table->foreignUuid('buyer_id')->constrained('buyers');
            $table->string('area_path', 200);
            $table->date('day');
            $table->string('state', 7)->default('booked'); // booked, driving, done, gone
            $table->bigInteger('cents');
            $table->bigInteger('due')->default(0);
            $table->string('note', 200)->nullable();
            $table->boolean('standing')->default(false);
            $table->foreignUuid('drive_id')->nullable()->constrained('market_drives')->nullOnDelete();
            $table->smallInteger('turn')->default(0);
            $table->string('proof', 5)->nullable();
            $table->string('taken_by', 80)->nullable();
            $table->text('sign')->nullable();
            $table->timestamptz('done_at')->nullable();
            $table->foreignUuid('income_id')->nullable()->constrained('incomes');
            $table->date('pay_until')->nullable();
            $table->uuid('by_id')->nullable();
            $table->string('by_name');
            $table->timestampsTz();
            $table->index(['day', 'id']);
            $table->index(['buyer_id', 'day']);
            $table->index('income_id');
            $table->index('drive_id');
        });
        DB::statement("CREATE INDEX market_orders_open ON market_orders (day) WHERE state IN ('booked', 'driving')");

        Schema::create('market_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('market_orders')->cascadeOnDelete();
            $table->string('product', 60);
            $table->string('name', 80);
            $table->string('picture', 30);
            $table->string('unit', 5);
            $table->string('grade', 1);
            $table->smallInteger('off')->default(0);
            $table->integer('price');
            $table->integer('asked');
            $table->integer('amount');
            $table->integer('got')->nullable();
            $table->string('why', 7)->nullable();
            $table->index('order_id');
        });

        // Which kilos of which load go to whom.
        Schema::create('market_picks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('line_id')->constrained('market_lines')->cascadeOnDelete();
            $table->uuid('order_id');
            $table->string('offer', 20);
            $table->integer('amount');
            $table->integer('got')->nullable();
            $table->index('line_id');
            $table->index('order_id');
            $table->index('offer');
        });

        Schema::create('market_claims', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('market_orders');
            $table->foreignUuid('line_id')->constrained('market_lines');
            $table->foreignUuid('buyer_id')->constrained('buyers');
            $table->integer('amount');
            $table->bigInteger('cents');
            $table->string('words', 300);
            $table->string('photo_path', 200)->nullable();
            $table->string('state', 7)->default('asks');
            $table->string('answer', 200)->nullable();
            $table->uuid('by_id');
            $table->string('by_name');
            $table->string('decided_by')->nullable();
            $table->timestampsTz();
            $table->index('order_id');
        });
        DB::statement("CREATE INDEX market_claims_asks ON market_claims (created_at) WHERE state = 'asks'");

        // Kept sums by ward and month, so that a page about the nation never reads every order.
        Schema::create('market_months', function (Blueprint $table): void {
            $table->date('month');
            $table->foreignUuid('area_id')->constrained('areas');
            $table->string('area_path', 200);
            $table->string('product', 60);
            foreach (['offered', 'sold', 'refused', 'given', 'thrown'] as $amount) {
                $table->bigInteger($amount)->default(0);
            }
            $table->bigInteger('cents')->default(0);
            $table->bigInteger('cost')->default(0);
            $table->primary(['month', 'area_id', 'product']);
        });
        DB::statement('CREATE INDEX market_months_area ON market_months (area_path text_pattern_ops, month)');
    }

    public function down(): void
    {
        foreach (['market_months', 'market_claims', 'market_picks', 'market_lines', 'market_orders', 'market_drives', 'market_standing', 'buyer_people', 'buyers', 'market_prices', 'market_offers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
