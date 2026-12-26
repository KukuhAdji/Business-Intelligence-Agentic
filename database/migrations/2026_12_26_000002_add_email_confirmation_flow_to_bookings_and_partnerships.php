<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->string('customer_email', 150)->nullable()->after('contact')->index();
            $table->string('confirmation_token_hash', 128)->nullable()->after('confirmation_channel')->index();
            $table->timestampTz('confirmation_expires_at')->nullable()->after('confirmation_token_hash');
            $table->timestampTz('confirmed_at')->nullable()->after('confirmation_expires_at');
            $table->timestampTz('confirmation_email_sent_at')->nullable()->after('confirmed_at');
        });

        Schema::table('partnership_inquiries', function (Blueprint $table): void {
            $table->string('confirmation_token_hash', 128)->nullable()->after('ai_reply_history')->index();
            $table->timestampTz('confirmation_expires_at')->nullable()->after('confirmation_token_hash');
            $table->timestampTz('partner_confirmed_at')->nullable()->after('confirmation_expires_at');
            $table->timestampTz('approval_email_sent_at')->nullable()->after('partner_confirmed_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE reservations DROP CONSTRAINT IF EXISTS reservations_no_overlapping_active_booking');
            DB::statement("
                ALTER TABLE reservations
                ADD CONSTRAINT reservations_no_overlapping_active_booking
                EXCLUDE USING gist (
                    table_id WITH =,
                    tstzrange(start_time, end_time, '[)') WITH &&
                )
                WHERE (status IN ('awaiting_confirmation', 'pending_approval', 'confirmed'))
            ");

            DB::statement("
                CREATE INDEX IF NOT EXISTS reservations_awaiting_expiry_idx
                ON reservations (confirmation_expires_at)
                WHERE status = 'awaiting_confirmation'
            ");

            DB::statement("
                CREATE INDEX IF NOT EXISTS partnership_awaiting_expiry_idx
                ON partnership_inquiries (confirmation_expires_at)
                WHERE status = 'approved_awaiting_confirmation'
            ");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS partnership_awaiting_expiry_idx');
            DB::statement('DROP INDEX IF EXISTS reservations_awaiting_expiry_idx');
            DB::statement('ALTER TABLE reservations DROP CONSTRAINT IF EXISTS reservations_no_overlapping_active_booking');
            DB::statement("
                ALTER TABLE reservations
                ADD CONSTRAINT reservations_no_overlapping_active_booking
                EXCLUDE USING gist (
                    table_id WITH =,
                    tstzrange(start_time, end_time, '[)') WITH &&
                )
                WHERE (status IN ('pending_approval', 'confirmed'))
            ");
        }

        Schema::table('partnership_inquiries', function (Blueprint $table): void {
            $table->dropIndex(['confirmation_token_hash']);
            $table->dropColumn([
                'confirmation_token_hash',
                'confirmation_expires_at',
                'partner_confirmed_at',
                'approval_email_sent_at',
            ]);
        });

        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropIndex(['customer_email']);
            $table->dropIndex(['confirmation_token_hash']);
            $table->dropColumn([
                'customer_email',
                'confirmation_token_hash',
                'confirmation_expires_at',
                'confirmed_at',
                'confirmation_email_sent_at',
            ]);
        });
    }
};
