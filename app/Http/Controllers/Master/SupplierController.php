<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function index(): View
    {
        $suppliers = Supplier::query()
            ->withCount('ingredients')
            ->orderBy('name')
            ->get();

        return view('master.suppliers.index', [
            'suppliers' => $suppliers,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:suppliers,code'],
            'name' => ['required', 'string', 'max:120'],
            'contact_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:40'],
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
            'phone' => trim($validated['phone']),
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'lead_time_days' => $validated['lead_time_days'],
            'rating' => $validated['rating'],
            'preference_notes' => $validated['preference_notes'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', 'Pemasok baru berhasil ditambahkan.');
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('suppliers', 'code')->ignore($supplier->id)],
            'name' => ['required', 'string', 'max:120'],
            'contact_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:40'],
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
            'phone' => trim($validated['phone']),
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'lead_time_days' => $validated['lead_time_days'],
            'rating' => $validated['rating'],
            'preference_notes' => $validated['preference_notes'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', "Data pemasok {$supplier->name} berhasil diperbarui.");
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        if ($supplier->ingredients()->exists()) {
            return back()->with('error', 'Pemasok tidak dapat dihapus karena masih menjadi pemasok utama bahan baku.');
        }

        $supplier->delete();

        return back()->with('success', 'Pemasok berhasil dihapus.');
    }
}
