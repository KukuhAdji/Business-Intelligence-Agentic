<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\RecipeBom;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Services\SupplyChainService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ManagerInventoryController extends Controller
{
    public function __construct(
        private readonly SupplyChainService $supplyChainService,
    ) {}

    public function index(Request $request): View
    {
        $activeTab = (string) $request->query('tab', 'menus');
        if (! in_array($activeTab, ['menus', 'bom', 'stocks'], true)) {
            $activeTab = 'menus';
        }

        $menus = MenuItem::query()
            ->with(['recipeBoms.ingredient'])
            ->orderBy('display_category')
            ->orderBy('name')
            ->get();

        $ingredients = Ingredient::query()
            ->with(['preferredSupplier', 'fallbackSupplier'])
            ->orderBy('name')
            ->get();

        $suppliers = Supplier::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $recentMovements = StockMovement::query()
            ->with(['ingredient', 'creator'])
            ->latest('occurred_at')
            ->limit(20)
            ->get();

        $receivableOrders = SupplierOrder::query()
            ->with(['supplier', 'stockAlert.ingredient'])
            ->whereIn('status', [SupplierOrder::STATUS_SENT_BY_AI, SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER])
            ->orderBy('expected_delivery_date')
            ->get();

        return view('manager.inventory', [
            'activeTab' => $activeTab,
            'menus' => $menus,
            'ingredients' => $ingredients,
            'suppliers' => $suppliers,
            'recentMovements' => $recentMovements,
            'receivableOrders' => $receivableOrders,
        ]);
    }

    public function storeMenu(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:40', 'unique:menu_items,sku'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'in:coffee,non_coffee,pastry,food'],
            'display_category' => ['required', 'string', 'max:80'],
            'price_idr' => ['required', 'integer', 'min:1000'],
            'cogs_idr' => ['nullable', 'integer', 'min:0'],
            'description' => ['nullable', 'string', 'max:500'],
            'taste_tags' => ['nullable', 'string', 'max:255'],
            'dietary_tags' => ['nullable', 'string', 'max:255'],
            'image_file' => ['nullable', 'image', 'max:3072'],
            'is_available' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
        ]);

        $imagePath = null;
        if ($request->hasFile('image_file')) {
            $imagePath = $request->file('image_file')->store('menu-media', 'public');
        }

        $cogs = (int) ($validated['cogs_idr'] ?? 0);
        $price = (int) $validated['price_idr'];
        $marginPct = $price > 0 ? round((($price - $cogs) / $price) * 100, 2) : 0;

        MenuItem::create([
            'sku' => strtoupper(trim($validated['sku'])),
            'name' => trim($validated['name']),
            'slug' => Str::slug($validated['name']).'-'.strtolower(Str::random(4)),
            'category' => $validated['category'],
            'display_category' => trim($validated['display_category']),
            'category_slug' => Str::slug($validated['display_category']),
            'price_idr' => $price,
            'cogs_idr' => $cogs,
            'margin_pct' => $marginPct,
            'is_available' => $request->boolean('is_available', true),
            'is_featured' => $request->boolean('is_featured', false),
            'description' => $validated['description'] ?? null,
            'taste_tags' => $this->parseCsvTags($validated['taste_tags'] ?? null),
            'dietary_tags' => $this->parseCsvTags($validated['dietary_tags'] ?? null),
            'image_path' => $imagePath,
        ]);

        return redirect()->route('manager.inventory.index', ['tab' => 'menus'])
            ->with('success', 'Menu baru berhasil ditambahkan ke katalog BRISE.');
    }

    public function updateMenu(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:40', Rule::unique('menu_items', 'sku')->ignore($menuItem->id)],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'in:coffee,non_coffee,pastry,food'],
            'display_category' => ['required', 'string', 'max:80'],
            'price_idr' => ['required', 'integer', 'min:1000'],
            'description' => ['nullable', 'string', 'max:500'],
            'taste_tags' => ['nullable', 'string', 'max:255'],
            'dietary_tags' => ['nullable', 'string', 'max:255'],
            'image_file' => ['nullable', 'image', 'max:3072'],
            'is_available' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
        ]);

        $imagePath = $menuItem->image_path;
        if ($request->hasFile('image_file')) {
            $imagePath = $request->file('image_file')->store('menu-media', 'public');
        }

        DB::transaction(function () use ($menuItem, $validated, $request, $imagePath): void {
            $menuItem->update([
                'sku' => strtoupper(trim($validated['sku'])),
                'name' => trim($validated['name']),
                'category' => $validated['category'],
                'display_category' => trim($validated['display_category']),
                'category_slug' => Str::slug($validated['display_category']),
                'price_idr' => (int) $validated['price_idr'],
                'is_available' => $request->boolean('is_available'),
                'is_featured' => $request->boolean('is_featured'),
                'description' => $validated['description'] ?? null,
                'taste_tags' => $this->parseCsvTags($validated['taste_tags'] ?? null),
                'dietary_tags' => $this->parseCsvTags($validated['dietary_tags'] ?? null),
                'image_path' => $imagePath,
            ]);

            $this->recalculateCost($menuItem);
        });

        return redirect()->route('manager.inventory.index', ['tab' => 'menus'])
            ->with('success', "Menu {$menuItem->name} berhasil diperbarui.");
    }

    public function destroyMenu(MenuItem $menuItem): RedirectResponse
    {
        if ($menuItem->salesTransactions()->exists()) {
            return redirect()->route('manager.inventory.index', ['tab' => 'menus'])
                ->with('error', 'Menu tidak dapat dihapus karena sudah memiliki riwayat transaksi penjualan.');
        }

        $menuItem->delete();

        return redirect()->route('manager.inventory.index', ['tab' => 'menus'])
            ->with('success', 'Menu berhasil dihapus.');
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

        return redirect()->route('manager.inventory.index', ['tab' => 'bom'])
            ->with('success', "Resep BOM untuk {$menuItem->name} berhasil diperbarui.");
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

        return redirect()->route('manager.inventory.index', ['tab' => 'bom'])
            ->with('success', 'Komponen resep BOM berhasil dihapus.');
    }

    public function storeIngredient(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:40', 'unique:ingredients,sku'],
            'name' => ['required', 'string', 'max:120'],
            'unit' => ['required', 'string', 'max:24'],
            'current_stock' => ['required', 'numeric', 'min:0'],
            'reorder_point' => ['required', 'numeric', 'min:0'],
            'unit_cost_idr' => ['required', 'integer', 'min:0'],
            'shelf_life_days' => ['nullable', 'integer', 'min:1'],
            'category' => ['required', 'in:perishable,dry,packaging,non_perishable'],
            'preferred_supplier_id' => ['nullable', 'exists:suppliers,id'],
            'fallback_supplier_id' => ['nullable', 'exists:suppliers,id', 'different:preferred_supplier_id'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'fallback_supplier_id.different' => 'Pemasok cadangan tidak boleh sama dengan pemasok utama.',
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
            'fallback_supplier_id' => $validated['fallback_supplier_id'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('manager.inventory.index', ['tab' => 'stocks'])
            ->with('success', 'Bahan baku berhasil ditambahkan.');
    }

    public function updateIngredient(Request $request, Ingredient $ingredient): RedirectResponse
    {
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:40', Rule::unique('ingredients', 'sku')->ignore($ingredient->id)],
            'name' => ['required', 'string', 'max:120'],
            'unit' => ['required', 'string', 'max:24'],
            'reorder_point' => ['required', 'numeric', 'min:0'],
            'unit_cost_idr' => ['required', 'integer', 'min:0'],
            'shelf_life_days' => ['nullable', 'integer', 'min:1'],
            'category' => ['required', 'in:perishable,dry,packaging,non_perishable'],
            'preferred_supplier_id' => ['nullable', 'exists:suppliers,id'],
            'fallback_supplier_id' => ['nullable', 'exists:suppliers,id', 'different:preferred_supplier_id'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'fallback_supplier_id.different' => 'Pemasok cadangan tidak boleh sama dengan pemasok utama.',
        ]);

        $costChanged = (int) $ingredient->unit_cost_idr !== (int) $validated['unit_cost_idr'];

        DB::transaction(function () use ($ingredient, $validated, $request, $costChanged): void {
            $ingredient->update([
                'sku' => strtoupper(trim($validated['sku'])),
                'name' => trim($validated['name']),
                'unit' => trim($validated['unit']),
                'reorder_point' => $validated['reorder_point'],
                'unit_cost_idr' => $validated['unit_cost_idr'],
                'shelf_life_days' => $validated['shelf_life_days'] ?? null,
                'category' => $validated['category'],
                'preferred_supplier_id' => $validated['preferred_supplier_id'] ?? null,
                'fallback_supplier_id' => $validated['fallback_supplier_id'] ?? null,
                'is_active' => $request->boolean('is_active'),
            ]);

            if ($costChanged) {
                $affectedMenus = MenuItem::query()
                    ->whereHas('recipeBoms', fn ($q) => $q->where('ingredient_id', $ingredient->id))
                    ->get();

                foreach ($affectedMenus as $menu) {
                    $this->recalculateCost($menu);
                }
            }
        });

        return redirect()->route('manager.inventory.index', ['tab' => 'stocks'])
            ->with('success', "Bahan baku {$ingredient->name} berhasil diperbarui.");
    }

    public function recordMovement(Request $request, Ingredient $ingredient): RedirectResponse
    {
        $typeInput = (string) $request->input('movement_type', '');
        $qtyRule = $typeInput === 'opname_adjustment' ? 'min:0' : 'gt:0';

        $validated = $request->validate([
            'movement_type' => ['required', 'in:po_receive,waste,opname_adjustment'],
            'quantity' => ['required', 'numeric', $qtyRule],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);

        $qty = (float) $validated['quantity'];
        $type = $validated['movement_type'];

        DB::transaction(function () use ($ingredient, $type, $qty, $validated, $request): void {
            /** @var Ingredient $locked */
            $locked = Ingredient::whereKey($ingredient->id)->lockForUpdate()->firstOrFail();
            $oldStock = (float) $locked->current_stock;

            $targetStock = match ($type) {
                'po_receive' => $oldStock + $qty,
                'waste' => max(0.0, $oldStock - $qty),
                'opname_adjustment' => max(0.0, $qty),
            };

            $newStock = round($targetStock, 3);
            $actualDelta = round($newStock - $oldStock, 3);
            $locked->update(['current_stock' => $newStock]);

            StockMovement::create([
                'ingredient_id' => $locked->id,
                'movement_type' => $type,
                'quantity_delta' => $actualDelta,
                'stock_after' => $newStock,
                'reference_type' => 'manual_inventory',
                'reference_id' => null,
                'notes' => $validated['notes'] ?: "Pencatatan stok ({$type})",
                'occurred_at' => now(),
                'created_by' => $request->user()?->id,
            ]);
        });

        return redirect()->route('manager.inventory.index', ['tab' => 'stocks'])
            ->with('success', "Mutasi stok {$ingredient->name} berhasil dicatat.");
    }

    public function receivePo(Request $request, SupplierOrder $supplierOrder): RedirectResponse
    {
        Gate::authorize('receive', $supplierOrder);

        $order = $this->supplyChainService->receiveOrder($supplierOrder, $request->user());

        return redirect()->route('manager.inventory.index', ['tab' => 'stocks'])
            ->with('success', "Barang dari PO {$order->po_code} ({$order->supplier?->name}) berhasil diterima dan stok fisik diperbarui.");
    }

    /**
     * @return array<int, string>
     */
    private function parseCsvTags(?string $raw): array
    {
        if (! filled($raw)) {
            return [];
        }

        return collect(explode(',', (string) $raw))
            ->map(fn (string $tag): string => strtolower(trim($tag)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function recalculateCost(MenuItem $menuItem): void
    {
        $boms = $menuItem->recipeBoms()->with('ingredient')->get();

        $cogs = $boms->isNotEmpty()
            ? (int) round($boms->sum(fn (RecipeBom $bom): float => (float) $bom->quantity_required * (int) ($bom->ingredient?->unit_cost_idr ?? 0)))
            : (int) $menuItem->cogs_idr;

        $price = (int) $menuItem->price_idr;
        $marginPct = $price > 0 ? round((($price - $cogs) / $price) * 100, 2) : 0;

        $menuItem->update([
            'cogs_idr' => $cogs,
            'margin_pct' => $marginPct,
        ]);
    }
}
