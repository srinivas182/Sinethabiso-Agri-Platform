<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The rules for who says yes change with two people too.
        Schema::create('rule_changes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->jsonb('before');
            $table->jsonb('after');
            $table->string('reason', 200);
            $table->string('state', 7)->default('asks');
            $table->uuid('by_id');
            $table->string('by_name');
            $table->string('agreed_by')->nullable();
            $table->string('why', 200)->nullable();
            $table->timestamptz('created_at')->nullable();
            $table->timestamptz('updated_at')->nullable();
        });
        DB::statement("CREATE UNIQUE INDEX rule_changes_one ON rule_changes ((true)) WHERE state = 'asks'");

        Schema::create('audits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->foreignUuid('area_id')->constrained('areas');
            $table->string('area_path', 200);
            $table->date('from_on');
            $table->date('to_on');
            $table->string('state', 6)->default('open');
            $table->text('words')->nullable();
            $table->uuid('by_id');
            $table->string('by_name');
            $table->timestamptz('closed_at')->nullable();
            $table->timestamptz('created_at')->nullable();
            $table->timestamptz('updated_at')->nullable();
        });

        Schema::create('audit_samples', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('audit_id')->constrained('audits')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->integer('wanted');
            $table->bigInteger('total')->nullable();
            $table->string('seed', 32);
            $table->string('by_name');
            $table->timestamptz('created_at')->nullable();
            $table->timestamptz('updated_at')->nullable();
            $table->index('audit_id');
        });

        Schema::create('audit_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('sample_id')->constrained('audit_samples')->cascadeOnDelete();
            $table->integer('place');
            $table->string('kind', 20);
            $table->string('about', 40);
            $table->string('label', 200);
            $table->bigInteger('cents')->nullable();
            $table->boolean('ok')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('by_name')->nullable();
            $table->timestamptz('seen_at')->nullable();
            $table->unique(['sample_id', 'place']);
        });

        Schema::create('audit_points', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('audit_id')->nullable()->constrained('audits')->cascadeOnDelete();
            $table->string('what', 7);
            $table->smallInteger('weight')->default(1);
            $table->string('title', 160);
            $table->string('kind', 20)->nullable();
            $table->string('about', 40)->nullable();
            $table->string('label', 200)->nullable();
            $table->uuid('to_id');
            $table->string('to_name');
            $table->date('due_on');
            $table->string('state', 8)->default('asked');
            $table->uuid('by_id');
            $table->string('by_name');
            $table->timestamptz('closed_at')->nullable();
            $table->timestamptz('created_at')->nullable();
            $table->timestamptz('updated_at')->nullable();
            $table->index(['to_id', 'state']);
            $table->index(['audit_id', 'state']);
        });
        DB::statement("CREATE INDEX audit_points_open ON audit_points (due_on) WHERE state <> 'done'");

        // What was said stays as it was said.
        Schema::create('audit_words', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('point_id')->constrained('audit_points')->cascadeOnDelete();
            $table->string('what', 8);
            $table->text('words');
            $table->string('file_path', 200)->nullable();
            $table->string('file_name', 160)->nullable();
            $table->uuid('by_id');
            $table->string('by_name');
            $table->timestampTz('created_at', 3);
            $table->index(['point_id', 'created_at']);
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION tshala_words_stay() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'What was said to the auditor cannot be changed';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER audit_words_stay BEFORE UPDATE OR DELETE ON audit_words FOR EACH ROW EXECUTE FUNCTION tshala_words_stay();
        SQL);

        Schema::create('odd_things', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key', 160)->unique();
            $table->string('picture', 30);
            $table->string('title', 200);
            $table->string('why', 300);
            $table->foreignUuid('area_id')->constrained('areas')->cascadeOnDelete();
            $table->string('href', 200)->nullable();
            $table->string('kind', 20)->nullable();
            $table->string('about', 40)->nullable();
            $table->string('state', 5)->default('open');
            $table->string('note', 300)->nullable();
            $table->string('by_name')->nullable();
            $table->timestamptz('created_at')->nullable();
            $table->timestamptz('updated_at')->nullable();
            $table->index(['state', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['odd_things', 'audit_words', 'audit_points', 'audit_items', 'audit_samples', 'audits', 'rule_changes'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS tshala_words_stay();');
    }
};
