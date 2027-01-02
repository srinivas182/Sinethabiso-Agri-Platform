<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_customers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('address', 190)->unique();
            $table->string('country', 60);
            $table->string('contact', 190)->nullable(); // the person we call
            $table->string('channel', 8)->default('all'); // test, few or all: who gets a release first
            $table->string('state', 8)->default('new'); // new, good, bad, quiet or stopped
            $table->smallInteger('place')->default(2); // bad stands on top
            $table->string('code_hash', 64)->nullable()->unique(); // for one installation, a week long
            $table->timestampTz('code_until')->nullable();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->jsonb('facts')->nullable(); // the last answer: version, modules, parts, backup. Never a person
            $table->jsonb('trouble')->default('[]');
            $table->timestampTz('seen_at')->nullable();
            $table->timestampTz('told_at')->nullable();
            $table->timestampsTz();
            $table->index(['place', 'name', 'id']);
        });
        Schema::create('platform_releases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('number')->unique();
            $table->string('version', 20);
            $table->bigInteger('from_number')->default(0); // older ones need a step in between
            $table->string('stage', 8)->default('ready'); // ready, test, few, all or stopped
            $table->timestampTz('stage_at')->nullable();
            $table->boolean('urgent')->default(false);
            $table->date('ends_on');
            $table->text('manifest'); // letter for letter as it was signed
            $table->jsonb('signatures');
            $table->jsonb('files');
            $table->jsonb('notes');
            $table->string('made_by', 255);
            $table->timestampsTz();
        });
        Schema::create('platform_installs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('customer_id')->constrained('platform_customers')->cascadeOnDelete();
            $table->bigInteger('number');
            $table->string('result', 8); // done, back or refused
            $table->string('why', 12)->nullable();
            $table->timestampTz('at');
            $table->unique(['customer_id', 'number', 'at']);
            $table->index(['number', 'result']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_installs');
        Schema::dropIfExists('platform_releases');
        Schema::dropIfExists('platform_customers');
    }
};
