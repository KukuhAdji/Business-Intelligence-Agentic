<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->string('contact_name', 100);
            $table->string('phone', 40);
            $table->string('email', 120)->nullable();
            $table->text('address')->nullable();
            $table->unsignedSmallInteger('lead_time_days')->default(2);
            $table->decimal('rating', 3, 2)->default(4.50);
            $table->text('preference_notes')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('ingredients', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 40)->unique();
            $table->string('name', 120);
            $table->string('unit', 24); // ml, gram, pcs, liter, kg
            $table->decimal('current_stock', 12, 3)->default(0);
            $table->decimal('reorder_point', 12, 3)->default(0);
            $table->unsignedBigInteger('unit_cost_idr')->default(0);
            $table->unsignedSmallInteger('shelf_life_days')->nullable();
            $table->string('category', 32)->index(); // perishable, non_perishable
            $table->foreignId('preferred_supplier_id')
                ->nullable()
                ->constrained('suppliers')
                ->nullOnDelete();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index(['category', 'current_stock']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ingredients');
        Schema::dropIfExists('suppliers');
    }
};
