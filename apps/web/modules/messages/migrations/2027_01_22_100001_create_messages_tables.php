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
        Schema::create('messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('area_id')->constrained();
            $table->string('area_path', 200);
            $table->jsonb('farms'); // empty: everybody
            $table->string('topic', 20);
            $table->jsonb('texts'); // language => words
            $table->boolean('urgent')->default(false);
            $table->string('state', 8); // asks, ready, sending, done, stopped or refused
            $table->string('about', 60)->nullable()->unique(); // a message that the system writes, only once
            $table->string('why', 300)->nullable();
            $table->unsignedInteger('people')->default(0);
            $table->unsignedInteger('parts')->default(0);
            $table->boolean('example')->default(false);
            $table->timestampTz('go_at');
            $table->date('day'); // all lines stand in one month
            $table->uuid('cursor')->nullable();
            $table->unsignedInteger('batch')->default(0);
            $table->jsonb('counts')->default('{}'); // kept by CountMessage
            $table->uuid('made_by_id')->nullable();
            $table->string('made_by', 255);
            $table->string('checked_by', 255)->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->timestampsTz();
            $table->index('day');
        });
        DB::statement('CREATE INDEX messages_area ON messages (area_path text_pattern_ops, created_at DESC)');
        DB::statement("CREATE INDEX messages_to_go ON messages (go_at) WHERE state IN ('ready', 'sending')");

        // One line for each phone. Parted by month: this is the largest table of a programme.
        DB::unprepared(<<<'SQL'
            CREATE TABLE message_lines (
                id uuid NOT NULL,
                day date NOT NULL,
                message_id uuid NOT NULL,
                farmer_id uuid NOT NULL,
                phone_hash varchar(64) NOT NULL,
                language varchar(8) NOT NULL,
                parts smallint NOT NULL,
                batch integer NOT NULL,
                state varchar(8) NOT NULL DEFAULT 'waiting',
                service_id varchar(40),
                created_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (id, day),
                UNIQUE (message_id, phone_hash, day)
            ) PARTITION BY RANGE (day);
            CREATE INDEX message_lines_state ON message_lines (message_id, state);
            CREATE INDEX message_lines_farmer ON message_lines (farmer_id, day);
            CREATE INDEX message_lines_phone ON message_lines (phone_hash, day);
            CREATE INDEX message_lines_service ON message_lines (service_id) WHERE service_id IS NOT NULL;
            CREATE TABLE message_lines_rest PARTITION OF message_lines DEFAULT;
        SQL);
        app(MonthParts::class)->prepare('message_lines');

        Schema::create('message_replies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('service_id', 40)->unique(); // the service may tell us twice
            $table->uuid('farmer_id')->nullable()->index();
            $table->string('area_path', 200)->nullable();
            $table->string('from', 30); // hidden: +27 82 *** 4567
            $table->string('words', 500);
            $table->boolean('stop')->default(false);
            $table->string('done_by', 255)->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->timestampTz('created_at');
        });
        DB::statement('CREATE INDEX message_replies_open ON message_replies (area_path text_pattern_ops, created_at) WHERE done_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('message_replies');
        Schema::dropIfExists('message_lines');
        Schema::dropIfExists('messages');
    }
};
