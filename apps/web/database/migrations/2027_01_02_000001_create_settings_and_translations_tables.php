<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->jsonb('value');
            $table->timestampsTz();
        });

        // Only what people changed, checked or recorded. The first texts come with the platform.
        Schema::create('translations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('language', 8);
            $table->string('key', 120);
            $table->text('text')->nullable();
            // The English text at the moment of checking or recording. When it changes, a person looks again.
            $table->string('checked_for', 64)->nullable();
            $table->foreignUuid('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('voice_path', 200)->nullable();
            $table->string('voice_for', 64)->nullable();
            $table->timestampsTz();
            $table->unique(['language', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translations');
        Schema::dropIfExists('settings');
    }
};
