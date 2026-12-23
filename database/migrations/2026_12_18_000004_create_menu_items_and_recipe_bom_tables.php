<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 40)->unique();
            $table->string('name', 120);
            $table->string('category', 40)->index(); // coffee, non_coffee, pastry, food
            $table->unsignedBigInteger('price_idr');
            $table->unsignedBigInteger('cogs_idr')->default(0);
            $table->decimal('margin_pct', 5, 2)->default(0);
            $table->boolean('is_available')->default(true)->index();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('recipe_bom', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_item_id')->constrained('menu_items')->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
            $table->decimal('quantity_required', 12, 3);
            $table->string('unit', 24);
            $table->timestamps();

            $table->unique(['menu_item_id', 'ingredient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_bom');
        Schema::dropIfExists('menu_items');
    }
};
