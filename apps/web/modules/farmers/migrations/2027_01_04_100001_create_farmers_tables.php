<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('farmers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // On the card of the farmer. It tells nothing about the person.
            $table->string('number', 12)->unique();
            $table->foreignUuid('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->foreignUuid('area_id')->constrained()->restrictOnDelete();
            // A copy of the path of the ward, so that a list of a region needs no join. A ward never moves.
            $table->string('area_path', 200);
            $table->string('name', 120);
            $table->string('phone', 20)->nullable()->index();
            $table->string('language', 8)->default('en');
            $table->text('id_number')->nullable(); // encrypted
            $table->string('id_hash', 64)->nullable();
            $table->smallInteger('born')->nullable();
            $table->string('sex', 8)->nullable();
            $table->smallInteger('adults')->nullable();
            $table->smallInteger('children')->nullable();
            $table->jsonb('farms')->default('[]');
            $table->smallInteger('face')->default(0);
            $table->string('photo_path', 200)->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            // The last answer to each question. The full story is in farmer_consents.
            $table->jsonb('answers')->default('{}');
            $table->timestampTz('left_at')->nullable();
            $table->uuid('merged_into')->nullable();
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        DB::statement('CREATE UNIQUE INDEX farmers_id_once ON farmers (id_hash) WHERE merged_into IS NULL');
        DB::statement('CREATE INDEX farmers_in_order ON farmers (name, id) WHERE left_at IS NULL AND merged_into IS NULL');
        DB::statement('CREATE INDEX farmers_left ON farmers (name, id) WHERE left_at IS NOT NULL');
        DB::statement('CREATE INDEX farmers_area ON farmers (area_path text_pattern_ops)');
        DB::statement('CREATE INDEX farmers_name_part ON farmers USING gin (name gin_trgm_ops)');
        DB::statement('CREATE INDEX farmers_farms ON farmers USING gin (farms)');

        // Only added, never changed: the proof of what was asked, in which words, and what was answered.
        Schema::create('farmer_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farmer_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 20);
            $table->boolean('answer');
            $table->text('words');
            $table->string('language', 8);
            $table->foreignUuid('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('asked_by_name', 255);
            $table->timestampTz('answered_at');
            $table->index(['farmer_id', 'answered_at']);
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION tshala_consent_is_final() RETURNS trigger AS $$
            BEGIN
                IF NEW.answer IS DISTINCT FROM OLD.answer OR NEW.words IS DISTINCT FROM OLD.words
                    OR NEW.purpose IS DISTINCT FROM OLD.purpose OR NEW.answered_at IS DISTINCT FROM OLD.answered_at THEN
                    RAISE EXCEPTION 'An answer cannot be changed. Write a new one';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER farmer_consents_final BEFORE UPDATE ON farmer_consents
                FOR EACH ROW EXECUTE FUNCTION tshala_consent_is_final();
        SQL);

        Schema::create('farmer_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farmer_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('path', 200);
            $table->string('type', 40);
            $table->integer('size');
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index('farmer_id');
        });

        Schema::create('farmer_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('area_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('added_by')->constrained('users')->cascadeOnDelete();
            $table->string('path', 200)->nullable();
            $table->string('status', 12)->default('checked');
            $table->integer('rows');
            $table->integer('good');
            $table->integer('added')->default(0);
            $table->integer('doubles')->default(0);
            $table->jsonb('problems')->default('[]');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('farmer_imports');
        Schema::dropIfExists('farmer_documents');
        Schema::dropIfExists('farmer_consents');
        DB::statement('DROP FUNCTION IF EXISTS tshala_consent_is_final()');
        Schema::dropIfExists('farmers');
    }
};
