@extends('layouts.app')

@section('title', 'Bahan Baku & Mutasi Stok')
@section('header', 'Bahan Baku & Mutasi Stok')

@section('content')
<div class="space-y-6" x-data="{ showAdd: false }">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <p class="text-sm text-muted-mono">Pantau stok bahan baku, Reorder Point (ROP), masa simpan bahan perishable, dan catat mutasi stok.</p>
        <button type="button" @click="showAdd = !showAdd"
                class="inline-flex items-center justify-center px-4 py-2 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#F6F1E7] text-sm font-semibold transition cursor-pointer">
            + Tambah Bahan Baku
        </button>
    </div>

    {{-- Form Tambah Bahan Baku --}}
    <div x-show="showAdd" x-cloak class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
        <h2 class="font-serif text-lg font-semibold text-ink mb-4">Tambah Bahan Baku Baru</h2>
        <form method="POST" action="{{ route('master.ingredients.store') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1">SKU</label>
                <input type="text" name="sku" required placeholder="ING-OAT-08" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1">Nama Bahan</label>
                <input type="text" name="name" required placeholder="Oat Milk Barista" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1">Satuan</label>
                <input type="text" name="unit" required placeholder="ml / gram / pcs" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1">Kategori</label>
                <select name="category" required class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm bg-white">
                    <option value="perishable">Perishable (Mudah Rusak)</option>
                    <option value="non_perishable">Non Perishable</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1">Stok Awal</label>
                <input type="number" step="0.01" min="0" name="current_stock" required value="0" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1">Reorder Point (ROP)</label>
                <input type="number" step="0.01" min="0" name="reorder_point" required value="1000" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1">Harga / Satuan (IDR)</label>
                <input type="number" min="0" name="unit_cost_idr" required value="0" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1">Pemasok Utama</label>
                <select name="preferred_supplier_id" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm bg-white">
                    <option value="">-- Pilih Pemasok --</option>
                    @foreach($suppliers as $sup)
                        <option value="{{ $sup->id }}">{{ $sup->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2 lg:col-span-4 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-xl bg-burgundy text-[#F6F1E7] text-sm font-semibold hover:bg-burgundy-dark cursor-pointer transition">
                    Simpan Bahan Baku
                </button>
            </div>
        </form>
    </div>

    {{-- Tabel Bahan Baku --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-[#241A15]/10 text-sm">
                <thead class="bg-parchment/80 font-mono text-[11px] font-semibold uppercase tracking-wider text-muted-mono">
                    <tr>
                        <th class="px-5 py-3 text-left">Bahan Baku</th>
                        <th class="px-5 py-3 text-left">Kategori</th>
                        <th class="px-5 py-3 text-right">Stok Saat Ini</th>
                        <th class="px-5 py-3 text-right">ROP</th>
                        <th class="px-5 py-3 text-left">Pemasok</th>
                        <th class="px-5 py-3 text-right">Mutasi Cepat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#241A15]/8 bg-ivory">
                    @forelse($ingredients as $ing)
                        @php
                            $isCritical = (float) $ing->current_stock <= (float) $ing->reorder_point;
                        @endphp
                        <tr class="hover:bg-parchment/50 transition-colors">
                            <td class="px-5 py-3.5">
                                <p class="font-semibold text-ink">{{ $ing->name }}</p>
                                <p class="font-mono text-xs text-muted-mono tabular-nums">{{ $ing->sku }} &middot; Rp {{ number_format($ing->unit_cost_idr, 0, ',', '.') }}/{{ $ing->unit }}</p>
                            </td>
                            <td class="px-5 py-3.5">
                                @if($ing->category === 'perishable')
                                    <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                                        Perishable{{ $ing->shelf_life_days ? " ({$ing->shelf_life_days} hr)" : '' }}
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-sand text-ink">
                                        Non Perishable
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-right font-mono font-bold tabular-nums {{ $isCritical ? 'text-rose-700' : 'text-emerald-700' }}">
                                {{ number_format((float) $ing->current_stock, 0, ',', '.') }} {{ $ing->unit }}
                            </td>
                            <td class="px-5 py-3.5 text-right font-mono tabular-nums text-muted-mono">
                                {{ number_format((float) $ing->reorder_point, 0, ',', '.') }} {{ $ing->unit }}
                            </td>
                            <td class="px-5 py-3.5 text-muted-mono text-xs">
                                {{ $ing->preferredSupplier?->name ?? '-' }}
                            </td>
                            <td class="px-5 py-3.5">
                                <form method="POST" action="{{ route('master.ingredients.movements.store', $ing) }}" class="flex items-center justify-end gap-1.5">
                                    @csrf
                                    <select name="movement_type" class="rounded-lg border border-[#241A15]/20 px-2 py-1 text-xs bg-white text-ink">
                                        <option value="in">+ Masuk</option>
                                        <option value="out">- Keluar</option>
                                        <option value="waste">Waste</option>
                                        <option value="adjustment">Opname</option>
                                    </select>
                                    <input type="number" step="0.01" min="0.01" name="quantity" required placeholder="Qty"
                                           class="w-20 rounded-lg border border-[#241A15]/20 bg-white px-2 py-1 text-xs font-mono">
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-burgundy text-[#F6F1E7] text-xs font-semibold hover:bg-burgundy-dark cursor-pointer transition">
                                        Catat
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-6 text-center text-muted-mono">Belum ada data bahan baku.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Riwayat Mutasi Stok Terbaru --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
        <div class="p-5 sm:px-6 border-b border-[#241A15]/10">
            <h2 class="font-serif text-lg font-semibold text-ink">Riwayat Mutasi Stok Terbaru</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-[#241A15]/10 text-xs">
                <thead class="bg-parchment/80 font-mono text-[11px] uppercase tracking-wider text-muted-mono">
                    <tr>
                        <th class="px-5 py-3 text-left">Waktu</th>
                        <th class="px-5 py-3 text-left">Bahan Baku</th>
                        <th class="px-5 py-3 text-left">Tipe</th>
                        <th class="px-5 py-3 text-right">Delta</th>
                        <th class="px-5 py-3 text-right">Stok Akhir</th>
                        <th class="px-5 py-3 text-left">Catatan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-100">
                    @forelse($recentMovements as $mov)
                        <tr>
                            <td class="px-5 py-2.5 text-stone-500">{{ $mov->occurred_at?->format('d M H:i') }}</td>
                            <td class="px-5 py-2.5 font-semibold text-stone-800">{{ $mov->ingredient?->name }}</td>
                            <td class="px-5 py-2.5 uppercase font-semibold">{{ $mov->movement_type }}</td>
                            <td class="px-5 py-2.5 text-right font-bold {{ (float) $mov->quantity_delta >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">
                                {{ (float) $mov->quantity_delta >= 0 ? '+' : '' }}{{ number_format((float) $mov->quantity_delta, 1, ',', '.') }}
                            </td>
                            <td class="px-5 py-2.5 text-right text-stone-800">{{ number_format((float) $mov->stock_after, 1, ',', '.') }}</td>
                            <td class="px-5 py-2.5 text-stone-600">{{ $mov->notes }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-5 text-center text-stone-500">Belum ada mutasi stok tercatat.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
