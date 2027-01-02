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
        DB::unprepared(<<<'SQL'
            CREATE TABLE helper_questions (
                id uuid NOT NULL,
                asker_id uuid NOT NULL,
                farmer_id uuid,
                area_id uuid NOT NULL,
                area_path varchar(200) NOT NULL,
                words varchar(300) NOT NULL,
                language varchar(8) NOT NULL,
                voice boolean NOT NULL DEFAULT false,
                channel varchar(10) NOT NULL,
                office boolean NOT NULL DEFAULT false,
                state varchar(10) NOT NULL,
                kind varchar(10) NOT NULL,
                topic varchar(20),
                answer jsonb NOT NULL DEFAULT '{}',
                found_by varchar(20) NOT NULL DEFAULT 'words',
                helped boolean,
                for_expert boolean NOT NULL DEFAULT false,
                reply varchar(600),
                replied_by_id uuid,
                replied_by varchar(255),
                replied_at timestamptz,
                created_at timestamptz NOT NULL,
                updated_at timestamptz NOT NULL,
                PRIMARY KEY (id, created_at)
            ) PARTITION BY RANGE (created_at);
            CREATE TABLE helper_questions_default PARTITION OF helper_questions DEFAULT;
            CREATE INDEX helper_questions_mine ON helper_questions (asker_id, created_at DESC);
            CREATE INDEX helper_questions_farmer ON helper_questions (farmer_id, created_at DESC);
            CREATE INDEX helper_questions_open ON helper_questions (area_path text_pattern_ops, created_at) WHERE state = 'asked';
            CREATE INDEX helper_questions_last ON helper_questions (created_at DESC, id DESC);
            CREATE INDEX helper_questions_kind ON helper_questions (kind, created_at DESC, id DESC);
            CREATE INDEX helper_questions_bad ON helper_questions (created_at DESC, id DESC) WHERE helped = false;
        SQL);
        app(MonthParts::class)->prepare('helper_questions');

        Schema::create('helper_answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->jsonb('question');
            $table->jsonb('text');
            $table->string('picture', 30);
            $table->uuid('from_question')->nullable();
            $table->string('made_by', 255);
            $table->foreignUuid('made_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('area_id')->constrained()->cascadeOnDelete();
            $table->string('area_path', 200);
            $table->timestampTz('published_at')->nullable();
            $table->string('checked_by', 120)->nullable();
            $table->timestampsTz();
            $table->index(['created_at', 'id']);
        });
        // Sixteen small rows for a month, so that thousands who ask at once do not wait for one row.
        Schema::create('helper_months', function (Blueprint $table) {
            $table->date('month');
            $table->smallInteger('slot');
            foreach (['asked', 'lesson', 'own', 'number', 'person', 'danger', 'unknown', 'yes', 'no', 'replied', 'sent', 'tokens_in', 'tokens_out'] as $name) {
                $table->bigInteger($name)->default(0);
            }
            $table->primary(['month', 'slot']);
        });
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS helper_questions');
        Schema::dropIfExists('helper_answers');
        Schema::dropIfExists('helper_months');
    }
};
