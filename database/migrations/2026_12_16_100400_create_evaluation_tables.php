<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Evaluation-only tables and the LLM response cache (PRD 8.2).
     * `ground_truth` must never be read by code under app/Agent.
     */
    public function up(): void
    {
        Schema::create('ground_truth', function (Blueprint $table): void {
            $table->foreignId('claim_id')->primary()->constrained('claims')->cascadeOnDelete();
            $table->jsonb('anomaly_types');
        });

        Schema::create('eval_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('rule_pack_version');
            $table->jsonb('metrics');
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('llm_cache', function (Blueprint $table): void {
            $table->char('key_hash', 64)->primary();
            $table->jsonb('response');
            $table->timestampTz('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('llm_cache');
        Schema::dropIfExists('eval_runs');
        Schema::dropIfExists('ground_truth');
    }
};
