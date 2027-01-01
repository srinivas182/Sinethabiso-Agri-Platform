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
        // Cents for one kg or one egg. One person writes it, another one agrees, and then it never changes: a new price is a new line.
        Schema::create('prices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('product', 60);
            $table->string('grade', 1);
            $table->unsignedInteger('cents');
            $table->date('from_on');
            $table->string('state', 7)->default('asks'); // asks, agreed or refused
            $table->uuid('set_by_id');
            $table->string('set_by', 255);
            $table->string('agreed_by', 255)->nullable();
            $table->timestampTz('agreed_at')->nullable();
            $table->string('why', 200)->nullable();
            $table->timestampsTz();
            $table->index(['product', 'grade', 'from_on']);
        });

        // Where the money of a farmer goes. The details are locked, and only the end is shown.
        Schema::create('pay_ways', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farmer_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('area_id')->constrained();
            $table->string('area_path', 200);
            $table->string('kind', 5); // bank, shap or cash
            $table->text('details');
            $table->string('last', 4);
            $table->string('hash', 64); // finds the same account with many farmers, and nothing else
            $table->string('state', 7)->default('asks'); // asks, agreed, refused, stopped or old
            $table->date('from_on')->nullable();
            $table->uuid('asked_by_id');
            $table->string('asked_by', 255);
            $table->boolean('by_farmer')->default(false);
            $table->string('agreed_by', 255)->nullable();
            $table->string('why', 200)->nullable();
            $table->timestampsTz();
            $table->index('farmer_id');
            $table->index('hash');
        });
        DB::statement("CREATE INDEX pay_ways_asks ON pay_ways (area_path text_pattern_ops) WHERE state = 'asks'");
        DB::statement("CREATE UNIQUE INDEX pay_ways_one_asks ON pay_ways (farmer_id) WHERE state = 'asks'");

        // Something that a farmer pays back, like feed. Only after her yes.
        Schema::create('pay_backs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farmer_id')->constrained()->cascadeOnDelete();
            $table->string('area_path', 200);
            $table->string('what', 120);
            $table->unsignedBigInteger('cents');
            $table->unsignedBigInteger('left');
            $table->unsignedSmallInteger('part'); // of a hundred rand of one payment
            $table->string('state', 7)->default('asks'); // asks, agreed, refused, done or stopped
            $table->string('proof', 5)->nullable(); // page or sign
            $table->text('sign')->nullable();
            $table->timestampTz('agreed_at')->nullable();
            $table->string('by_name', 255);
            $table->timestampsTz();
            $table->index('farmer_id');
        });

        Schema::create('pay_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 80);
            $table->foreignUuid('area_id')->constrained();
            $table->date('until_on');
            $table->string('how', 7)->default('file'); // service or file
            $table->string('state', 8)->default('counting'); // counting, draft, asks, agreed, sending, done, stopped or gone
            $table->unsignedInteger('wards')->default(0);
            $table->unsignedInteger('farmers')->default(0);
            $table->unsignedBigInteger('gross')->default(0);
            $table->unsignedBigInteger('net')->default(0);
            $table->jsonb('left_out')->default('{}');
            $table->string('seal', 64)->nullable(); // what the second person agreed to, and nothing else
            $table->boolean('example')->default(false);
            $table->uuid('made_by_id');
            $table->string('made_by', 255);
            $table->string('agreed_by', 255)->nullable();
            $table->timestampTz('agreed_at')->nullable();
            $table->string('why', 200)->nullable();
            $table->timestampTz('file_at')->nullable();
            $table->string('file_by', 255)->nullable();
            $table->timestampsTz();
        });

        // One ward of a run. Each is counted, sealed and sent by itself, so that many can work at the same time.
        Schema::create('pay_run_wards', function (Blueprint $table) {
            $table->foreignUuid('run_id')->constrained('pay_runs')->cascadeOnDelete();
            $table->foreignUuid('area_id')->constrained();
            $table->unsignedInteger('farmers')->default(0);
            $table->unsignedBigInteger('gross')->default(0);
            $table->unsignedBigInteger('net')->default(0);
            $table->jsonb('left_out')->default('{}');
            $table->string('seal', 64)->nullable();
            $table->timestampTz('counted_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->primary(['run_id', 'area_id']);
        });

        // One farmer in one run. The number starts with the day, so it is found in one monthly part: P270115-K7QM4-XZPRT.
        DB::unprepared(<<<'SQL'
            CREATE TABLE payments (
                number varchar(20) NOT NULL,
                made_on date NOT NULL,
                run_id uuid NOT NULL,
                farmer_id uuid NOT NULL,
                area_id uuid NOT NULL,
                area_path varchar(200) NOT NULL,
                gross bigint NOT NULL,
                back bigint NOT NULL DEFAULT 0,
                net bigint NOT NULL,
                lines jsonb NOT NULL,
                backs jsonb NOT NULL DEFAULT '[]',
                looks jsonb NOT NULL DEFAULT '[]',
                way_id uuid NOT NULL,
                kind varchar(5) NOT NULL,
                last varchar(4) NOT NULL,
                state varchar(7) NOT NULL DEFAULT 'ready',
                why varchar(10),
                service_id varchar(80),
                sent_at timestamptz,
                done_at timestamptz,
                asked_at timestamptz,
                asked varchar(300),
                answer varchar(300),
                answered_by varchar(255),
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (number, made_on)
            ) PARTITION BY RANGE (made_on);
            CREATE TABLE payments_default PARTITION OF payments DEFAULT;
            CREATE INDEX payments_farmer ON payments (farmer_id, made_on DESC);
            CREATE INDEX payments_run ON payments (run_id, state, number);
            CREATE INDEX payments_run_ward ON payments (run_id, area_id, state);
            CREATE INDEX payments_looks ON payments (run_id, number) WHERE looks <> '[]';
            CREATE INDEX payments_area ON payments (area_path text_pattern_ops, made_on);
            CREATE INDEX payments_failed ON payments (made_on DESC, number DESC) WHERE state = 'failed';
            CREATE INDEX payments_asked ON payments (asked_at) WHERE asked_at IS NOT NULL AND answer IS NULL;

            -- A slip stands here once. The database itself refuses to pay it a second time.
            CREATE TABLE paid_slips (
                slip varchar(20) NOT NULL,
                weighed_on date NOT NULL,
                payment varchar(20) NOT NULL,
                PRIMARY KEY (slip, weighed_on)
            ) PARTITION BY RANGE (weighed_on);
            CREATE TABLE paid_slips_default PARTITION OF paid_slips DEFAULT;
            CREATE INDEX paid_slips_payment ON paid_slips (payment);
        SQL);
        app(MonthParts::class)->prepare('payments');
        app(MonthParts::class)->prepare('paid_slips');

        // Kept sums, so that a nation never adds up millions of slips.
        Schema::create('ward_money', function (Blueprint $table) {
            $table->foreignUuid('area_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('area_path', 200);
            foreach (['owed', 'owed_farmers', 'no_way', 'no_price', 'on_way', 'month', 'year', 'failed', 'failed_farmers', 'back'] as $name) {
                $table->bigInteger($name)->default(0);
            }
            $table->date('oldest')->nullable();
            $table->timestampTz('counted_at');
        });
        DB::statement('CREATE INDEX ward_money_area ON ward_money (area_path text_pattern_ops)');
    }

    public function down(): void
    {
        foreach (['ward_money', 'paid_slips', 'payments', 'pay_run_wards', 'pay_runs', 'pay_backs', 'pay_ways', 'prices'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
