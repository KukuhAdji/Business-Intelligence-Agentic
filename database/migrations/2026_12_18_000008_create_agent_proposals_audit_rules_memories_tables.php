<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_action_proposals', function (Blueprint $table) {
            $table->id();
            $table->string('proposal_code', 48)->unique();
            $table->string('proposal_type', 40)->index(); // po, promo, partnership_reply, partnership_decision, reservation
            $table->unsignedTinyInteger('tier')->index(); // 1, 2, 3
            $table->string('status', 32)->default('pending_approval')->index(); // pending_approval, approved, rejected, executed
            $table->string('title', 180);
            $table->text('summary')->nullable();
            $table->jsonb('payload');
            $table->jsonb('edited_payload')->nullable();
            $table->string('confidence_level', 32)->default('high_confidence')->index(); // high_confidence, medium_confidence, low_confidence
            $table->boolean('is_escalated_by_gate')->default(false);
            $table->text('rejection_reason')->nullable();
            $table->string('ai_proposal_ref', 80)->nullable()->index();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('executed_at')->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->timestamps();

            $table->index(['status', 'tier', 'created_at']);
        });

        Schema::create('agent_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('tool_name', 80)->index();
            $table->string('actor_type', 24)->index(); // agent, user
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedTinyInteger('tier')->default(1)->index();
            $table->jsonb('input_summary')->nullable();
            $table->jsonb('output_summary')->nullable();
            $table->string('status', 24)->default('success')->index(); // success, failed, blocked, pending
            $table->unsignedInteger('execution_ms')->nullable();
            $table->timestampTz('created_at')->useCurrent()->index();
        });

        Schema::create('business_rules', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->string('label', 120);
            $table->jsonb('value');
            $table->string('value_type', 24)->default('string'); // integer, decimal, string, boolean, json
            $table->text('description')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('agent_memories', function (Blueprint $table) {
            $table->id();
            $table->string('category', 40)->index(); // supplier_pref, rejection_reason, operational_note
            $table->string('reference_type', 64)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('content');
            $table->jsonb('metadata')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['reference_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_memories');
        Schema::dropIfExists('business_rules');
        Schema::dropIfExists('agent_audit_logs');
        Schema::dropIfExists('agent_action_proposals');
    }
};
