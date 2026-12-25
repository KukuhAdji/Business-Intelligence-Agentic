<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('phone', 40)->nullable()->after('email');
            $table->string('google_id', 100)->nullable()->after('phone')->index();
            $table->boolean('must_change_password')->default(false)->after('password');
        });

        DB::table('users')
            ->where('role', 'store_manager')
            ->update(['role' => 'manager']);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE users ALTER COLUMN role SET DEFAULT 'user'");
        }

        Schema::table('suppliers', function (Blueprint $table): void {
            $table->string('whatsapp_number', 40)->nullable()->after('phone');
        });

        DB::table('suppliers')
            ->whereNull('whatsapp_number')
            ->update(['whatsapp_number' => DB::raw('phone')]);

        Schema::table('ingredients', function (Blueprint $table): void {
            $table->foreignId('fallback_supplier_id')
                ->nullable()
                ->after('preferred_supplier_id')
                ->constrained('suppliers')
                ->nullOnDelete();
        });

        Schema::table('menu_items', function (Blueprint $table): void {
            $table->string('slug', 140)->nullable()->unique()->after('name');
            $table->string('display_category', 80)->nullable()->after('category');
            $table->string('category_slug', 60)->nullable()->index()->after('display_category');
            $table->jsonb('taste_tags')->nullable()->after('description');
            $table->jsonb('dietary_tags')->nullable()->after('taste_tags');
            $table->string('image_path', 255)->nullable()->after('dietary_tags');
            $table->boolean('is_featured')->default(false)->index()->after('image_path');
            $table->jsonb('promo_bundle_meta')->nullable()->after('is_featured');
        });

        Schema::table('sales_transactions', function (Blueprint $table): void {
            $table->foreignId('recorded_by')
                ->nullable()
                ->after('sold_at')
                ->constrained('users')
                ->nullOnDelete();
        });

        Schema::table('forecast_runs', function (Blueprint $table): void {
            $table->decimal('mape', 8, 4)->nullable()->after('mae');
            $table->foreignId('triggered_by')
                ->nullable()
                ->after('status')
                ->constrained('users')
                ->nullOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE forecast_runs ALTER COLUMN horizon_days SET DEFAULT 30');
        }

        Schema::table('reservations', function (Blueprint $table): void {
            $table->foreignId('user_id')
                ->nullable()
                ->after('booking_code')
                ->constrained('users')
                ->nullOnDelete();
            $table->jsonb('preselected_menus')->nullable()->after('notes');
            $table->string('confirmation_channel', 32)->default('web')->after('preselected_menus');
            $table->timestampTz('checked_in_at')->nullable()->after('confirmation_channel');
            $table->index(['user_id', 'created_at']);
        });

        Schema::table('partnership_inquiries', function (Blueprint $table): void {
            $table->foreignId('user_id')
                ->nullable()
                ->after('inquiry_code')
                ->constrained('users')
                ->nullOnDelete();
            $table->string('proposal_pdf_path', 255)->nullable()->after('budget_idr');
            $table->jsonb('ai_reply_history')->nullable()->after('draft_reply');
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('partnership_inquiries', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'created_at']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['proposal_pdf_path', 'ai_reply_history']);
        });

        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'created_at']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['preselected_menus', 'confirmation_channel', 'checked_in_at']);
        });

        Schema::table('forecast_runs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('triggered_by');
            $table->dropColumn('mape');
        });

        Schema::table('sales_transactions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('recorded_by');
        });

        Schema::table('menu_items', function (Blueprint $table): void {
            $table->dropColumn([
                'slug',
                'display_category',
                'category_slug',
                'taste_tags',
                'dietary_tags',
                'image_path',
                'is_featured',
                'promo_bundle_meta',
            ]);
        });

        Schema::table('ingredients', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('fallback_supplier_id');
        });

        Schema::table('suppliers', function (Blueprint $table): void {
            $table->dropColumn('whatsapp_number');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['phone', 'google_id', 'must_change_password']);
        });
    }
};
