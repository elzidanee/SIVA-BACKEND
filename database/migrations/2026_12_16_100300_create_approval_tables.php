<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Proposals, clarification requests, approvals, decisions and the audit log (PRD 8.2, 8.3).
     * `decisions` and `audit_log` are insert-only: a trigger rejects every UPDATE and DELETE.
     */
    public function up(): void
    {
        Schema::create('proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('claim_id')->nullable()->constrained('claims');
            $table->string('kind');
            $table->integer('claim_version')->nullable();
            $table->jsonb('payload');
            $table->char('payload_hash', 64);
            $table->string('suggested_action')->nullable();
            $table->string('status');
            $table->timestampTz('expires_at');
            $table->string('created_by_type');
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->timestampsTz();

            $table->index(['claim_id', 'status']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('clarification_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proposal_id')->constrained('proposals');
            $table->foreignId('claim_id')->constrained('claims');
            $table->jsonb('doc_types');
            $table->text('message_draft');
            $table->string('status');
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proposal_id')->constrained('proposals');
            $table->foreignId('approver_id')->constrained('users');
            $table->string('approver_role');
            $table->string('action');
            $table->string('reason_code')->nullable();
            $table->text('reason_text')->nullable();
            $table->char('approval_hash', 64);
            $table->text('signature');
            $table->timestampTz('signed_at');
            $table->timestampsTz();
        });

        Schema::create('decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('claim_id')->unique()->constrained('claims');
            $table->integer('claim_version');
            $table->foreignId('proposal_id')->constrained('proposals');
            $table->string('action');
            $table->string('reason_code')->nullable();
            $table->text('reason_text')->nullable();
            $table->timestampTz('decided_at');
        });

        Schema::create('audit_log', function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('seq')->unique();
            $table->string('actor_type');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('event');
            $table->string('subject_type');
            $table->string('subject_id')->nullable();
            $table->jsonb('payload');
            $table->char('prev_hash', 64);
            $table->char('hash', 64);
            $table->timestampTz('created_at', 6);
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION siva_reject_modification() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Tabel % bersifat insert-only: % ditolak', TG_TABLE_NAME, TG_OP
                    USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER decisions_insert_only
                BEFORE UPDATE OR DELETE ON decisions
                FOR EACH ROW EXECUTE FUNCTION siva_reject_modification();

            CREATE TRIGGER audit_log_insert_only
                BEFORE UPDATE OR DELETE ON audit_log
                FOR EACH ROW EXECUTE FUNCTION siva_reject_modification();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS audit_log_insert_only ON audit_log;
            DROP TRIGGER IF EXISTS decisions_insert_only ON decisions;
            SQL);

        Schema::dropIfExists('audit_log');
        Schema::dropIfExists('decisions');
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('clarification_requests');
        Schema::dropIfExists('proposals');

        DB::unprepared('DROP FUNCTION IF EXISTS siva_reject_modification();');
    }
};
