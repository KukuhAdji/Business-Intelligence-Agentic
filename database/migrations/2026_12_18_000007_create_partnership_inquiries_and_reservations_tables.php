<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partnership_inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('inquiry_code', 48)->unique();
            $table->string('organization_name', 150);
            $table->string('contact_name', 100);
            $table->string('contact_email', 120)->nullable();
            $table->string('contact_phone', 40);
            $table->string('event_title', 180);
            $table->string('event_type', 64)->index();
            $table->text('description');
            $table->date('requested_date')->nullable()->index();
            $table->unsignedInteger('guests_estimate')->nullable();
            $table->unsignedBigInteger('budget_idr')->nullable();
            $table->string('status', 32)->default('new')->index(); // new, extracted, clarification_pending, pending_decision, approved, rejected
            $table->jsonb('extracted_params')->nullable();
            $table->decimal('fit_score', 5, 2)->nullable();
            $table->text('draft_reply')->nullable();
            $table->timestamps();
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('booking_code', 32)->unique();
            $table->string('customer_name', 120);
            $table->string('contact', 80);
            $table->foreignId('table_id')->constrained('tables')->restrictOnDelete();
            $table->timestampTz('start_time');
            $table->timestampTz('end_time');
            $table->unsignedSmallInteger('party_size');
            $table->string('status', 32)->default('pending_approval')->index(); // pending_approval, confirmed, cancelled, completed, no_show
            $table->unsignedTinyInteger('tier')->default(1)->index();
            $table->boolean('is_vip')->default(false)->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['table_id', 'start_time', 'end_time', 'status'], 'reservations_table_window_status_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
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
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('partnership_inquiries');
    }
};
