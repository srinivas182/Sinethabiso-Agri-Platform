<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Who says yes for somebody who is away, who said the first of two, and the seals of the change history. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stand_ins', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('away_id')->constrained('users')->cascadeOnDelete();
            $table->string('away_name');
            $table->foreignUuid('person_id')->constrained('users')->cascadeOnDelete();
            $table->string('person_name');
            $table->date('from_on');
            $table->date('to_on');
            $table->string('state', 7)->default('asks');
            $table->string('agreed_by')->nullable();
            $table->string('why', 200)->nullable();
            $table->timestamptz('created_at')->nullable();
            $table->timestamptz('updated_at')->nullable();
            $table->index('away_id');
        });
        DB::statement("CREATE INDEX stand_ins_now ON stand_ins (person_id) WHERE state = 'agreed'");

        // One seat is one yes: a person and the one who stands in for this person never count as two.
        Schema::create('yes_votes', function (Blueprint $table): void {
            $table->string('kind', 20);
            $table->string('subject_id', 40);
            $table->string('seal', 64)->default('');
            $table->uuid('seat_id');
            $table->uuid('user_id');
            $table->string('name');
            $table->timestamptz('created_at');
            $table->primary(['kind', 'subject_id', 'seal', 'seat_id']);
        });

        Schema::create('history_seals', function (Blueprint $table): void {
            $table->bigInteger('number')->primary();
            $table->timestampTz('from_at', 3);
            $table->timestampTz('to_at', 3);
            $table->bigInteger('lines')->nullable();
            $table->bigInteger('all_lines')->nullable();
            $table->string('sum', 64)->nullable();
            $table->string('seal', 64)->nullable();
            $table->timestamptz('checked_at')->nullable();
            $table->string('broken', 60)->nullable();
        });
        DB::statement('CREATE INDEX history_seals_to ON history_seals (to_at DESC)');
        DB::statement('CREATE INDEX history_seals_checked ON history_seals (checked_at NULLS FIRST)');

        // Nobody can put a line between lines that are sealed.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION tshala_history_is_sealed() RETURNS trigger AS $$
            BEGIN
                IF NEW.happened_at <= (SELECT to_at FROM history_seals ORDER BY number DESC LIMIT 1) THEN
                    RAISE EXCEPTION 'This part of the change history is sealed';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS history_entries_sealed ON history_entries;
            CREATE TRIGGER history_entries_sealed BEFORE INSERT ON history_entries
                FOR EACH ROW EXECUTE FUNCTION tshala_history_is_sealed();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS history_entries_sealed ON history_entries; DROP FUNCTION IF EXISTS tshala_history_is_sealed();');
        foreach (['history_seals', 'yes_votes', 'stand_ins'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
