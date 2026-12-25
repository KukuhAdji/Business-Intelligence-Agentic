<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\StockAlert;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Services\SupplyChainService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class OwnerStockAlertController extends Controller
{
    public function __construct(
        private readonly SupplyChainService $supplyChainService,
    ) {}

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', 'all');

        $query = StockAlert::query()
            ->with([
                'forecastRun',
                'ingredient.preferredSupplier',
                'ingredient.fallbackSupplier',
                'supplierOrders.supplier',
                'supplierOrders.communications',
                'supplierOrders.ownerApprover',
            ])
            ->orderByRaw("CASE WHEN severity = 'critical' THEN 0 ELSE 1 END")
            ->latest();

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $alerts = $query->get();

        $selectedId = $request->integer('selected') ?: ($alerts->first()?->id);
        $selectedAlert = $alerts->firstWhere('id', $selectedId) ?? $alerts->first();

        $allSuppliers = Supplier::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $counts = [
            'all' => StockAlert::count(),
            'notified_owner' => StockAlert::where('status', StockAlert::STATUS_NOTIFIED_OWNER)->count(),
            'po_dispatched' => StockAlert::where('status', StockAlert::STATUS_PO_DISPATCHED)->count(),
            'confirmed_by_supplier' => StockAlert::where('status', StockAlert::STATUS_CONFIRMED_BY_SUPPLIER)->count(),
            'resolved' => StockAlert::where('status', StockAlert::STATUS_RESOLVED)->count(),
        ];

        return view('owner.stock-alerts', [
            'alerts' => $alerts,
            'selectedAlert' => $selectedAlert,
            'allSuppliers' => $allSuppliers,
            'statusFilter' => $status,
            'counts' => $counts,
        ]);
    }

    public function dispatchPo(Request $request, SupplierOrder $supplierOrder): RedirectResponse
    {
        Gate::authorize('dispatch', $supplierOrder);

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:400'],
        ]);

        $result = $this->supplyChainService->dispatchOrder(
            order: $supplierOrder,
            owner: $request->user(),
            note: $validated['note'] ?? null,
        );

        return redirect()
            ->route('owner.stock-alerts.index', ['selected' => $supplierOrder->stock_alert_id])
            ->with($result['dispatched'] ? 'success' : 'warning', $result['message']);
    }

    public function switchSupplier(Request $request, SupplierOrder $supplierOrder): RedirectResponse
    {
        Gate::authorize('switchSupplier', $supplierOrder);

        $validated = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'dispatch_now' => ['sometimes', 'boolean'],
        ]);

        $fallback = Supplier::findOrFail($validated['supplier_id']);

        $result = $this->supplyChainService->switchSupplier(
            order: $supplierOrder,
            fallbackSupplier: $fallback,
            owner: $request->user(),
            dispatchImmediately: $request->boolean('dispatch_now', true),
        );

        return redirect()
            ->route('owner.stock-alerts.index', ['selected' => $supplierOrder->stock_alert_id])
            ->with(($result['ai_connected'] ?? false) ? 'success' : 'warning', $result['message']);
    }

    public function printPo(SupplierOrder $supplierOrder): View
    {
        Gate::authorize('viewAny', SupplierOrder::class);

        $supplierOrder->load(['supplier', 'ownerApprover', 'stockAlert.ingredient']);

        return view('owner.po-print', [
            'order' => $supplierOrder,
        ]);
    }
}
