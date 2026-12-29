<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\SupplierCommunication;
use App\Models\SupplierOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ManagerSupplierController extends Controller
{
    public function index(): View
    {
        $suppliers = Supplier::query()
            ->with(['ingredients:id,sku,name,preferred_supplier_id'])
            ->withCount(['ingredients', 'supplierOrders'])
            ->orderBy('name')
            ->get();

        $orders = SupplierOrder::query()
            ->with(['supplier', 'stockAlert.ingredient', 'ownerApprover'])
            ->latest()
            ->limit(20)
            ->get();

        $communications = SupplierCommunication::query()
            ->with(['supplier', 'supplierOrder'])
            ->latest('sent_at')
            ->limit(25)
            ->get();

        return view('manager.suppliers', [
            'suppliers' => $suppliers,
            'orders' => $orders,
            'communications' => $communications,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:suppliers,code'],
            'name' => ['required', 'string', 'max:120'],
            'contact_name' => ['required', 'string', 'max:100'],
            'whatsapp_number' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:300'],
            'lead_time_days' => ['required', 'integer', 'min:1', 'max:60'],
            'rating' => ['required', 'numeric', 'min:1', 'max:5'],
            'preference_notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        Supplier::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'contact_name' => trim($validated['contact_name']),
            'phone' => trim($validated['whatsapp_number']),
            'whatsapp_number' => trim($validated['whatsapp_number']),
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'lead_time_days' => $validated['lead_time_days'],
            'rating' => $validated['rating'],
            'preference_notes' => $validated['preference_notes'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', 'Mitra stok barang baru berhasil ditambahkan.');
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('suppliers', 'code')->ignore($supplier->id)],
            'name' => ['required', 'string', 'max:120'],
            'contact_name' => ['required', 'string', 'max:100'],
            'whatsapp_number' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:300'],
            'lead_time_days' => ['required', 'integer', 'min:1', 'max:60'],
            'rating' => ['required', 'numeric', 'min:1', 'max:5'],
            'preference_notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $supplier->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'contact_name' => trim($validated['contact_name']),
            'phone' => trim($validated['whatsapp_number']),
            'whatsapp_number' => trim($validated['whatsapp_number']),
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'lead_time_days' => $validated['lead_time_days'],
            'rating' => $validated['rating'],
            'preference_notes' => $validated['preference_notes'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', "Data mitra {$supplier->name} berhasil diperbarui.");
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        if (
            $supplier->ingredients()->exists()
            || $supplier->fallbackIngredients()->exists()
            || $supplier->supplierOrders()->exists()
            || $supplier->communications()->exists()
        ) {
            return back()->with('error', 'Mitra pemasok tidak dapat dihapus karena masih terhubung dengan bahan baku (utama/cadangan), riwayat PO, atau log komunikasi.');
        }

        $supplier->delete();

        return back()->with('success', 'Mitra pemasok berhasil dihapus.');
    }
}
