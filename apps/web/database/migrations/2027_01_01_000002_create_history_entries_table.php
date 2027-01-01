<?php

use App\Platform\History\HistoryPartitions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Change history. Rows are only ever added: the database itself refuses to change or delete them.
 * One part (partition) per month, because this table grows with every weight, slip and payment.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE history_entries (
                id uuid NOT NULL,
                happened_at timestamptz(3) NOT NULL,
                actor_id uuid NULL,
                actor_name varchar(255) NOT NULL,
                action varchar(80) NOT NULL,
                subject_type varchar(80) NOT NULL,
                subject_id varchar(80) NOT NULL,
                subject_name varchar(255) NOT NULL,
                before jsonb NULL,
                after jsonb NULL,
                reason varchar(500) NULL,
                ip_address varchar(45) NULL,
                PRIMARY KEY (id, happened_at)
            ) PARTITION BY RANGE (happened_at);

            CREATE TABLE history_entries_default PARTITION OF history_entries DEFAULT;

            CREATE INDEX history_entries_time ON history_entries (happened_at DESC, id DESC);
            CREATE INDEX history_entries_subject ON history_entries (subject_type, subject_id, happened_at DESC);
            CREATE INDEX history_entries_actor ON history_entries (actor_id, happened_at DESC);

            CREATE OR REPLACE FUNCTION tshala_history_is_final() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Change history cannot be changed or deleted';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER history_entries_final
                BEFORE UPDATE OR DELETE ON history_entries
                FOR EACH ROW EXECUTE FUNCTION tshala_history_is_final();

            CREATE TRIGGER history_entries_no_truncate
                BEFORE TRUNCATE ON history_entries
                FOR EACH STATEMENT EXECUTE FUNCTION tshala_history_is_final();
        SQL);

        app(HistoryPartitions::class)->prepare();
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS history_entries CASCADE; DROP FUNCTION IF EXISTS tshala_history_is_final();');
    }
};
