@extends('layouts.app')

@section('title', 'Menu, BOM & Stok Fisik')
@section('header', 'Inventori: Katalog Menu, Resep BOM & Stok Bahan')

@section('content')
<div class="space-y-6" x-data="{ tab: '{{ $activeTab }}' }">
    {{-- Unified Tabs --}}
    <div class="flex flex-wrap gap-2" role="tablist" aria-label="Tab inventori">
        <button type="button" role="tab" :aria-selected="tab === 'menus'" @click="tab = 'menus'"
                :class="tab === 'menus' ? 'bg-burgundy text-[#FAF7F1] border-burgundy' : 'bg-ivory text-ink border-[#241A15]/15 hover:bg-sand/60'"
                class="min-h-11 px-4 rounded-xl border text-xs font-semibold transition-colors">
            Katalog Menu &amp; Foto ({{ $menus->count() }})
        </button>
        <button type="button" role="tab" :aria-selected="tab === 'bom'" @click="tab = 'bom'"
                :class="tab === 'bom' ? 'bg-burgundy text-[#FAF7F1] border-burgundy' : 'bg-ivory text-ink border-[#241A15]/15 hover:bg-sand/60'"
                class="min-h-11 px-4 rounded-xl border text-xs font-semibold transition-colors">
            Komposisi Resep BOM
        </button>
        <button type="button" role="tab" :aria-selected="tab === 'stocks'" @click="tab = 'stocks'"
                :class="tab === 'stocks' ? 'bg-burgundy text-[#FAF7F1] border-burgundy' : 'bg-ivory text-ink border-[#241A15]/15 hover:bg-sand/60'"
                class="min-h-11 px-4 rounded-xl border text-xs font-semibold transition-colors">
            Stok Bahan, Mutasi &amp; Terima Barang PO ({{ $ingredients->count() }})
        </button>
    </div>

    {{-- TAB 1: Katalog Menu & Foto --}}
    <div x-show="tab === 'menus'" class="space-y-6">
        <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs space-y-4">
            <h2 class="font-serif text-xl font-semibold text-ink">Tambah Menu Baru ke Katalog BRISE</h2>
            <form method="POST" action="{{ route('manager.inventory.menus.store') }}" enctype="multipart/form-data"
                  class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 items-end">
                @csrf
                <div>
                    <label for="m_sku" class="block text-xs font-semibold text-ink mb-1">SKU Menu</label>
                    <input id="m_sku" type="text" name="sku" required placeholder="MNU-52"
                           class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs font-mono">
                </div>
                <div>
                    <label for="m_name" class="block text-xs font-semibold text-ink mb-1">Nama Menu</label>
                    <input id="m_name" type="text" name="name" required placeholder="Nama menu baru"
                           class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs">
                </div>
                <div>
                    <label for="m_cat" class="block text-xs font-semibold text-ink mb-1">Kelompok Operasional</label>
                    <select id="m_cat" name="category" required class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs">
                        <option value="coffee">Coffee</option>
                        <option value="non_coffee">Non-Coffee</option>
                        <option value="pastry">Pastry</option>
                        <option value="food">Food / Snacks</option>
                    </select>
                </div>
                <div>
                    <label for="m_dcat" class="block text-xs font-semibold text-ink mb-1">Seri Tampilan Pelanggan</label>
                    <input id="m_dcat" type="text" name="display_category" required value="Coffee Series"
                           class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs">
                </div>
                <div>
                    <label for="m_price" class="block text-xs font-semibold text-ink mb-1">Harga Jual (IDR)</label>
                    <input id="m_price" type="number" name="price_idr" required min="1000" step="500" placeholder="25000"
                           class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs font-mono">
                </div>
                <div>
                    <label for="m_taste" class="block text-xs font-semibold text-ink mb-1">Tag Rasa (pisahkan koma)</label>
                    <input id="m_taste" type="text" name="taste_tags" placeholder="creamy, sweet, smooth"
                           class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs">
                </div>
                <div>
                    <label for="m_diet" class="block text-xs font-semibold text-ink mb-1">Tag Diet / Alergi</label>
                    <input id="m_diet" type="text" name="dietary_tags" placeholder="oat_milk, dairy_free"
                           class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs">
                </div>
                <div>
                    <label for="m_img" class="block text-xs font-semibold text-ink mb-1">Foto Menu (JPG/PNG/WebP)</label>
                    <input id="m_img" type="file" name="image_file" accept="image/*"
                           class="w-full text-xs text-muted-mono file:mr-2 file:min-h-11 file:px-3 file:rounded-xl file:border file:border-[#241A15]/18 file:bg-sand file:text-ink">
                </div>
                <div class="sm:col-span-2 lg:col-span-3">
                    <label for="m_desc" class="block text-xs font-semibold text-ink mb-1">Deskripsi Singkat</label>
                    <input id="m_desc" type="text" name="description" placeholder="Keterangan rasa dan karakter menu"
                           class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs">
                </div>
                <div>
                    <button type="submit" class="w-full min-h-11 px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold">
                        Simpan Menu Baru
                    </button>
                </div>
            </form>
        </section>

        <section class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
            <div class="px-5 py-4 border-b border-[#241A15]/10">
                <h2 class="font-serif text-xl font-semibold text-ink">Daftar Katalog Menu Aktif di Supabase</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[#241A15]/10 text-xs sm:text-sm">
                    <thead class="bg-[#FAF7F1] font-mono text-[10px] uppercase tracking-[0.14em] text-muted-mono">
                        <tr>
                            <th class="px-4 py-3 text-left">Menu &amp; SKU</th>
                            <th class="px-4 py-3 text-left">Kategori</th>
                            <th class="px-4 py-3 text-right">Harga</th>
                            <th class="px-4 py-3 text-right">HPP / Margin</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#241A15]/8">
                        @foreach ($menus as $menu)
                            <tr class="hover:bg-[#F3ECE0]/60">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        @if ($menu->imageUrl())
                                            <img src="{{ $menu->imageUrl() }}" alt="{{ $menu->name }}" width="40" height="40" loading="lazy"
                                                 class="w-10 h-10 rounded-lg object-cover shrink-0 border border-[#241A15]/10">
                                        @else
                                            <div class="w-10 h-10 rounded-lg bg-sand/70 shrink-0 flex items-center justify-center font-mono text-[10px] text-muted-mono">
                                                {{ substr($menu->sku, -2) }}
                                            </div>
                                        @endif
                                        <div>
                                            <p class="font-semibold text-ink">{{ $menu->name }}</p>
                                            <p class="font-mono text-[11px] text-muted-mono">{{ $menu->sku }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-muted-mono">{{ $menu->display_category ?: $menu->category }}</td>
                                <td class="px-4 py-3 text-right font-mono font-semibold tabular-nums text-ink">Rp {{ number_format($menu->price_idr, 0, ',', '.') }}</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums text-xs">
                                    <span class="text-muted-mono">Rp {{ number_format($menu->cogs_idr, 0, ',', '.') }}</span>
                                    <span class="block font-semibold {{ $menu->margin_pct >= 35 ? 'text-[#065F46]' : 'text-[#9F1239]' }}">{{ number_format((float) $menu->margin_pct, 1) }}%</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $menu->is_available ? 'bg-[#ECFDF5] text-[#065F46]' : 'bg-sand text-muted-mono' }}">
                                        {{ $menu->is_available ? 'Tersedia' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <form x-data="{ menuName: @js($menu->name) }"
                                          x-ref="delMenu{{ $menu->id }}"
                                          method="POST"
                                          action="{{ route('manager.inventory.menus.destroy', $menu) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="button"
                                                @click="$dispatch('brise-confirm', {
                                                    title: 'Hapus Menu?',
                                                    message: 'Menu ' + menuName + ' akan dihapus dari katalog.',
                                                    confirmText: 'Ya, Hapus',
                                                    variant: 'danger',
                                                    onConfirm: () => $refs.delMenu{{ $menu->id }}.submit()
                                                })"
                                                class="text-xs font-semibold text-[#9F1239] hover:underline">
                                            Hapus
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- TAB 2: Komposisi Resep BOM --}}
    <div x-show="tab === 'bom'" x-cloak x-data="{ bomSearch: '' }" class="space-y-4">
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="font-serif text-lg font-semibold text-ink">Komposisi Resep BOM ({{ $menus->count() }} Menu)</h2>
                <p class="text-xs text-muted-mono">HPP &amp; margin menu dihitung otomatis setiap kali resep atau harga satuan bahan baku diperbarui.</p>
            </div>
            <label for="bom-menu-search" class="sr-only">Cari menu di tab BOM</label>
            <input id="bom-menu-search"
                   type="search"
                   x-model="bomSearch"
                   placeholder="Cari nama atau SKU menu..."
                   class="w-full sm:w-64 min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3.5 text-xs text-ink">
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        @foreach ($menus as $menu)
            <article x-show="!bomSearch.trim() || @js(mb_strtolower($menu->name.' '.$menu->sku)).includes(bomSearch.trim().toLowerCase())"
                     class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs space-y-3.5">
                <div class="flex items-start justify-between gap-2 border-b border-[#241A15]/10 pb-2.5">
                    <div>
                        <p class="font-mono text-[10px] text-burgundy">{{ $menu->sku }}</p>
                        <h3 class="font-serif text-lg font-semibold text-ink">{{ $menu->name }}</h3>
                    </div>
                    <span class="font-mono text-xs font-semibold text-[#065F46] tabular-nums">
                        Margin {{ number_format((float) $menu->margin_pct, 1) }}%
                    </span>
                </div>

                @if ($menu->recipeBoms->isEmpty())
                    <p class="text-xs text-muted-mono">Belum ada komponen resep BOM terpasang.</p>
                @else
                    <ul class="divide-y divide-[#241A15]/8 text-xs">
                        @foreach ($menu->recipeBoms as $bom)
                            <li class="py-1.5 flex items-center justify-between gap-2">
                                <span class="text-ink">{{ $bom->ingredient?->name }}</span>
                                <div class="flex items-center gap-3">
                                    <span class="font-mono font-semibold text-ink tabular-nums">{{ (float) $bom->quantity_required }} {{ $bom->unit }}</span>
                                    <form x-data="{ ingName: @js($bom->ingredient?->name ?? 'bahan ini') }"
                                          x-ref="delBom{{ $bom->id }}"
                                          method="POST"
                                          action="{{ route('manager.inventory.bom.destroy', [$menu, $bom]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="button"
                                                @click="$dispatch('brise-confirm', {
                                                    title: 'Hapus Komposisi Resep?',
                                                    message: 'Bahan ' + ingName + ' akan dihapus dari resep menu ini.',
                                                    confirmText: 'Ya, Hapus',
                                                    variant: 'danger',
                                                    onConfirm: () => $refs.delBom{{ $bom->id }}.submit()
                                                })"
                                                class="text-[#9F1239] hover:underline">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <form method="POST" action="{{ route('manager.inventory.bom.store', $menu) }}" class="grid grid-cols-12 gap-2 pt-2 border-t border-[#241A15]/10">
                    @csrf
                    <div class="col-span-6">
                        <label class="sr-only">Bahan Baku</label>
                        <select name="ingredient_id" required class="w-full min-h-10 rounded-lg border border-[#241A15]/18 bg-white px-2.5 py-1.5 text-xs">
                            @foreach ($ingredients as $ing)
                                <option value="{{ $ing->id }}">{{ $ing->name }} ({{ $ing->unit }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-span-3">
                        <label class="sr-only">Takaran</label>
                        <input type="number" name="quantity_required" step="any" min="0.01" required placeholder="Qty"
                               class="w-full min-h-10 rounded-lg border border-[#241A15]/18 bg-white px-2.5 py-1.5 text-xs font-mono">
                    </div>
                    <div class="col-span-3">
                        <button type="submit" class="w-full min-h-10 rounded-lg bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold">
                            Simpan
                        </button>
                    </div>
                </form>
            </article>
        @endforeach
        </div>
    </div>

    {{-- TAB 3: Stok Bahan, Mutasi & Terima Barang PO --}}
    <div x-show="tab === 'stocks'" x-cloak class="space-y-6">
        {{-- Terima Barang PO dari Mitra --}}
        @if ($receivableOrders->isNotEmpty())
            <section class="bg-[#FAF7F1] rounded-2xl border border-[#241A15]/14 p-5 space-y-3">
                <h2 class="font-serif text-xl font-semibold text-ink">Penerimaan Barang PO dari Mitra Pemasok</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                    @foreach ($receivableOrders as $order)
                        <div class="bg-ivory rounded-xl border border-[#241A15]/12 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="space-y-0.5 text-xs">
                                <p class="font-mono font-bold text-ink">{{ $order->po_code }} &middot; {{ $order->supplier?->name }}</p>
                                @foreach (($order->items ?? []) as $it)
                                    <p class="text-muted-mono">{{ $it['ingredient_name'] ?? $it['ingredient_sku'] }}: {{ number_format((float) ($it['quantity'] ?? 0), 0, ',', '.') }} {{ $it['unit'] ?? '' }}</p>
                                @endforeach
                                <p class="font-mono text-[11px] text-burgundy">Target: {{ $order->expected_delivery_date?->translatedFormat('d M Y') ?? '-' }}</p>
                            </div>
                            <form x-data="{ busy: false, poCode: @js($order->po_code) }"
                                  x-ref="receivePo{{ $order->id }}"
                                  method="POST"
                                  action="{{ route('manager.inventory.po.receive', $order) }}">
                                @csrf
                                <button type="button"
                                        :disabled="busy"
                                        @click="$dispatch('brise-confirm', {
                                            title: 'Konfirmasi Penerimaan Barang',
                                            message: 'Pastikan barang fisik untuk ' + poCode + ' sudah diterima sesuai jumlah PO. Stok akan bertambah otomatis.',
                                            confirmText: 'Ya, Terima Barang',
                                            variant: 'success',
                                            onConfirm: () => { busy = true; $refs.receivePo{{ $order->id }}.submit(); }
                                        })"
                                        class="min-h-11 px-4 rounded-xl bg-[#065F46] hover:bg-[#044E3A] disabled:opacity-60 text-white text-xs font-semibold shrink-0 transition-colors">
                                    <span x-text="busy ? 'Memproses...' : 'Terima Barang PO dari Mitra'"></span>
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Ingredients Table with Quick Movement Form --}}
        <section class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
            <div class="px-5 py-4 border-b border-[#241A15]/10">
                <h2 class="font-serif text-xl font-semibold text-ink">Stok Bahan Baku &amp; Pencatatan Barang Masuk / Waste</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[#241A15]/10 text-xs sm:text-sm">
                    <thead class="bg-[#FAF7F1] font-mono text-[10px] uppercase tracking-[0.14em] text-muted-mono">
                        <tr>
                            <th class="px-4 py-3 text-left">Bahan Baku &amp; Mitra</th>
                            <th class="px-4 py-3 text-right">Stok Fisik</th>
                            <th class="px-4 py-3 text-right">ROP</th>
                            <th class="px-4 py-3 text-left">Catat Mutasi Fisik</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#241A15]/8">
                        @foreach ($ingredients as $ing)
                            @php $low = (float) $ing->current_stock <= (float) $ing->reorder_point; @endphp
                            <tr class="hover:bg-[#F3ECE0]/60">
                                <td class="px-4 py-3.5">
                                    <p class="font-semibold text-ink">{{ $ing->name }}</p>
                                    <p class="font-mono text-[11px] text-muted-mono">
                                        {{ $ing->sku }} &middot; {{ $ing->preferredSupplier?->name ?? '-' }}
                                        @if ($ing->shelf_life_days) &middot; {{ $ing->shelf_life_days }} hr @endif
                                    </p>
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono font-bold tabular-nums {{ $low ? 'text-[#9F1239]' : 'text-ink' }}">
                                    {{ number_format((float) $ing->current_stock, 0, ',', '.') }} {{ $ing->unit }}
                                </td>
                                <td class="px-4 py-3.5 text-right font-mono tabular-nums text-muted-mono">
                                    {{ number_format((float) $ing->reorder_point, 0, ',', '.') }} {{ $ing->unit }}
                                </td>
                                <td class="px-4 py-3.5">
                                    <form method="POST" action="{{ route('manager.inventory.movements.store', $ing) }}" class="flex flex-wrap items-center gap-2">
                                        @csrf
                                        <select name="movement_type" aria-label="Jenis mutasi {{ $ing->name }}" class="min-h-10 rounded-lg border border-[#241A15]/18 bg-white px-2.5 py-1 text-xs">
                                            <option value="po_receive">Barang Masuk (+)</option>
                                            <option value="waste">Waste / Rusak (-)</option>
                                            <option value="opname_adjustment">Opname Stok (=)</option>
                                        </select>
                                        <input type="number" name="quantity" step="any" min="0" required placeholder="Qty ({{ $ing->unit }})"
                                               class="w-28 min-h-10 rounded-lg border border-[#241A15]/18 bg-white px-2.5 py-1 text-xs font-mono">
                                        <input type="text" name="notes" placeholder="Catatan"
                                               class="w-36 min-h-10 rounded-lg border border-[#241A15]/18 bg-white px-2.5 py-1 text-xs">
                                        <button type="submit" class="min-h-10 px-3 rounded-lg bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold">
                                            Catat
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
@endsection
