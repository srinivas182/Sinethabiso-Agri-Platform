<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buyers', function (Blueprint $table): void {
            // state is now also asks (wants to join) and refused.
            $table->boolean('joined')->default(false); // came by the public page
            $table->string('charity', 40)->nullable(); // the number in the public register
            $table->string('charity_by')->nullable(); // who looked at the register
        });
        DB::statement("CREATE INDEX buyers_new ON buyers (created_at) WHERE state = 'asks'");
        Schema::table('buyer_people', function (Blueprint $table): void {
            $table->boolean('boss')->default(true);
        });
        Schema::create('buyer_places', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('buyer_id')->constrained('buyers')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('address', 200);
            $table->foreignUuid('area_id')->constrained('areas');
            $table->string('area_path', 200);
            $table->timestamptz('closed_at')->nullable();
            $table->timestampsTz();
            $table->index('buyer_id');
        });

        Schema::create('market_contracts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUuid('buyer_id')->constrained('buyers');
            $table->foreignUuid('place_id')->nullable()->constrained('buyer_places');
            $table->string('product', 60);
            $table->string('grade', 1);
            $table->integer('amount'); // each week
            $table->smallInteger('weekday');
            $table->date('from_on');
            $table->date('to_on');
            $table->integer('cents')->nullable(); // for one, fixed
            $table->string('state', 7)->default('wanted'); // wanted, asks, offered, agreed, refused, ended
            $table->string('note', 300)->nullable();
            $table->string('why', 200)->nullable();
            $table->uuid('set_by_id')->nullable();
            $table->string('set_by')->nullable();
            $table->timestamptz('set_at')->nullable();
            $table->string('agreed_by')->nullable();
            $table->string('buyer_by')->nullable();
            $table->timestamptz('buyer_at')->nullable();
            $table->date('last_on')->nullable();
            $table->string('said', 160)->nullable();
            $table->string('by_name');
            $table->timestampsTz();
            $table->index('buyer_id');
        });
        DB::statement("CREATE INDEX market_contracts_open ON market_contracts (product, to_on) WHERE state = 'agreed'");
        DB::statement("CREATE INDEX market_contracts_waits ON market_contracts (created_at) WHERE state IN ('wanted', 'asks', 'offered')");
        // Who should bring how much. Kept as it was agreed.
        Schema::create('contract_parts', function (Blueprint $table): void {
            $table->foreignUuid('contract_id')->constrained('market_contracts')->cascadeOnDelete();
            $table->foreignUuid('area_id')->constrained('areas');
            $table->string('area_path', 200);
            $table->integer('amount');
            $table->primary(['contract_id', 'area_id']);
            $table->index('area_id');
        });

        Schema::table('market_orders', function (Blueprint $table): void {
            $table->foreignUuid('place_id')->nullable()->constrained('buyer_places');
            $table->boolean('gift')->default(false);
            $table->timestamptz('paid_at')->nullable();
            $table->string('buyer_ref', 60)->nullable(); // the number in the system of the buyer
        });
        Schema::table('market_lines', function (Blueprint $table): void {
            $table->uuid('contract_id')->nullable();
        });
        DB::statement('CREATE INDEX market_lines_contract ON market_lines (contract_id) WHERE contract_id IS NOT NULL');

        Schema::create('market_pays', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('market_orders');
            $table->string('service', 20);
            $table->string('ref', 80)->nullable();
            $table->bigInteger('cents');
            $table->string('state', 7)->default('open'); // open, paid, failed
            $table->uuid('by_id');
            $table->timestampsTz();
            $table->index('order_id');
        });

        // What others pay, written down by a person with the source. No service gives this to us for free.
        Schema::create('market_elsewhere', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('product', 60);
            $table->string('place', 80);
            $table->integer('cents');
            $table->date('day');
            $table->string('by_name');
            $table->timestampsTz();
            $table->index(['product', 'day']);
        });
    }

    public function down(): void
    {
        foreach (['market_elsewhere', 'market_pays', 'contract_parts', 'market_contracts'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('market_lines', fn (Blueprint $table) => $table->dropColumn('contract_id'));
        Schema::table('market_orders', fn (Blueprint $table) => $table->dropColumn(['place_id', 'gift', 'paid_at', 'buyer_ref']));
        Schema::dropIfExists('buyer_places');
        Schema::table('buyer_people', fn (Blueprint $table) => $table->dropColumn('boss'));
        Schema::table('buyers', fn (Blueprint $table) => $table->dropColumn(['joined', 'charity', 'charity_by']));
    }
};
