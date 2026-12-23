<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forecast_runs', function (Blueprint $table) {
            $table->id();
            $table->string('run_code', 48)->unique();
            $table->unsignedSmallInteger('horizon_days')->default(14);
            $table->string('model_used', 80);
            $table->decimal('wape', 6, 4)->nullable();
            $table->decimal('mae', 12, 4)->nullable();
            $table->string('confidence_status', 32)->default('high_confidence')->index(); // high_confidence, medium_confidence, low_confidence
            $table->string('status', 24)->default('completed')->index(); // running, completed, failed
            $table->text('notes')->nullable();
            $table->timestampTz('run_at')->index();
            $table->timestamps();
        });

        Schema::create('forecast_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('forecast_run_id')->constrained('forecast_runs')->cascadeOnDelete();
            $table->string('target_type', 24); // revenue, ingredient
            $table->unsignedBigInteger('target_id')->nullable(); // null for total revenue; ingredient_id for ingredient
            $table->date('forecast_date');
            $table->decimal('q10', 14, 3);
            $table->decimal('q50', 14, 3);
            $table->decimal('q90', 14, 3);
            $table->decimal('rop_suggested', 12, 3)->nullable();
            $table->string('confidence_status', 32)->default('high_confidence')->index(); // high_confidence, medium_confidence, low_confidence
            $table->timestamps();

            $table->unique(['forecast_run_id', 'target_type', 'target_id', 'forecast_date'], 'forecast_results_unique_target_date');
            $table->index(['target_type', 'target_id', 'forecast_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forecast_results');
        Schema::dropIfExists('forecast_runs');
    }
};
