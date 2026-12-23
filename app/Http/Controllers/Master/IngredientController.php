<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\StockMovement;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class IngredientController extends Controller
{
    public function index(): View
    {
        $ingredients = Ingredient::query()
            ->with('preferredSupplier')
            ->orderBy('name')
            ->get();

        $suppliers = Supplier::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $recentMovements = StockMovement::query()
            ->with(['ingredient', 'creator'])
            ->latest('occurred_at')
            ->limit(15)
            ->get();

        return view('master.ingredients.index', [
            'ingredients' => $ingredients,
            'suppliers' => $suppliers,
            'recentMovements' => $recentMovements,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:40', 'unique:ingredients,sku'],
            'name' => ['required', 'string', 'max:120'],
            'unit' => ['required', 'string', 'max:24'],
            'current_stock' => ['required', 'numeric', 'min:0'],
            'reorder_point' => ['required', 'numeric', 'min:0'],
            'unit_cost_idr' => ['required', 'integer', 'min:0'],
            'shelf_life_days' => ['nullable', 'integer', 'min:1'],
            'category' => ['required', 'in:perishable,non_perishable'],
            'preferred_supplier_id' => ['nullable', 'exists:suppliers,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        Ingredient::create([
            'sku' => strtoupper(trim($validated['sku'])),
            'name' => trim($validated['name']),
            'unit' => trim($validated['unit']),
            'current_stock' => $validated['current_stock'],
            'reorder_point' => $validated['reorder_point'],
            'unit_cost_idr' => $validated['unit_cost_idr'],
            'shelf_life_days' => $validated['shelf_life_days'] ?? null,
            'category' => $validated['category'],
            'preferred_supplier_id' => $validated['preferred_supplier_id'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', 'Bahan baku berhasil ditambahkan.');
    }

    public function update(Request $request, Ingredient $ingredient): RedirectResponse
    {
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:40', Rule::unique('ingredients', 'sku')->ignore($ingredient->id)],
            'name' => ['required', 'string', 'max:120'],
            'unit' => ['required', 'string', 'max:24'],
            'reorder_point' => ['required', 'numeric', 'min:0'],
            'unit_cost_idr' => ['required', 'integer', 'min:0'],
            'shelf_life_days' => ['nullable', 'integer', 'min:1'],
            'category' => ['required', 'in:perishable,non_perishable'],
            'preferred_supplier_id' => ['nullable', 'exists:suppliers,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $ingredient->update([
            'sku' => strtoupper(trim($validated['sku'])),
            'name' => trim($validated['name']),
            'unit' => trim($validated['unit']),
            'reorder_point' => $validated['reorder_point'],
            'unit_cost_idr' => $validated['unit_cost_idr'],
            'shelf_life_days' => $validated['shelf_life_days'] ?? null,
            'category' => $validated['category'],
            'preferred_supplier_id' => $validated['preferred_supplier_id'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', "Bahan baku {$ingredient->name} berhasil diperbarui.");
    }

    public function destroy(Ingredient $ingredient): RedirectResponse
    {
        if ($ingredient->recipeBoms()->exists() || $ingredient->stockMovements()->exists()) {
            return back()->with('error', 'Bahan baku tidak dapat dihapus karena masih terhubung dengan resep BOM atau mutasi stok.');
        }

        $ingredient->delete();

        return back()->with('success', 'Bahan baku berhasil dihapus.');
    }

    public function recordMovement(Request $request, Ingredient $ingredient): RedirectResponse
    {
        $validated = $request->validate([
            'movement_type' => ['required', 'in:in,out,waste,adjustment'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);

        $qty = (float) $validated['quantity'];
        $type = $validated['movement_type'];

        DB::transaction(function () use ($ingredient, $type, $qty, $validated, $request): void {
            /** @var Ingredient $locked */
            $locked = Ingredient::whereKey($ingredient->id)->lockForUpdate()->firstOrFail();

            $delta = match ($type) {
                'in' => $qty,
                'out', 'waste' => -$qty,
                'adjustment' => $qty - (float) $locked->current_stock,
            };

            $newStock = max(0.0, (float) $locked->current_stock + $delta);

            $locked->update([
                'current_stock' => $newStock,
            ]);

            StockMovement::create([
                'ingredient_id' => $locked->id,
                'movement_type' => $type,
                'quantity_delta' => $delta,
                'stock_after' => $newStock,
                'reference_type' => 'manual_adjustment',
                'reference_id' => null,
                'notes' => $validated['notes'] ?? "Mutasi manual ({$type})",
                'occurred_at' => now(),
                'created_by' => $request->user()?->id,
            ]);
        });

        return back()->with('success', "Mutasi stok {$ingredient->name} berhasil dicatat.");
    }
}
