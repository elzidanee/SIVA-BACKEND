<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the lookups the rules, agent and approval flow run on every claim. PostgreSQL does
 * not index foreign key columns by itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('claims', function (Blueprint $table): void {
            $table->index(['member_id', 'discharge_date']);
            $table->index(['dx_code', 'room_class']);
        });

        Schema::table('claim_lines', function (Blueprint $table): void {
            $table->index('claim_id');
        });

        Schema::table('claim_documents', function (Blueprint $table): void {
            $table->index('claim_id');
        });

        Schema::table('clarification_requests', function (Blueprint $table): void {
            $table->index('proposal_id');
            $table->index('claim_id');
        });

        Schema::table('approvals', function (Blueprint $table): void {
            $table->index('proposal_id');
        });

        Schema::table('memos', function (Blueprint $table): void {
            $table->index(['claim_id', 'claim_version']);
        });
    }

    public function down(): void
    {
        Schema::table('memos', fn (Blueprint $table) => $table->dropIndex(['claim_id', 'claim_version']));
        Schema::table('approvals', fn (Blueprint $table) => $table->dropIndex(['proposal_id']));
        Schema::table('clarification_requests', function (Blueprint $table): void {
            $table->dropIndex(['proposal_id']);
            $table->dropIndex(['claim_id']);
        });
        Schema::table('claim_documents', fn (Blueprint $table) => $table->dropIndex(['claim_id']));
        Schema::table('claim_lines', fn (Blueprint $table) => $table->dropIndex(['claim_id']));
        Schema::table('claims', function (Blueprint $table): void {
            $table->dropIndex(['member_id', 'discharge_date']);
            $table->dropIndex(['dx_code', 'room_class']);
        });
    }
};
