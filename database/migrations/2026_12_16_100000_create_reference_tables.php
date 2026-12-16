<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master and reference tables (PRD 8.2). All content is fictitious.
     */
    public function up(): void
    {
        Schema::create('providers', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('class', 1);
            $table->timestampsTz();
        });

        Schema::create('members', function (Blueprint $table): void {
            $table->id();
            $table->string('pseudo_id')->unique();
            $table->smallInteger('birth_year');
            $table->char('sex', 1)->nullable();
            $table->timestampsTz();
        });

        Schema::create('ref_diagnoses', function (Blueprint $table): void {
            $table->string('code')->primary();
            $table->string('name');
            $table->smallInteger('los_min');
            $table->smallInteger('los_max');
        });

        Schema::create('ref_procedures', function (Blueprint $table): void {
            $table->string('code')->primary();
            $table->string('name');
            $table->string('category');
        });

        Schema::create('ref_items', function (Blueprint $table): void {
            $table->string('code')->primary();
            $table->string('name');
            $table->string('category');
        });

        Schema::create('ref_dx_procedure', function (Blueprint $table): void {
            $table->string('dx_code');
            $table->string('procedure_code');
            $table->primary(['dx_code', 'procedure_code']);
            $table->foreign('dx_code')->references('code')->on('ref_diagnoses')->cascadeOnDelete();
            $table->foreign('procedure_code')->references('code')->on('ref_procedures')->cascadeOnDelete();
        });

        Schema::create('ref_dx_item', function (Blueprint $table): void {
            $table->string('dx_code');
            $table->string('item_code');
            $table->primary(['dx_code', 'item_code']);
            $table->foreign('dx_code')->references('code')->on('ref_diagnoses')->cascadeOnDelete();
            $table->foreign('item_code')->references('code')->on('ref_items')->cascadeOnDelete();
        });

        Schema::create('ref_tariffs', function (Blueprint $table): void {
            $table->string('item_code');
            $table->string('room_class');
            $table->decimal('median', 14, 2);
            $table->decimal('max_ref', 14, 2);
            $table->primary(['item_code', 'room_class']);
        });

        Schema::create('rule_packs', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('version');
            $table->boolean('active')->default(false);
            $table->timestampsTz();
        });

        Schema::create('rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pack_id')->constrained('rule_packs')->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->smallInteger('weight');
            $table->jsonb('params')->default('{}');
            $table->boolean('enabled')->default(true);
            $table->timestampsTz();
            $table->unique(['pack_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rules');
        Schema::dropIfExists('rule_packs');
        Schema::dropIfExists('ref_tariffs');
        Schema::dropIfExists('ref_dx_item');
        Schema::dropIfExists('ref_dx_procedure');
        Schema::dropIfExists('ref_items');
        Schema::dropIfExists('ref_procedures');
        Schema::dropIfExists('ref_diagnoses');
        Schema::dropIfExists('members');
        Schema::dropIfExists('providers');
    }
};
