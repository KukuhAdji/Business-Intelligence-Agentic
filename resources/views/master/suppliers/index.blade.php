@extends('layouts.app')

@section('title', 'Pemasok')
@section('header', 'Master Pemasok')

@section('content')
<div class="space-y-6" x-data="{ showAdd: false }">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <p class="text-sm text-muted-mono">Kelola daftar pemasok bahan baku, kontak, lead time pengiriman, dan rating keandalan.</p>
        <button type="button" @click="showAdd = !showAdd"
                class="inline-flex items-center justify-center px-4 py-2 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#F6F1E7] text-sm font-semibold transition cursor-pointer">
            + Tambah Pemasok
        </button>
    </div>

    <div x-show="showAdd" x-cloak class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
        <h2 class="font-serif text-lg font-semibold text-ink mb-4">Tambah Pemasok Baru</h2>
        <form method="POST" action="{{ route('master.suppliers.store') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1">Kode</label>
                <input type="text" name="code" required placeholder="SUP-JBR-05" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1">Nama Pemasok</label>
                <input type="text" name="name" required placeholder="CV Kopi Nusantara" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1">Narahubung</label>
                <input type="text" name="contact_name" required placeholder="Budi Santoso" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1">No. Telepon / WA</label>
                <input type="text" name="phone" required placeholder="08123456789" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1">Lead Time (Hari)</label>
                <input type="number" name="lead_time_days" required min="1" value="2" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1">Rating (1-5)</label>
                <input type="number" step="0.1" min="1" max="5" name="rating" required value="4.5" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-xs font-semibold text-stone-600 mb-1">Catatan Preferensi</label>
                <input type="text" name="preference_notes" placeholder="Pengiriman pagi sebelum jam 09.00" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm">
            </div>
            <div class="sm:col-span-2 lg:col-span-4 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-xl bg-burgundy text-[#F6F1E7] text-sm font-semibold hover:bg-burgundy-dark cursor-pointer transition">
                    Simpan Pemasok
                </button>
            </div>
        </form>
    </div>

    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-[#241A15]/10 text-sm">
                <thead class="bg-parchment/80 font-mono text-[11px] font-semibold uppercase tracking-wider text-muted-mono">
                    <tr>
                        <th class="px-5 py-3 text-left">Pemasok</th>
                        <th class="px-5 py-3 text-left">Kontak</th>
                        <th class="px-5 py-3 text-right">Lead Time</th>
                        <th class="px-5 py-3 text-right">Rating</th>
                        <th class="px-5 py-3 text-right">Bahan Terkait</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#241A15]/8 bg-ivory">
                    @forelse($suppliers as $supplier)
                        <tr class="hover:bg-parchment/50 transition-colors">
                            <td class="px-5 py-3.5">
                                <p class="font-semibold text-ink">{{ $supplier->name }}</p>
                                <p class="text-xs text-muted-mono"><span class="font-mono">{{ $supplier->code }}</span> {{ $supplier->preference_notes ? '· '.$supplier->preference_notes : '' }}</p>
                            </td>
                            <td class="px-5 py-3.5 text-xs text-ink">
                                <p class="font-medium">{{ $supplier->contact_name }}</p>
                                <p class="font-mono text-muted-mono">{{ $supplier->phone }}</p>
                            </td>
                            <td class="px-5 py-3.5 text-right font-mono tabular-nums text-ink">{{ $supplier->lead_time_days }} hari</td>
                            <td class="px-5 py-3.5 text-right font-mono tabular-nums font-semibold text-amber-700">{{ number_format((float) $supplier->rating, 2) }}</td>
                            <td class="px-5 py-3.5 text-right font-mono tabular-nums text-ink">{{ $supplier->ingredients_count }} item</td>
                            <td class="px-5 py-3.5 text-right">
                                <form method="POST" action="{{ route('master.suppliers.destroy', $supplier) }}"
                                      onsubmit="return confirm('Hapus pemasok {{ $supplier->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs font-semibold text-rose-700 hover:underline cursor-pointer">
                                        Hapus
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-6 text-center text-stone-500">Belum ada data pemasok.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
