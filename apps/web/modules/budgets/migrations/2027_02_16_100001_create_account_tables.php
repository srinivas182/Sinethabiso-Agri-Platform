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
        // Months that are closed. Nothing can be written into them any more.
        Schema::create('closed_months', function (Blueprint $table) {
            $table->date('month')->primary();
            $table->string('state', 6)->default('asks'); // asks or closed
            $table->uuid('asked_by_id');
            $table->string('asked_by', 255);
            $table->string('closed_by', 255)->nullable();
            $table->jsonb('sums')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
        });

        DB::unprepared(<<<'SQL'
            -- One booking: from one account to another one, always in the same pot. So both sides are always the same.
            CREATE TABLE bookings (
                id uuid NOT NULL,
                day date NOT NULL,
                pot varchar(7) NOT NULL,
                debit varchar(20) NOT NULL,
                credit varchar(20) NOT NULL,
                kind varchar(10) NOT NULL DEFAULT '',
                cents bigint NOT NULL CHECK (cents > 0),
                area_id uuid NOT NULL,
                area_path varchar(200) NOT NULL,
                about varchar(10) NOT NULL,
                about_id varchar(40) NOT NULL,
                text varchar(200) NOT NULL,
                by_name varchar(255) NOT NULL,
                created_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (id, day),
                CONSTRAINT one_pot CHECK (split_part(debit, '.', 1) = pot AND split_part(credit, '.', 1) = pot AND debit <> credit)
            ) PARTITION BY RANGE (day);
            CREATE TABLE bookings_default PARTITION OF bookings DEFAULT;
            CREATE INDEX bookings_about ON bookings (about, about_id);
            CREATE INDEX bookings_newest ON bookings (day DESC, id DESC);

            -- A booking never changes and never goes. A mistake is put right with a second one.
            CREATE OR REPLACE FUNCTION bookings_stay() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP <> 'INSERT' THEN
                    RAISE EXCEPTION 'A booking never changes';
                END IF;
                IF EXISTS (SELECT 1 FROM closed_months WHERE month = date_trunc('month', NEW.day)::date AND state = 'closed') THEN
                    RAISE EXCEPTION 'This month is closed';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER bookings_stay BEFORE INSERT OR UPDATE OR DELETE ON bookings FOR EACH ROW EXECUTE FUNCTION bookings_stay();

            -- What a bank statement says. Cut by month like all big tables.
            CREATE TABLE bank_lines (
                id uuid NOT NULL,
                day date NOT NULL,
                account_id uuid NOT NULL,
                file_id uuid NOT NULL,
                cents bigint NOT NULL,
                text varchar(300) NOT NULL,
                print varchar(64) NOT NULL,
                ref varchar(20),
                state varchar(7) NOT NULL DEFAULT 'open',
                why varchar(10),
                about varchar(10),
                about_id varchar(40),
                note varchar(200),
                by_name varchar(255),
                done_at timestamptz,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (id, day),
                UNIQUE (account_id, day, print)
            ) PARTITION BY RANGE (day);
            CREATE TABLE bank_lines_default PARTITION OF bank_lines DEFAULT;
            CREATE INDEX bank_lines_open ON bank_lines (account_id, day, id) WHERE state = 'open';
            CREATE INDEX bank_lines_file ON bank_lines (file_id);
            CREATE INDEX bank_lines_newest ON bank_lines (account_id, day DESC, id DESC);
        SQL);
        app(MonthParts::class)->prepare('bookings');
        app(MonthParts::class)->prepare('bank_lines');

        // The same as all bookings, added up by place, month and account. Written together with each booking.
        Schema::create('book_sums', function (Blueprint $table) {
            $table->foreignUuid('area_id')->constrained();
            $table->date('month');
            $table->string('account', 20);
            $table->string('kind', 10)->default('');
            $table->string('area_path', 200);
            $table->bigInteger('cents');
            $table->primary(['area_id', 'month', 'account', 'kind']);
        });
        DB::statement('CREATE INDEX book_sums_area ON book_sums (area_path text_pattern_ops, month)');
        DB::statement('CREATE INDEX book_sums_account ON book_sums (account, month)');

        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 80);
            $table->string('pot', 7)->unique(); // one bank account for each pot, so that they cannot mix there either
            $table->string('last', 4); // never the whole number
            $table->bigInteger('balance')->nullable(); // what the newest statement says
            $table->date('balance_on')->nullable();
            $table->timestampsTz();
        });
        Schema::create('bank_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->constrained('bank_accounts');
            $table->string('name', 120);
            $table->string('print', 64);
            $table->string('path', 200)->nullable(); // gone as soon as it is read
            $table->string('state', 7)->default('reading'); // reading, done or failed
            $table->string('message', 300)->nullable();
            $table->date('from_on')->nullable();
            $table->date('to_on')->nullable();
            $table->bigInteger('opening')->nullable();
            $table->bigInteger('closing')->nullable();
            $table->unsignedInteger('lines')->default(0);
            $table->unsignedInteger('new')->default(0);
            $table->unsignedInteger('fitted')->default(0);
            $table->boolean('gap')->default(false);
            $table->string('by_name', 255);
            $table->timestampsTz();
            $table->index(['account_id', 'created_at']);
        });

        Schema::create('costs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique(); // C270115-K7QM4-XZPRT
            $table->string('pot', 7)->default('costs'); // costs or duties
            $table->string('kind', 10);
            $table->string('what', 120);
            $table->unsignedBigInteger('cents');
            $table->date('day');
            $table->foreignUuid('area_id')->constrained();
            $table->string('area_path', 200);
            $table->string('paid', 7)->default('company'); // company, own (pay it back) or later
            $table->string('photo_path', 200)->nullable();
            $table->string('state', 7)->default('asks'); // asks, agreed, refused or gone
            $table->boolean('big')->default(false); // only the payment approver says yes
            $table->string('why', 200)->nullable();
            $table->uuid('by_id');
            $table->string('by_name', 255);
            $table->string('agreed_by', 255)->nullable();
            $table->timestampTz('agreed_at')->nullable();
            $table->date('banked_on')->nullable();
            $table->timestampsTz();
            $table->index(['by_id', 'created_at']);
            $table->index(['day', 'id']);
        });
        DB::statement('CREATE INDEX costs_area ON costs (area_path text_pattern_ops, day)');
        DB::statement("CREATE INDEX costs_asks ON costs (area_path text_pattern_ops) WHERE state = 'asks'");
        DB::statement("CREATE INDEX costs_unpaid ON costs (cents) WHERE state = 'agreed' AND banked_on IS NULL");

        Schema::create('incomes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique(); // S270115-K7QM4-XZPRT
            $table->string('pot', 7)->default('income'); // income or duties
            $table->string('kind', 10);
            $table->string('who', 120);
            $table->string('what', 120);
            $table->unsignedBigInteger('cents');
            $table->date('day');
            $table->foreignUuid('area_id')->constrained();
            $table->string('area_path', 200);
            $table->string('state', 7)->default('open'); // open, paid or gone
            $table->date('banked_on')->nullable();
            $table->string('by_name', 255);
            $table->timestampsTz();
            $table->index(['day', 'id']);
        });
        DB::statement("CREATE INDEX incomes_open ON incomes (cents) WHERE state = 'open'");

        Schema::create('budgets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('area_id')->constrained();
            $table->string('area_path', 200);
            $table->string('kind', 10)->default(''); // empty: everything together
            $table->date('from_on');
            $table->date('to_on');
            $table->unsignedBigInteger('cents');
            $table->string('state', 7)->default('asks'); // asks, agreed, refused or old
            $table->uuid('by_id');
            $table->string('by_name', 255);
            $table->string('agreed_by', 255)->nullable();
            $table->string('why', 200)->nullable();
            $table->timestampsTz();
            $table->index(['area_id', 'from_on']);
        });
        DB::statement("CREATE UNIQUE INDEX budgets_one ON budgets (area_id, kind, from_on) WHERE state = 'agreed'");
        DB::statement("CREATE UNIQUE INDEX budgets_one_asks ON budgets (area_id, kind, from_on) WHERE state = 'asks'");

        // Money that goes from one pot into another one. Always with a reason and two people.
        Schema::create('pot_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('from_pot', 7);
            $table->string('to_pot', 7);
            $table->unsignedBigInteger('cents');
            $table->string('reason', 200);
            $table->string('state', 7)->default('asks'); // asks, agreed or refused
            $table->uuid('by_id');
            $table->string('by_name', 255);
            $table->string('agreed_by', 255)->nullable();
            $table->date('out_on')->nullable();
            $table->date('in_on')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        foreach (['pot_moves', 'budgets', 'incomes', 'costs', 'bank_files', 'bank_lines', 'bank_accounts', 'book_sums', 'bookings', 'closed_months'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS bookings_stay');
    }
};
