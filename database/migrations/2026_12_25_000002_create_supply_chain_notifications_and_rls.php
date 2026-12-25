<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_alerts', function (Blueprint $table): void {
            $table->id();
            $table->string('alert_code', 48)->unique();
            $table->foreignId('forecast_run_id')->constrained('forecast_runs')->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('ingredients')->cascadeOnDelete();
            $table->decimal('projected_demand_30d', 14, 3);
            $table->decimal('projected_demand_q90', 14, 3)->default(0);
            $table->decimal('current_stock_snapshot', 12, 3);
            $table->decimal('rop_suggested', 12, 3);
            $table->date('projected_stockout_date')->nullable()->index();
            $table->decimal('recommended_order_qty', 12, 3);
            $table->jsonb('split_delivery_plan')->nullable();
            $table->string('severity', 24)->default('warning')->index();
            $table->string('status', 32)->default('notified_owner')->index();
            $table->timestampTz('notified_owner_at')->nullable();
            $table->timestamps();

            $table->index(['forecast_run_id', 'ingredient_id']);
            $table->index(['status', 'severity', 'created_at']);
        });

        Schema::create('supplier_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('po_code', 48)->unique();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('stock_alert_id')->nullable()->constrained('stock_alerts')->nullOnDelete();
            $table->jsonb('items');
            $table->unsignedBigInteger('total_idr');
            $table->date('expected_delivery_date')->nullable();
            $table->string('pdf_storage_path', 255)->nullable();
            $table->string('confirmation_token_hash', 128)->nullable()->index();
            $table->timestampTz('confirmation_expires_at')->nullable();
            $table->string('status', 32)->default('draft')->index();
            $table->foreignId('approved_by_owner')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->text('supplier_response_note')->nullable();
            $table->timestampTz('supplier_responded_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'supplier_id', 'created_at']);
        });

        Schema::create('supplier_communications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_order_id')->nullable()->constrained('supplier_orders')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->string('channel', 24)->index();
            $table->string('direction', 24)->index();
            $table->string('recipient', 160);
            $table->text('message_body');
            $table->string('delivery_status', 32)->default('sent')->index();
            $table->string('external_message_id', 120)->nullable();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->timestampTz('sent_at')->useCurrent()->index();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipient_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('role_target', 24)->index();
            $table->string('type', 48)->index();
            $table->string('title', 180);
            $table->text('body');
            $table->string('action_url', 255)->nullable();
            $table->jsonb('payload')->nullable();
            $table->timestampTz('read_at')->nullable()->index();
            $table->timestamps();

            $table->index(['recipient_id', 'read_at', 'created_at']);
            $table->index(['role_target', 'created_at']);
        });

        Schema::create('user_menu_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('session_id', 80)->index();
            $table->text('prompt_text');
            $table->jsonb('extracted_preferences')->nullable();
            $table->jsonb('recommended_menu_ids')->nullable();
            $table->text('ai_summary')->nullable();
            $table->timestamps();
        });

        Schema::create('owner_command_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->text('command_text');
            $table->string('intent', 64)->nullable()->index();
            $table->jsonb('tool_steps')->nullable();
            $table->jsonb('execution_result')->nullable();
            $table->text('reply_text');
            $table->string('status', 32)->default('completed')->index();
            $table->unsignedInteger('execution_ms')->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            // Enforce append-only immutability on agent_audit_logs at the database layer.
            DB::unprepared("
                CREATE OR REPLACE FUNCTION prevent_audit_log_mutation()
                RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'agent_audit_logs bersifat immutable dan tidak dapat diubah atau dihapus.';
                END;
                $$ LANGUAGE plpgsql;

                DROP TRIGGER IF EXISTS trg_agent_audit_logs_immutable ON agent_audit_logs;
                CREATE TRIGGER trg_agent_audit_logs_immutable
                BEFORE UPDATE OR DELETE ON agent_audit_logs
                FOR EACH ROW EXECUTE FUNCTION prevent_audit_log_mutation();
            ");

            // Lock down public tables on Supabase Data API with RLS enabled while postgres role (Laravel/FastAPI) remains owner.
            $rlsTables = [
                'users',
                'password_reset_tokens',
                'sessions',
                'cache',
                'cache_locks',
                'jobs',
                'job_batches',
                'failed_jobs',
                'migrations',
                'tables',
                'suppliers',
                'ingredients',
                'menu_items',
                'recipe_bom',
                'sales_transactions',
                'stock_movements',
                'forecast_runs',
                'forecast_results',
                'partnership_inquiries',
                'reservations',
                'agent_action_proposals',
                'agent_audit_logs',
                'business_rules',
                'agent_memories',
                'stock_alerts',
                'supplier_orders',
                'supplier_communications',
                'notifications',
                'user_menu_preferences',
                'owner_command_sessions',
            ];

            foreach ($rlsTables as $tableName) {
                DB::statement("ALTER TABLE public.{$tableName} ENABLE ROW LEVEL SECURITY");
            }

            // Public catalog view excluding internal cost/margin fields.
            DB::unprepared('
                CREATE OR REPLACE VIEW public.public_menu_catalog
                WITH (security_invoker = true) AS
                SELECT
                    id,
                    sku,
                    name,
                    slug,
                    category,
                    display_category,
                    category_slug,
                    price_idr,
                    description,
                    taste_tags,
                    dietary_tags,
                    image_path,
                    is_featured,
                    promo_bundle_meta
                FROM public.menu_items
                WHERE is_available = true;
            ');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP VIEW IF EXISTS public.public_menu_catalog');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_agent_audit_logs_immutable ON agent_audit_logs');
            DB::unprepared('DROP FUNCTION IF EXISTS prevent_audit_log_mutation()');
        }

        Schema::dropIfExists('owner_command_sessions');
        Schema::dropIfExists('user_menu_preferences');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('supplier_communications');
        Schema::dropIfExists('supplier_orders');
        Schema::dropIfExists('stock_alerts');
    }
};
