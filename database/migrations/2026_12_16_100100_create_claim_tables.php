<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Claims, claim lines and claim documents (PRD 8.2).
     */
    public function up(): void
    {
        Schema::create('claims', function (Blueprint $table): void {
            $table->id();
            $table->string('claim_no')->unique();
            $table->foreignId('member_id')->constrained('members');
            $table->foreignId('provider_id')->constrained('providers');
            $table->date('admission_date');
            $table->date('discharge_date');
            // No foreign key on purpose: rule R12 must be able to flag unknown diagnosis codes.
            $table->string('dx_code');
            $table->string('room_class');
            $table->decimal('total_amount', 14, 2);
            $table->string('status');
            $table->string('lane', 1)->nullable();
            $table->smallInteger('score')->default(0);
            $table->decimal('priority_score', 10, 2)->default(0);
            $table->integer('version')->default(1);
            $table->boolean('sampled')->default(false);
            $table->char('evidence_hash', 64)->nullable();
            $table->timestampTz('locked_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'lane', 'priority_score']);
            $table->index(['member_id', 'admission_date']);
        });

        Schema::create('claim_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('claim_id')->constrained('claims')->cascadeOnDelete();
            $table->string('item_code');
            $table->string('category');
            $table->string('description');
            $table->integer('qty');
            $table->decimal('unit_price', 14, 2);
            $table->decimal('amount', 14, 2);
            $table->timestampTz('performed_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('claim_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('claim_id')->constrained('claims')->cascadeOnDelete();
            $table->string('type');
            $table->string('status');
            $table->text('content_text')->nullable();
            $table->timestampTz('received_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_documents');
        Schema::dropIfExists('claim_lines');
        Schema::dropIfExists('claims');
    }
};
