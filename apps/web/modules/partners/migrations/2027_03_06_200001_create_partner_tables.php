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
        Schema::create('partners', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->foreignUuid('buyer_id')->nullable()->constrained('buyers');
            $table->jsonb('may'); // stock, orders, book, trace
            $table->string('key_hash', 64)->unique(); // never the key itself
            $table->string('key_end', 4);
            $table->timestamptz('key_at');
            $table->smallInteger('a_minute')->default(60);
            $table->timestamptz('stopped_at')->nullable();
            $table->string('made_by');
            $table->timestamptz('last_at')->nullable();
            $table->timestampsTz();
            $table->index('buyer_id');
        });
        Schema::create('partner_hooks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('partner_id')->unique()->constrained('partners')->cascadeOnDelete();
            $table->string('url', 300);
            $table->text('secret'); // encrypted
            $table->jsonb('steps');
            $table->smallInteger('fails')->default(0);
            $table->timestamptz('off_at')->nullable(); // after too many days without an answer
            $table->timestampsTz();
        });
        // Written in the same transaction as the step of the order. So nothing is lost when a server stops.
        Schema::create('partner_sends', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('hook_id')->constrained('partner_hooks')->cascadeOnDelete();
            $table->string('step', 20);
            $table->string('about', 20);
            $table->jsonb('body');
            $table->smallInteger('tries')->default(0);
            $table->timestamptz('next_at')->nullable(); // null: done or given up
            $table->timestamptz('done_at')->nullable();
            $table->string('answer', 120)->nullable();
            $table->timestampsTz();
            $table->index(['hook_id', 'created_at']);
        });
        DB::statement('CREATE INDEX partner_sends_due ON partner_sends (next_at) WHERE next_at IS NOT NULL');
        // The same order sent two times is one order.
        Schema::create('partner_once', function (Blueprint $table): void {
            $table->foreignUuid('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->string('key', 80);
            $table->string('asked', 64);
            $table->smallInteger('status');
            $table->jsonb('answer');
            $table->timestamptz('created_at');
            $table->primary(['partner_id', 'key']);
            $table->index('created_at');
        });
        DB::unprepared(<<<'SQL'
            CREATE TABLE partner_calls (
                id uuid NOT NULL,
                partner_id uuid NOT NULL,
                method varchar(6) NOT NULL,
                path varchar(120) NOT NULL,
                status smallint NOT NULL,
                ms integer NOT NULL,
                said varchar(160),
                created_at timestamptz NOT NULL,
                PRIMARY KEY (id, created_at)
            ) PARTITION BY RANGE (created_at);
            CREATE TABLE partner_calls_default PARTITION OF partner_calls DEFAULT;
            CREATE INDEX partner_calls_last ON partner_calls (partner_id, created_at DESC);
        SQL);
        app(MonthParts::class)->prepare('partner_calls');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS partner_calls');
        foreach (['partner_once', 'partner_sends', 'partner_hooks', 'partners'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
