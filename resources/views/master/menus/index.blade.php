@extends('layouts.app')

@section('title', 'Menu & Resep BOM')
@section('header', 'Master Menu & Resep BOM')

@section('content')
<div class="space-y-6" x-data="{ showAddModal: false }">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <p class="text-sm text-muted-mono">Kelola daftar menu, harga jual, HPP (COGS), margin otomatis, dan komposisi Resep BOM.</p>
        </div>
        <button type="button" @click="showAddModal = !showAddModal"
                class="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#F6F1E7] text-sm font-semibold transition cursor-pointer">
            <span>+ Tambah Menu</span>
        </button>
    </div>

    {{-- Form Tambah Menu --}}
    <div x-show="showAddModal" x-cloak class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
        <h2 class="font-serif text-lg font-semibold text-ink mb-4">Tambah Menu Baru</h2>
        <form method="POST" action="{{ route('master.menus.store') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-muted-mono mb-1">SKU</label>
                <input type="text" name="sku" required placeholder="MNU-LAT-09"
                       class="w-full rounded-xl border border-[#241A15]/20 bg-white px-3 py-2 text-sm font-mono">
            </div>
            <div>
                <label class="block text-xs font-semibold text-muted-mono mb-1">Nama Menu</label>
                <input type="text" name="name" required placeholder="Kopi Susu Gula Aren"
                       class="w-full rounded-xl border border-[#241A15]/20 bg-white px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-muted-mono mb-1">Kategori</label>
                <select name="category" required class="w-full rounded-xl border border-[#241A15]/20 px-3 py-2 text-sm bg-white">
                    <option value="coffee">Coffee</option>
                    <option value="non_coffee">Non Coffee</option>
                    <option value="pastry">Pastry</option>
                    <option value="food">Food</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-muted-mono mb-1">Harga Jual (IDR)</label>
                <input type="number" name="price_idr" required min="1000" placeholder="25000"
                       class="w-full rounded-xl border border-[#241A15]/20 bg-white px-3 py-2 text-sm font-mono">
            </div>
            <div class="sm:col-span-2 lg:col-span-3">
                <label class="block text-xs font-semibold text-muted-mono mb-1">Deskripsi (Opsional)</label>
                <input type="text" name="description" placeholder="Catatan singkat menu"
                       class="w-full rounded-xl border border-[#241A15]/20 bg-white px-3 py-2 text-sm">
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="w-full px-4 py-2 rounded-xl bg-burgundy text-[#F6F1E7] text-sm font-semibold hover:bg-burgundy-dark cursor-pointer transition">
                    Simpan Menu
                </button>
            </div>
        </form>
    </div>

    {{-- Daftar Menu & Resep BOM --}}
    <div class="space-y-4">
        @forelse($menus as $menu)
            <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs" x-data="{ openBom: false, openEdit: false }">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-mono px-2 py-0.5 rounded-md text-[11px] font-bold bg-parchment text-ink border border-[#241A15]/10">{{ $menu->sku }}</span>
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-sand text-ink uppercase">{{ $menu->category }}</span>
                            <h3 class="text-base font-bold text-ink">{{ $menu->name }}</h3>
                            @if(! $menu->is_available)
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-100 text-rose-700">Nonaktif</span>
                            @endif
                        </div>
                        <p class="text-xs text-muted-mono">
                            Harga: <strong class="font-mono text-ink tabular-nums">Rp {{ number_format($menu->price_idr, 0, ',', '.') }}</strong> &middot;
                            HPP (COGS): <strong class="font-mono text-ink tabular-nums">Rp {{ number_format($menu->cogs_idr, 0, ',', '.') }}</strong> &middot;
                            Margin: <strong class="font-mono tabular-nums {{ (float) $menu->margin_pct >= 35 ? 'text-emerald-700' : 'text-amber-700' }}">{{ number_format((float) $menu->margin_pct, 1) }}%</strong> &middot;
                            Resep: <span class="tabular-nums">{{ $menu->recipeBoms->count() }}</span> bahan
                        </p>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <button type="button" @click="openBom = !openBom"
                                class="px-3 py-1.5 rounded-xl text-xs font-semibold border border-[#241A15]/20 bg-parchment text-ink hover:bg-sand cursor-pointer transition">
                            Resep BOM ({{ $menu->recipeBoms->count() }})
                        </button>
                        <button type="button" @click="openEdit = !openEdit"
                                class="px-3 py-1.5 rounded-xl text-xs font-semibold border border-[#241A15]/20 text-ink hover:bg-sand/60 cursor-pointer transition">
                            Edit
                        </button>
                        <form method="POST" action="{{ route('master.menus.destroy', $menu) }}"
                              onsubmit="return confirm('Hapus menu {{ $menu->name }}?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-semibold text-rose-700 hover:bg-rose-50 cursor-pointer">
                                Hapus
                            </button>
                        </form>
                    </div>
                </div>

                {{-- Edit Menu Form --}}
                <div x-show="openEdit" x-cloak class="mt-4 pt-4 border-t border-stone-200">
                    <form method="POST" action="{{ route('master.menus.update', $menu) }}" class="grid grid-cols-1 sm:grid-cols-5 gap-3 items-end">
                        @csrf
                        @method('PUT')
                        <div>
                            <label class="block text-xs font-semibold text-stone-600 mb-1">SKU</label>
                            <input type="text" name="sku" value="{{ $menu->sku }}" required class="w-full rounded-xl border border-stone-300 px-3 py-1.5 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-stone-600 mb-1">Nama</label>
                            <input type="text" name="name" value="{{ $menu->name }}" required class="w-full rounded-xl border border-stone-300 px-3 py-1.5 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-stone-600 mb-1">Kategori</label>
                            <select name="category" class="w-full rounded-xl border border-stone-300 px-3 py-1.5 text-sm bg-white">
                                @foreach(['coffee', 'non_coffee', 'pastry', 'food'] as $cat)
                                    <option value="{{ $cat }}" @selected($menu->category === $cat)>{{ $cat }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-stone-600 mb-1">Harga (IDR)</label>
                            <input type="number" name="price_idr" value="{{ $menu->price_idr }}" required min="1000" class="w-full rounded-xl border border-stone-300 px-3 py-1.5 text-sm">
                        </div>
                        <div class="flex items-center gap-3">
                            <label class="inline-flex items-center gap-1.5 text-xs text-stone-700">
                                <input type="checkbox" name="is_available" value="1" @checked($menu->is_available) class="rounded border-stone-300">
                                <span>Tersedia</span>
                            </label>
                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#F6F1E7] text-xs font-semibold cursor-pointer transition">
                                Simpan
                            </button>
                        </div>
                    </form>
                </div>

                {{-- BOM Section --}}
                <div x-show="openBom" x-cloak class="mt-4 pt-4 border-t border-stone-200 space-y-3">
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs divide-y divide-stone-200">
                            <thead class="bg-stone-50 text-stone-600">
                                <tr>
                                    <th class="px-3 py-2 text-left">Bahan Baku</th>
                                    <th class="px-3 py-2 text-right">Takaran</th>
                                    <th class="px-3 py-2 text-right">Estimasi Biaya</th>
                                    <th class="px-3 py-2 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-stone-100">
                                @forelse($menu->recipeBoms as $bom)
                                    <tr>
                                        <td class="px-3 py-2 font-medium text-stone-800">{{ $bom->ingredient?->name }}</td>
                                        <td class="px-3 py-2 text-right">{{ number_format((float) $bom->quantity_required, 2, ',', '.') }} {{ $bom->unit }}</td>
                                        <td class="px-3 py-2 text-right">
                                            Rp {{ number_format((float) $bom->quantity_required * (int) ($bom->ingredient?->unit_cost_idr ?? 0), 0, ',', '.') }}
                                        </td>
                                        <td class="px-3 py-2 text-right">
                                            <form method="POST" action="{{ route('master.menus.bom.destroy', [$menu, $bom]) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-rose-600 hover:underline cursor-pointer">Hapus</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-3 py-3 text-center text-stone-500">Belum ada bahan baku di resep BOM menu ini.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <form method="POST" action="{{ route('master.menus.bom.store', $menu) }}" class="flex flex-col sm:flex-row gap-2 items-end bg-cream-50 p-3 rounded-xl border border-stone-200">
                        @csrf
                        <div class="flex-1 w-full">
                            <label class="block text-[11px] font-semibold text-stone-600 mb-1">Tambah / Perbarui Bahan</label>
                            <select name="ingredient_id" required class="w-full rounded-lg border border-stone-300 px-2.5 py-1.5 text-xs bg-white">
                                @foreach($ingredients as $ing)
                                    <option value="{{ $ing->id }}">{{ $ing->name }} ({{ $ing->unit }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="w-full sm:w-40">
                            <label class="block text-[11px] font-semibold text-stone-600 mb-1">Takaran per Porsi</label>
                            <input type="number" step="0.01" min="0.01" name="quantity_required" required placeholder="18"
                                   class="w-full rounded-lg border border-stone-300 px-2.5 py-1.5 text-xs">
                        </div>
                        <button type="submit" class="w-full sm:w-auto px-3 py-1.5 rounded-lg bg-burgundy hover:bg-burgundy-dark text-[#F6F1E7] text-xs font-semibold cursor-pointer transition">
                            Simpan BOM
                        </button>
                    </form>
                </div>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-stone-200 p-8 text-center text-sm text-stone-500">
                Belum ada menu terdaftar.
            </div>
        @endforelse
    </div>
</div>
@endsection
