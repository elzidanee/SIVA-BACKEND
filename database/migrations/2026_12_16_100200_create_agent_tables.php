<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agent runs, steps, findings and memos (PRD 8.2).
     */
    public function up(): void
    {
        Schema::create('agent_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('claim_id')->constrained('claims');
            $table->string('status');
            $table->jsonb('plan')->nullable();
            $table->integer('step_count')->default(0);
            $table->integer('max_steps');
            $table->integer('clarification_cycles')->default(0);
            $table->string('llm_mode');
            $table->text('error')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();

            $table->index(['claim_id', 'status']);
        });

        Schema::create('agent_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('run_id')->constrained('agent_runs')->cascadeOnDelete();
            $table->integer('seq');
            $table->string('type');
            $table->string('tool_name')->nullable();
            $table->jsonb('input')->default('{}');
            $table->jsonb('output')->default('{}');
            $table->string('status');
            $table->integer('latency_ms')->default(0);
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['run_id', 'seq']);
        });

        Schema::create('findings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('claim_id')->constrained('claims');
            $table->foreignId('run_id')->nullable()->constrained('agent_runs');
            $table->integer('claim_version');
            $table->string('rule_code');
            $table->smallInteger('severity');
            $table->smallInteger('score');
            $table->jsonb('evidence');
            $table->text('explanation');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['claim_id', 'claim_version']);
        });

        Schema::create('memos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('claim_id')->constrained('claims');
            $table->foreignId('run_id')->constrained('agent_runs');
            $table->integer('claim_version');
            $table->text('body_md');
            $table->boolean('validated')->default(false);
            $table->timestampTz('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memos');
        Schema::dropIfExists('findings');
        Schema::dropIfExists('agent_steps');
        Schema::dropIfExists('agent_runs');
    }
};
