<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\StockAlert;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\User;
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
        $this->supplyChainService->expireOverdueSupplierOrders();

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

        $groupedCounts = StockAlert::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [
            'all' => (int) $groupedCounts->sum(),
            'notified_owner' => (int) ($groupedCounts[StockAlert::STATUS_NOTIFIED_OWNER] ?? 0),
            'po_dispatched' => (int) ($groupedCounts[StockAlert::STATUS_PO_DISPATCHED] ?? 0),
            'confirmed_by_supplier' => (int) ($groupedCounts[StockAlert::STATUS_CONFIRMED_BY_SUPPLIER] ?? 0),
            'resolved' => (int) ($groupedCounts[StockAlert::STATUS_RESOLVED] ?? 0),
        ];

        $supplierAccMessages = AppNotification::query()
            ->where('role_target', User::ROLE_OWNER)
            ->where('type', 'supplier_confirmed')
            ->latest()
            ->limit(6)
            ->get();

        return view('owner.stock-alerts', [
            'alerts' => $alerts,
            'selectedAlert' => $selectedAlert,
            'allSuppliers' => $allSuppliers,
            'statusFilter' => $status,
            'counts' => $counts,
            'supplierAccMessages' => $supplierAccMessages,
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

        $flashLevel = ($result['dispatched'] && ($result['email_sent'] ?? true)) ? 'success' : 'warning';

        return redirect()
            ->route('owner.stock-alerts.index', ['selected' => $supplierOrder->stock_alert_id])
            ->with($flashLevel, $result['message']);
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
