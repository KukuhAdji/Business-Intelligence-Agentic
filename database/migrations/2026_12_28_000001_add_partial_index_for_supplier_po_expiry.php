<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "CREATE INDEX IF NOT EXISTS idx_supplier_orders_sent_expires
                 ON supplier_orders (confirmation_expires_at)
                 WHERE status = 'sent_by_ai' AND confirmation_expires_at IS NOT NULL"
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS idx_supplier_orders_sent_expires');
        }
    }
};
