<?php

namespace App\Http\Controllers;

use App\Models\SupplierOrder;
use App\Services\SupplyChainService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupplierConfirmationController extends Controller
{
    public function __construct(
        private readonly SupplyChainService $supplyChainService,
    ) {}

    public function show(string $token): View
    {
        $hash = hash('sha256', $token);
        $order = SupplierOrder::query()
            ->with(['supplier', 'stockAlert.ingredient'])
            ->where('confirmation_token_hash', $hash)
            ->firstOrFail();

        $isExpired = $order->confirmation_expires_at && $order->confirmation_expires_at->isPast();

        return view('supplier.confirm', [
            'order' => $order,
            'token' => $token,
            'isExpired' => $isExpired,
        ]);
    }

    public function respond(Request $request, string $token): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:confirm,reject'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $order = $this->supplyChainService->handleSupplierConfirmation(
            plainToken: $token,
            decision: (string) $validated['decision'],
            note: $validated['note'] ?? null,
        );

        $msg = $validated['decision'] === 'confirm'
            ? "Terima kasih. Konfirmasi kesanggupan pengiriman untuk {$order->po_code} telah diterima oleh BRISE Coffee & Eatery Jember."
            : "Laporan kendala stok untuk {$order->po_code} telah diteruskan ke Pemilik BRISE agar dialihkan ke mitra cadangan.";

        return redirect()
            ->route('supplier.confirm.show', ['token' => $token])
            ->with('success', $msg);
    }
}
