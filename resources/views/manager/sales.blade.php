@extends('layouts.app')

@section('title', 'Input & Impor Penjualan Ril')
@section('header', 'Input & Impor Data Penjualan Ril')

@section('content')
<div class="space-y-6" x-data="{ mode: '{{ request('tab', 'pos') === 'csv' || ! empty($csvPreview) ? 'csv' : 'pos' }}' }">
    {{-- Contextual N-HiTS Banner after recording sales --}}
    @if ($newSalesSinceForecast > 0)
        <div class="bg-[#FAF7F1] rounded-2xl border border-[#241A15]/14 p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-0.5">
                <p class="font-mono text-[10px] uppercase tracking-[0.14em] text-burgundy font-semibold">Data Penjualan Baru Tercatat</p>
                <p class="text-sm text-ink">
                    Terdapat <strong class="font-mono tabular-nums">{{ number_format($newSalesSinceForecast, 0, ',', '.') }}</strong> transaksi baru sejak prediksi terakhir. Jalankan analisa N-HiTS 30 hari agar proyeksi stok bulan depan tetap akurat.
                </p>
            </div>
            <a href="{{ route('manager.forecasts.index') }}"
               class="min-h-11 inline-flex items-center justify-center px-5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold shrink-0">
                Jalankan Analisa N-HiTS 30 Hari
            </a>
        </div>
    @endif

    {{-- Automatic BOM Deduction Feedback --}}
    @if (! empty($bomSummary))
        <div class="bg-[#ECFDF5] rounded-2xl border border-[#A7F3D0] p-4 sm:p-5 space-y-2.5">
            <p class="font-mono text-[10px] uppercase tracking-[0.14em] font-semibold text-[#065F46]">
                Ringkasan Pemotongan Stok BOM Otomatis
            </p>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5 text-xs">
                @foreach ($bomSummary as $b)
                    <div class="bg-ivory rounded-xl p-3 border border-[#A7F3D0]">
                        <p class="font-semibold text-ink">{{ $b['name'] }}</p>
                        <p class="font-mono text-[#9F1239] mt-0.5 tabular-nums">-{{ number_format((float) $b['deducted'], 1, ',', '.') }} {{ $b['unit'] }}</p>
                        <p class="font-mono text-[11px] text-muted-mono tabular-nums">Sisa: {{ number_format((float) $b['stock_after'], 1, ',', '.') }} {{ $b['unit'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Top Grid: Daily Summary + Multi-Item POS / CSV Batch Tabs --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <div class="lg:col-span-4 bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs space-y-4">
            <div>
                <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">Omset Tercatat Hari Ini</p>
                <p class="mt-2 font-mono text-3xl font-bold text-ink tabular-nums">
                    Rp {{ number_format($todayTotal, 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-muted-mono">
                    <span class="font-mono font-semibold text-ink tabular-nums">{{ $todayCount }}</span> baris struk tercatat &middot; BOM terpotong otomatis
                </p>
            </div>
            <div class="pt-3 border-t border-[#241A15]/10 text-xs text-muted-mono space-y-1">
                <p class="font-semibold text-ink">Format Kolom Impor CSV Kasir:</p>
                <p class="font-mono text-[11px] bg-[#FAF7F1] p-2.5 rounded-lg border border-[#241A15]/10 break-all">
                    menu_sku,quantity,discount_idr,payment_method,sold_at
                </p>
            </div>
        </div>

        <div class="lg:col-span-8 bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs space-y-5">
            <div class="flex flex-wrap items-center gap-2 border-b border-[#241A15]/10 pb-3" role="tablist">
                <button type="button" role="tab" :aria-selected="mode === 'pos'" @click="mode = 'pos'"
                        :class="mode === 'pos' ? 'bg-burgundy text-[#FAF7F1]' : 'bg-sand/70 text-ink hover:bg-sand'"
                        class="min-h-11 px-4 rounded-xl text-xs font-semibold transition-colors">
                    Input Transaksi Kasir (Multi-Item)
                </button>
                <button type="button" role="tab" :aria-selected="mode === 'csv'" @click="mode = 'csv'"
                        :class="mode === 'csv' ? 'bg-burgundy text-[#FAF7F1]' : 'bg-sand/70 text-ink hover:bg-sand'"
                        class="min-h-11 px-4 rounded-xl text-xs font-semibold transition-colors">
                    Impor Batch CSV Harian
                </button>
            </div>

            {{-- Tab 1: Multi-Item POS Entry --}}
            <form x-show="mode === 'pos'"
                  method="POST"
                  action="{{ route('manager.sales.store') }}"
                  class="space-y-4"
                  x-data="{
                      rows: [{ menu_item_id: '{{ $menuItems->first()?->id }}', quantity: 1, discount_idr: 0 }],
                      addRow() { this.rows.push({ menu_item_id: '{{ $menuItems->first()?->id }}', quantity: 1, discount_idr: 0 }); },
                      removeRow(i) { if (this.rows.length > 1) this.rows.splice(i, 1); }
                  }">
                @csrf

                <div class="space-y-3">
                    <template x-for="(row, idx) in rows" :key="idx">
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end bg-[#FAF7F1] p-3 rounded-xl border border-[#241A15]/10">
                            <div class="sm:col-span-6">
                                <label :for="'menu_' + idx" class="block text-xs font-semibold text-ink mb-1">Menu</label>
                                <select :id="'menu_' + idx" :name="'items[' + idx + '][menu_item_id]'" x-model="row.menu_item_id" required
                                        class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs text-ink">
                                    @foreach ($menuItems as $item)
                                        <option value="{{ $item->id }}">
                                            [{{ $item->sku }}] {{ $item->name }} : Rp {{ number_format($item->price_idr, 0, ',', '.') }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="sm:col-span-2">
                                <label :for="'qty_' + idx" class="block text-xs font-semibold text-ink mb-1">Qty</label>
                                <input :id="'qty_' + idx" type="number" :name="'items[' + idx + '][quantity]'" x-model.number="row.quantity" min="1" max="500" required
                                       class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs font-mono text-ink">
                            </div>
                            <div class="sm:col-span-3">
                                <label :for="'disc_' + idx" class="block text-xs font-semibold text-ink mb-1">Diskon (Rp)</label>
                                <input :id="'disc_' + idx" type="number" :name="'items[' + idx + '][discount_idr]'" x-model.number="row.discount_idr" min="0"
                                       class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs font-mono text-ink">
                            </div>
                            <div class="sm:col-span-1 flex justify-end">
                                <button type="button" @click="removeRow(idx)" x-show="rows.length > 1"
                                        aria-label="Hapus baris menu"
                                        class="min-h-11 px-2.5 rounded-xl text-xs font-semibold text-[#9F1239] hover:bg-[#FFF1F2]">
                                    Hapus
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end pt-1">
                    <div>
                        <label for="payment_method" class="block text-xs font-semibold text-ink mb-1">Metode Pembayaran</label>
                        <select id="payment_method" name="payment_method" required
                                class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs text-ink">
                            <option value="qris">QRIS</option>
                            <option value="cash">Tunai</option>
                            <option value="debit">Debit</option>
                            <option value="transfer">Transfer Bank</option>
                        </select>
                    </div>
                    <div>
                        <label for="sold_at" class="block text-xs font-semibold text-ink mb-1">Waktu Transaksi (Opsional)</label>
                        <input id="sold_at" type="datetime-local" name="sold_at"
                               class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs text-ink">
                    </div>
                    <div class="flex gap-2">
                        <button type="button" @click="addRow()"
                                class="min-h-11 px-3.5 rounded-xl border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-xs font-semibold text-ink shrink-0">
                            + Item
                        </button>
                        <button type="submit"
                                class="flex-1 min-h-11 px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold">
                            Simpan Transaksi
                        </button>
                    </div>
                </div>
            </form>

            {{-- Tab 2: CSV Batch Import with Validation Preview --}}
            <div x-show="mode === 'csv'" x-cloak class="space-y-4">
                <form method="POST" action="{{ route('manager.sales.csv-preview') }}" enctype="multipart/form-data"
                      class="rounded-2xl border-2 border-dashed border-[#241A15]/20 bg-[#FAF7F1] p-6 text-center space-y-3">
                    @csrf
                    <label for="csv_file" class="block text-sm font-semibold text-ink">
                        Unggah Berkas Rekap Penjualan Harian (.csv)
                    </label>
                    <p class="text-xs text-muted-mono">
                        Sistem akan memvalidasi setiap kode SKU menu terlebih dahulu sebelum menyimpan ke Supabase dan memotong stok BOM.
                    </p>
                    <input id="csv_file" type="file" name="csv_file" accept=".csv,.txt,text/csv,text/plain" required
                           class="mx-auto block text-xs text-muted-mono file:mr-3 file:min-h-11 file:px-4 file:rounded-xl file:border file:border-[#241A15]/20 file:bg-ivory file:text-ink file:font-semibold">
                    <button type="submit"
                            class="min-h-11 px-5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold">
                        Validasi &amp; Pratinjau CSV
                    </button>
                </form>

                @if (! empty($csvPreview))
                    <div class="rounded-xl border border-[#241A15]/14 bg-[#FAF7F1] p-4 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-xs font-semibold text-ink">
                                Hasil Validasi: <span class="font-mono text-[#065F46]">{{ count($csvPreview['valid_rows']) }} valid</span>
                                &middot; <span class="font-mono text-[#9F1239]">{{ count($csvPreview['error_rows']) }} error</span>
                                &middot; Estimasi Total: <span class="font-mono text-burgundy">Rp {{ number_format($csvPreview['total_estimated_idr'], 0, ',', '.') }}</span>
                            </p>
                            <div class="flex gap-2">
                                <form method="POST" action="{{ route('manager.sales.csv-clear') }}">
                                    @csrf
                                    <button type="submit" class="min-h-9 px-3 rounded-lg border border-[#241A15]/20 bg-ivory text-xs font-semibold text-ink">
                                        Batalkan
                                    </button>
                                </form>
                                @if (! empty($csvPreview['valid_rows']))
                                    <form method="POST" action="{{ route('manager.sales.csv-import') }}">
                                        @csrf
                                        <button type="submit" class="min-h-9 px-4 rounded-lg bg-[#065F46] hover:bg-emerald-900 text-white text-xs font-semibold">
                                            Simpan {{ count($csvPreview['valid_rows']) }} Transaksi Valid
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>

                        @if (! empty($csvPreview['error_rows']))
                            <div class="rounded-lg bg-[#FFF1F2] border border-[#FECDD3] p-3 text-xs text-[#9F1239] space-y-1">
                                <p class="font-semibold">Baris gagal validasi (tidak akan diimpor):</p>
                                @foreach (array_slice($csvPreview['error_rows'], 0, 5) as $err)
                                    <p class="font-mono">Baris {{ $err['line'] }} ({{ $err['sku'] ?: '-' }}): {{ implode('; ', $err['errors']) }}</p>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Sales Transactions Table --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-[#241A15]/10 flex items-center justify-between">
            <h2 class="font-serif text-xl font-semibold text-ink">Riwayat Transaksi Penjualan</h2>
            <span class="font-mono text-xs text-muted-mono tabular-nums">{{ number_format($transactions->total(), 0, ',', '.') }} total baris</span>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-[#241A15]/10 text-sm">
                <thead class="bg-[#FAF7F1] font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">
                    <tr>
                        <th class="px-5 py-3 text-left">Kode &amp; Waktu</th>
                        <th class="px-5 py-3 text-left">Menu</th>
                        <th class="px-5 py-3 text-right">Qty</th>
                        <th class="px-5 py-3 text-right">Total (IDR)</th>
                        <th class="px-5 py-3 text-left">Metode</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#241A15]/8 bg-ivory">
                    @forelse ($transactions as $tx)
                        <tr class="hover:bg-[#F3ECE0]/60 transition-colors">
                            <td class="px-5 py-3">
                                <p class="font-mono text-xs font-semibold text-ink">{{ $tx->transaction_code }}</p>
                                <p class="font-mono text-[11px] text-muted-mono tabular-nums">{{ $tx->sold_at?->translatedFormat('d M Y H:i') }}</p>
                            </td>
                            <td class="px-5 py-3">
                                <p class="font-medium text-ink">{{ $tx->menuItem?->name }}</p>
                                <p class="font-mono text-[11px] text-muted-mono">{{ $tx->menuItem?->sku }}</p>
                            </td>
                            <td class="px-5 py-3 text-right font-mono tabular-nums text-ink">{{ $tx->quantity }}</td>
                            <td class="px-5 py-3 text-right font-mono font-bold tabular-nums text-ink">
                                Rp {{ number_format($tx->total_idr, 0, ',', '.') }}
                            </td>
                            <td class="px-5 py-3 uppercase font-mono text-xs font-semibold text-muted-mono">{{ $tx->payment_method }}</td>
                            <td class="px-5 py-3 text-right">
                                <form method="POST" action="{{ route('manager.sales.destroy', $tx) }}" onsubmit="return confirm('Hapus catatan transaksi ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs font-semibold text-[#9F1239] hover:underline">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-8 text-center text-sm text-muted-mono">
                                Belum ada data penjualan tercatat. Mulai input transaksi kasir atau impor CSV di atas.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($transactions->hasPages())
            <div class="p-4 border-t border-[#241A15]/10">
                {{ $transactions->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
