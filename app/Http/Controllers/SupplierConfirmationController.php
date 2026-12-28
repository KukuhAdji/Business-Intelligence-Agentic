<?php

namespace App\Http\Controllers;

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
        $result = $this->supplyChainService->confirmByEmailToken($token);

        return view('supplier.confirm', [
            'state' => $result['state'],
            'order' => $result['order'],
            'token' => $token,
            'ownerContact' => $result['owner_contact'],
            'isExpired' => $result['state'] === 'expired',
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
            ? "Catatan pengiriman untuk {$order->po_code} sudah diterima. Agentic AI telah memperbarui status ke halaman Pemilik."
            : "Laporan kendala stok untuk {$order->po_code} telah diteruskan ke Pemilik BRISE agar dialihkan ke mitra cadangan.";

        return redirect()
            ->route('supplier.confirm.show', ['token' => $token])
            ->with('success', $msg);
    }
}
