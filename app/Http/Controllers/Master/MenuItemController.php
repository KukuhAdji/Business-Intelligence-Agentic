<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\RecipeBom;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MenuItemController extends Controller
{
    public function index(): View
    {
        $menus = MenuItem::query()
            ->with(['recipeBoms.ingredient'])
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        $ingredients = Ingredient::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('master.menus.index', [
            'menus' => $menus,
            'ingredients' => $ingredients,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:40', 'unique:menu_items,sku'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'in:coffee,non_coffee,pastry,food'],
            'price_idr' => ['required', 'integer', 'min:1000'],
            'cogs_idr' => ['nullable', 'integer', 'min:0'],
            'is_available' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $cogs = (int) ($validated['cogs_idr'] ?? 0);
        $price = (int) $validated['price_idr'];
        $marginPct = $price > 0 ? round((($price - $cogs) / $price) * 100, 2) : 0;

        MenuItem::create([
            'sku' => strtoupper(trim($validated['sku'])),
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'price_idr' => $price,
            'cogs_idr' => $cogs,
            'margin_pct' => $marginPct,
            'is_available' => $request->boolean('is_available', true),
            'description' => $validated['description'] ?? null,
        ]);

        return back()->with('success', 'Menu baru berhasil ditambahkan.');
    }

    public function update(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:40', Rule::unique('menu_items', 'sku')->ignore($menuItem->id)],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'in:coffee,non_coffee,pastry,food'],
            'price_idr' => ['required', 'integer', 'min:1000'],
            'is_available' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($menuItem, $validated, $request): void {
            $menuItem->update([
                'sku' => strtoupper(trim($validated['sku'])),
                'name' => trim($validated['name']),
                'category' => $validated['category'],
                'price_idr' => (int) $validated['price_idr'],
                'is_available' => $request->boolean('is_available'),
                'description' => $validated['description'] ?? null,
            ]);

            $this->recalculateCost($menuItem);
        });

        return back()->with('success', "Menu {$menuItem->name} berhasil diperbarui.");
    }

    public function destroy(MenuItem $menuItem): RedirectResponse
    {
        if ($menuItem->salesTransactions()->exists()) {
            return back()->with('error', 'Menu tidak dapat dihapus karena sudah memiliki riwayat transaksi penjualan.');
        }

        $menuItem->delete();

        return back()->with('success', 'Menu berhasil dihapus.');
    }

    public function storeBom(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $validated = $request->validate([
            'ingredient_id' => ['required', 'exists:ingredients,id'],
            'quantity_required' => ['required', 'numeric', 'gt:0'],
        ]);

        $ingredient = Ingredient::findOrFail($validated['ingredient_id']);

        DB::transaction(function () use ($menuItem, $ingredient, $validated): void {
            RecipeBom::updateOrCreate(
                [
                    'menu_item_id' => $menuItem->id,
                    'ingredient_id' => $ingredient->id,
                ],
                [
                    'quantity_required' => $validated['quantity_required'],
                    'unit' => $ingredient->unit,
                ]
            );

            $this->recalculateCost($menuItem);
        });

        return back()->with('success', "Resep BOM untuk {$menuItem->name} berhasil diperbarui.");
    }

    public function destroyBom(MenuItem $menuItem, RecipeBom $recipeBom): RedirectResponse
    {
        if ($recipeBom->menu_item_id !== $menuItem->id) {
            abort(404);
        }

        DB::transaction(function () use ($menuItem, $recipeBom): void {
            $recipeBom->delete();
            $this->recalculateCost($menuItem);
        });

        return back()->with('success', 'Komponen resep BOM berhasil dihapus.');
    }

    private function recalculateCost(MenuItem $menuItem): void
    {
        $boms = $menuItem->recipeBoms()->with('ingredient')->get();

        if ($boms->isNotEmpty()) {
            $cogs = (int) round($boms->sum(function (RecipeBom $bom): float {
                return (float) $bom->quantity_required * (int) ($bom->ingredient?->unit_cost_idr ?? 0);
            }));
        } else {
            $cogs = (int) $menuItem->cogs_idr;
        }

        $price = (int) $menuItem->price_idr;
        $marginPct = $price > 0 ? round((($price - $cogs) / $price) * 100, 2) : 0;

        $menuItem->update([
            'cogs_idr' => $cogs,
            'margin_pct' => $marginPct,
        ]);
    }
}
