<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\SalesTransaction;
use App\Models\StockMovement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SalesTransactionController extends Controller
{
    public function index(): View
    {
        $transactions = SalesTransaction::query()
            ->with('menuItem')
            ->latest('sold_at')
            ->paginate(20);

        $menuItems = MenuItem::query()
            ->where('is_available', true)
            ->orderBy('name')
            ->get();

        $todayTotal = (int) SalesTransaction::query()
            ->where('sold_at', '>=', now()->startOfDay())
            ->sum('total_idr');

        $todayCount = SalesTransaction::query()
            ->where('sold_at', '>=', now()->startOfDay())
            ->count();

        return view('master.sales.index', [
            'transactions' => $transactions,
            'menuItems' => $menuItems,
            'todayTotal' => $todayTotal,
            'todayCount' => $todayCount,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'menu_item_id' => ['required', 'exists:menu_items,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:500'],
            'discount_idr' => ['nullable', 'integer', 'min:0'],
            'payment_method' => ['required', 'in:qris,cash,debit'],
            'sold_at' => ['nullable', 'date'],
        ]);

        $menuItem = MenuItem::with('recipeBoms')->findOrFail($validated['menu_item_id']);
        $qty = (int) $validated['quantity'];
        $discount = (int) ($validated['discount_idr'] ?? 0);
        $gross = $menuItem->price_idr * $qty;
        $totalIdr = max(0, $gross - $discount);
        $soldAt = isset($validated['sold_at']) ? now()->parse($validated['sold_at']) : now();

        DB::transaction(function () use ($menuItem, $qty, $discount, $totalIdr, $validated, $soldAt, $request): void {
            $tx = SalesTransaction::create([
                'transaction_code' => 'TRX-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)),
                'menu_item_id' => $menuItem->id,
                'quantity' => $qty,
                'unit_price_idr' => $menuItem->price_idr,
                'total_idr' => $totalIdr,
                'discount_idr' => $discount,
                'payment_method' => $validated['payment_method'],
                'sold_at' => $soldAt,
            ]);

            foreach ($menuItem->recipeBoms as $bom) {
                $ingredient = Ingredient::whereKey($bom->ingredient_id)->lockForUpdate()->first();
                if (! $ingredient) {
                    continue;
                }

                $deduct = (float) $bom->quantity_required * $qty;
                $newStock = max(0.0, (float) $ingredient->current_stock - $deduct);

                $ingredient->update(['current_stock' => $newStock]);

                StockMovement::create([
                    'ingredient_id' => $ingredient->id,
                    'movement_type' => 'out',
                    'quantity_delta' => -$deduct,
                    'stock_after' => $newStock,
                    'reference_type' => 'sales_transaction',
                    'reference_id' => $tx->id,
                    'notes' => "Penjualan {$qty}x {$menuItem->name} ({$tx->transaction_code})",
                    'occurred_at' => $soldAt,
                    'created_by' => $request->user()?->id,
                ]);
            }
        });

        return back()->with('success', "Transaksi {$qty}x {$menuItem->name} berhasil dicatat dan stok BOM diperbarui.");
    }

    public function destroy(SalesTransaction $salesTransaction): RedirectResponse
    {
        $salesTransaction->delete();

        return back()->with('success', 'Catatan transaksi penjualan berhasil dihapus.');
    }
}
