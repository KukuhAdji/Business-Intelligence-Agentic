@extends('layouts.app')

@section('title', 'Impor Penjualan (CSV / XLSX)')
@section('header', 'Impor Rekap Penjualan (CSV / XLSX)')

@section('content')
@php
    $defaultPeriod = old('period_type', $importPreview['period_type'] ?? 'weekly');
    $validRowsCount = ! empty($importPreview['valid_rows']) ? count($importPreview['valid_rows']) : 0;
    $duplicateCount = (int) ($importPreview['duplicate_count'] ?? 0);
    $newImportableCount = max(0, $validRowsCount - $duplicateCount);
@endphp

<div class="space-y-6" x-data="{ period: '{{ $defaultPeriod }}', uploading: false, importing: false }">
    {{-- Contextual N-HiTS Banner after importing sales --}}
    @if ($newSalesSinceForecast > 0)
        <div class="bg-[#FAF7F1] rounded-2xl border border-[#241A15]/14 p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-0.5">
                <p class="font-mono text-[10px] uppercase tracking-[0.14em] text-burgundy font-semibold">Data Penjualan Baru Tercatat</p>
                <p class="text-sm text-ink">
                    Terdapat <strong class="font-mono tabular-nums">{{ number_format($newSalesSinceForecast, 0, ',', '.') }}</strong> transaksi baru sejak prediksi terakhir. Jalankan prediksi N-HiTS 30 hari agar peringatan stok bulan depan tetap akurat.
                </p>
            </div>
            <a href="{{ route('manager.forecasts.index') }}"
               class="min-h-11 inline-flex items-center justify-center px-5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold shrink-0 transition-colors">
                Perbarui Prediksi 30 Hari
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

    {{-- Top Grid: Period Revenue Summary & Template Guide (4 cols) + Weekly/Monthly CSV/XLSX Importer (8 cols) --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <aside class="lg:col-span-4 bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs space-y-5">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-4">
                <div>
                    <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">Omset 7 Hari Terakhir</p>
                    <p class="mt-1.5 font-mono text-2xl font-bold text-ink tabular-nums">
                        Rp {{ number_format($weekTotal, 0, ',', '.') }}
                    </p>
                    <p class="mt-0.5 text-xs text-muted-mono">
                        <span class="font-mono font-semibold text-ink tabular-nums">{{ number_format($weekCount, 0, ',', '.') }}</span> baris transaksi tercatat
                    </p>
                </div>

                <div class="pt-3 sm:pt-0 lg:pt-3 border-t sm:border-t-0 lg:border-t border-[#241A15]/10">
                    <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">Omset 30 Hari Terakhir</p>
                    <p class="mt-1.5 font-mono text-xl font-bold text-burgundy tabular-nums">
                        Rp {{ number_format($monthTotal, 0, ',', '.') }}
                    </p>
                    <p class="mt-0.5 text-xs text-muted-mono">
                        <span class="font-mono font-semibold text-ink tabular-nums">{{ number_format($monthCount, 0, ',', '.') }}</span> baris transaksi tercatat
                    </p>
                </div>
            </div>

            <div class="pt-4 border-t border-[#241A15]/10 space-y-2.5 text-xs">
                <p class="font-semibold text-ink">Syarat Format Agar Akurat untuk N-HiTS:</p>
                <p class="text-muted-mono leading-relaxed">
                    Berkas rekap mingguan atau bulanan wajib menyimpan <strong class="text-ink">tanggal harian (<span class="font-mono">sold_at</span>)</strong> pada setiap baris (bukan 1 baris total gabungan) agar model N-HiTS membaca pola hari kerja, akhir pekan, dan tanggal gajian secara tepat.
                </p>
                <p class="font-mono text-[11px] bg-[#FAF7F1] p-2.5 rounded-lg border border-[#241A15]/10 break-all text-ink">
                    sold_at,menu_sku,quantity,discount_idr,payment_method
                </p>
            </div>

            <div class="pt-4 border-t border-[#241A15]/10 space-y-2">
                <p class="text-xs font-semibold text-ink">
                    Unduh Template Contoh (<span x-text="period === 'monthly' ? 'Bulanan 30 Hari' : 'Mingguan 7 Hari'"></span>)
                </p>
                <div class="grid grid-cols-2 gap-2">
                    <a :href="'{{ route('manager.sales.template', ['format' => 'xlsx']) }}?period=' + period"
                       class="min-h-11 inline-flex items-center justify-center px-3 rounded-xl bg-[#241A15] hover:bg-[#3a2c24] text-[#FAF7F1] text-xs font-semibold transition-colors">
                        Template .XLSX
                    </a>
                    <a :href="'{{ route('manager.sales.template', ['format' => 'csv']) }}?period=' + period"
                       class="min-h-11 inline-flex items-center justify-center px-3 rounded-xl border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-ink text-xs font-semibold transition-colors">
                        Template .CSV
                    </a>
                </div>
            </div>
        </aside>

        <section class="lg:col-span-8 bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs space-y-5">
            <div class="space-y-1">
                <h2 class="font-serif text-2xl font-semibold text-ink">Impor Rekap Penjualan POS (.xlsx / .csv)</h2>
                <p class="text-xs text-muted-mono">
                    Pilih periode rekap ekspor dari sistem kasir Anda, lalu unggah berkas Excel (.xlsx) atau CSV untuk divalidasi SKU, sebaran tanggal N-HiTS, dan duplikat sebelum disimpan.
                </p>
            </div>

            <form method="POST"
                  action="{{ route('manager.sales.csv-preview') }}"
                  enctype="multipart/form-data"
                  @submit="uploading = true"
                  class="space-y-5">
                @csrf

                {{-- Weekly vs Monthly Period Selector --}}
                <fieldset class="space-y-2">
                    <legend class="text-xs font-semibold text-ink">Pilih Periode Rekap Penjualan</legend>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label for="period_weekly"
                               :class="period === 'weekly' ? 'border-burgundy bg-[#EFE7D8]/70' : 'border-[#241A15]/15 bg-[#FAF7F1] hover:bg-sand/50'"
                               class="min-h-11 flex items-start gap-3 rounded-xl border p-3.5 cursor-pointer transition-colors">
                            <input id="period_weekly"
                                   type="radio"
                                   name="period_type"
                                   value="weekly"
                                   x-model="period"
                                   class="mt-0.5 h-4 w-4 accent-[#6B1D23] cursor-pointer">
                            <span class="space-y-0.5">
                                <span class="block text-sm font-semibold text-ink">Rekap Mingguan (7 Hari)</span>
                                <span class="block text-xs text-muted-mono">Disarankan agar stok bahan segar (susu, buah, es) dan prediksi N-HiTS selalu mutakhir.</span>
                            </span>
                        </label>

                        <label for="period_monthly"
                               :class="period === 'monthly' ? 'border-burgundy bg-[#EFE7D8]/70' : 'border-[#241A15]/15 bg-[#FAF7F1] hover:bg-sand/50'"
                               class="min-h-11 flex items-start gap-3 rounded-xl border p-3.5 cursor-pointer transition-colors">
                            <input id="period_monthly"
                                   type="radio"
                                   name="period_type"
                                   value="monthly"
                                   x-model="period"
                                   class="mt-0.5 h-4 w-4 accent-[#6B1D23] cursor-pointer">
                            <span class="space-y-0.5">
                                <span class="block text-sm font-semibold text-ink">Rekap Bulanan (28-31 Hari)</span>
                                <span class="block text-xs text-muted-mono">Cocok untuk ekspor rekap akhir bulan atau pengisian data historis sekaligus.</span>
                            </span>
                        </label>
                    </div>
                </fieldset>

                {{-- File Dropzone --}}
                <div class="rounded-2xl border-2 border-dashed border-[#241A15]/20 bg-[#FAF7F1] p-6 text-center space-y-3">
                    <label for="sales_file" class="block text-sm font-semibold text-ink cursor-pointer">
                        Unggah Berkas Rekap <span x-text="period === 'monthly' ? 'Bulanan' : 'Mingguan'"></span> (.xlsx atau .csv)
                    </label>
                    <p class="text-xs text-muted-mono max-w-lg mx-auto">
                        Mendukung file Microsoft Excel (.xlsx) dan CSV pemisah koma atau titik koma (maksimal 10 MB, hingga 10.000 baris).
                    </p>
                    <input id="sales_file"
                           type="file"
                           name="sales_file"
                           accept=".xlsx,.csv,.txt,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                           required
                           class="mx-auto block max-w-full text-xs text-muted-mono file:mr-3 file:min-h-11 file:px-4 file:rounded-xl file:border file:border-[#241A15]/20 file:bg-ivory file:text-ink file:font-semibold file:cursor-pointer">
                    <div class="pt-1">
                        <button type="submit"
                                :disabled="uploading"
                                class="min-h-11 px-6 rounded-xl bg-burgundy hover:bg-burgundy-dark disabled:opacity-60 text-[#FAF7F1] text-xs font-semibold transition-colors">
                            <span x-text="uploading ? 'Memvalidasi Berkas & Pola Tanggal N-HiTS...' : 'Validasi & Pratinjau Berkas'"></span>
                        </button>
                    </div>
                </div>
            </form>

            {{-- Validation Preview Panel --}}
            @if (! empty($importPreview))
                <div class="rounded-2xl border border-[#241A15]/14 bg-[#FAF7F1] p-4 sm:p-5 space-y-4">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-[#241A15]/10 pb-3">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="px-2.5 py-0.5 rounded-full bg-sand text-ink font-mono text-[11px] font-bold">
                                    {{ $importPreview['file_format'] ?? 'CSV' }}
                                </span>
                                <span class="px-2.5 py-0.5 rounded-full bg-[#241A15] text-[#FAF7F1] text-[11px] font-semibold">
                                    Periode {{ $importPreview['period_label'] ?? 'Mingguan' }}
                                </span>
                                @if (! empty($importPreview['nhits_ready']))
                                    <span class="px-2.5 py-0.5 rounded-full bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] text-[11px] font-semibold">
                                        Siap untuk N-HiTS ({{ $importPreview['unique_days_count'] }} hari unik)
                                    </span>
                                @endif
                            </div>
                            <p class="text-xs font-semibold text-ink break-all">
                                {{ $importPreview['file_name'] ?? 'Berkas unggahan' }}
                                @if (! empty($importPreview['date_min']))
                                    &middot; Rentang: <span class="font-mono">{{ $importPreview['date_min'] }}</span> s/d <span class="font-mono">{{ $importPreview['date_max'] }}</span>
                                @endif
                            </p>
                        </div>

                        <p class="font-mono text-sm font-bold text-burgundy tabular-nums">
                            Rp {{ number_format((int) ($importPreview['total_estimated_idr'] ?? 0), 0, ',', '.') }}
                        </p>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-xs">
                        <div class="rounded-xl bg-ivory border border-[#241A15]/10 p-3">
                            <p class="text-muted-mono">Baris Valid</p>
                            <p class="font-mono text-base font-bold text-[#065F46] mt-0.5 tabular-nums">{{ $validRowsCount }}</p>
                        </div>
                        <div class="rounded-xl bg-ivory border border-[#241A15]/10 p-3">
                            <p class="text-muted-mono">Baris Error</p>
                            <p class="font-mono text-base font-bold {{ ! empty($importPreview['error_rows']) ? 'text-[#9F1239]' : 'text-ink' }} mt-0.5 tabular-nums">{{ count($importPreview['error_rows'] ?? []) }}</p>
                        </div>
                        <div class="rounded-xl bg-ivory border border-[#241A15]/10 p-3">
                            <p class="text-muted-mono">Hari Harian Unik</p>
                            <p class="font-mono text-base font-bold text-ink mt-0.5 tabular-nums">{{ (int) ($importPreview['unique_days_count'] ?? 0) }} hr</p>
                        </div>
                        <div class="rounded-xl bg-ivory border border-[#241A15]/10 p-3">
                            <p class="text-muted-mono">Terdeteksi Duplikat</p>
                            <p class="font-mono text-base font-bold {{ $duplicateCount > 0 ? 'text-[#92400E]' : 'text-ink' }} mt-0.5 tabular-nums">{{ $duplicateCount }}</p>
                        </div>
                    </div>

                    {{-- N-HiTS & Duplicate Warnings --}}
                    @if (! empty($importPreview['nhits_warnings']))
                        <div class="rounded-xl bg-[#FFFBEB] border border-[#FDE68A] p-3.5 text-xs text-[#92400E] space-y-1.5">
                            <p class="font-semibold">Catatan Validasi Periode &amp; N-HiTS:</p>
                            <ul class="list-disc list-inside space-y-1">
                                @foreach ($importPreview['nhits_warnings'] as $warn)
                                    <li>{{ $warn }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- Daily Breakdown Preview --}}
                    @if (! empty($importPreview['daily_breakdown']))
                        <details class="rounded-xl border border-[#241A15]/10 bg-ivory p-3.5 text-xs">
                            <summary class="cursor-pointer font-semibold text-ink select-none py-1">
                                Lihat rincian sebaran harian ({{ count($importPreview['daily_breakdown']) }} tanggal)
                            </summary>
                            <div class="mt-3 overflow-x-auto max-h-56 overflow-y-auto border-t border-[#241A15]/10 pt-2">
                                <table class="min-w-full text-xs">
                                    <thead class="font-mono text-[10px] uppercase text-muted-mono">
                                        <tr>
                                            <th class="py-1.5 pr-3 text-left">Tanggal</th>
                                            <th class="py-1.5 px-3 text-right">Baris</th>
                                            <th class="py-1.5 px-3 text-right">Total Porsi</th>
                                            <th class="py-1.5 pl-3 text-right">Estimasi Omset</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-[#241A15]/8">
                                        @foreach ($importPreview['daily_breakdown'] as $dayRow)
                                            <tr>
                                                <td class="py-1.5 pr-3 font-mono text-ink">{{ $dayRow['date'] }}</td>
                                                <td class="py-1.5 px-3 text-right font-mono tabular-nums">{{ $dayRow['rows'] }}</td>
                                                <td class="py-1.5 px-3 text-right font-mono tabular-nums">{{ number_format((int) $dayRow['qty'], 0, ',', '.') }}</td>
                                                <td class="py-1.5 pl-3 text-right font-mono font-semibold tabular-nums text-ink">Rp {{ number_format((int) $dayRow['total_idr'], 0, ',', '.') }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @endif

                    {{-- Validation Error Rows --}}
                    @if (! empty($importPreview['error_rows']))
                        <div class="rounded-xl bg-[#FFF1F2] border border-[#FECDD3] p-3.5 text-xs text-[#9F1239] space-y-1">
                            <p class="font-semibold">Baris gagal validasi (tidak akan diimpor):</p>
                            @foreach (array_slice($importPreview['error_rows'], 0, 8) as $err)
                                <p class="font-mono">Baris {{ $err['line'] }} ({{ $err['sku'] ?: '-' }}): {{ implode('; ', $err['errors']) }}</p>
                            @endforeach
                            @if (count($importPreview['error_rows']) > 8)
                                <p class="text-[11px]">Dan {{ count($importPreview['error_rows']) - 8 }} baris error lainnya.</p>
                            @endif
                        </div>
                    @endif

                    {{-- Commit / Cancel Actions --}}
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-2 border-t border-[#241A15]/10">
                        <form method="POST" action="{{ route('manager.sales.csv-clear') }}">
                            @csrf
                            <button type="submit"
                                    class="min-h-11 px-4 rounded-xl border border-[#241A15]/20 bg-ivory hover:bg-sand text-xs font-semibold text-ink transition-colors">
                                Batalkan Pratinjau
                            </button>
                        </form>

                        @if ($validRowsCount > 0)
                            <form method="POST"
                                  action="{{ route('manager.sales.csv-import') }}"
                                  @submit="importing = true"
                                  class="flex flex-col sm:flex-row sm:items-center gap-3">
                                @csrf
                                @if ($duplicateCount > 0)
                                    <label for="skip_duplicates" class="inline-flex items-center gap-2 text-xs text-ink cursor-pointer">
                                        <input id="skip_duplicates"
                                               type="checkbox"
                                               name="skip_duplicates"
                                               value="1"
                                               checked
                                               class="h-4 w-4 accent-[#065F46] cursor-pointer">
                                        <span>Lewati {{ $duplicateCount }} baris duplikat</span>
                                    </label>
                                @else
                                    <input type="hidden" name="skip_duplicates" value="1">
                                @endif
                                <button type="submit"
                                        :disabled="importing"
                                        class="min-h-11 px-5 rounded-xl bg-[#065F46] hover:bg-[#044E3A] disabled:opacity-60 text-[#FAF7F1] text-xs font-semibold transition-colors">
                                    <span x-text="importing ? 'Menyimpan & Memotong BOM...' : 'Simpan {{ $duplicateCount > 0 ? $newImportableCount : $validRowsCount }} Transaksi ke Supabase'"></span>
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif
        </section>
    </div>

    {{-- Sales Transactions Table --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-[#241A15]/10 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="font-serif text-xl font-semibold text-ink">Riwayat Transaksi Penjualan</h2>
                <p class="text-xs text-muted-mono">Data ini menjadi sumber deret waktu harian untuk model peramalan N-HiTS 30 hari.</p>
            </div>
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
                                <p class="font-mono text-[11px] text-muted-mono tabular-nums">{{ $tx->sold_at?->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y H:i') }} WIB</p>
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
                                <form x-ref="delTx{{ $tx->id }}" method="POST" action="{{ route('manager.sales.destroy', $tx) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="button"
                                            @click="$dispatch('brise-confirm', {
                                                title: 'Hapus Catatan Transaksi',
                                                message: 'Hapus transaksi ' + @js($tx->transaction_code) + ' (' + @js($tx->menuItem?->name ?? 'Menu') + ') dari riwayat penjualan?',
                                                confirmText: 'Ya, Hapus',
                                                variant: 'danger',
                                                onConfirm: () => $refs.delTx{{ $tx->id }}.submit()
                                            })"
                                            class="min-h-11 px-3 rounded-lg text-xs font-semibold text-[#9F1239] hover:bg-[#FFF1F2] transition-colors">
                                        Hapus
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-8 text-center text-sm text-muted-mono">
                                Belum ada data penjualan tercatat. Unduh template lalu unggah rekap penjualan mingguan atau bulanan (.xlsx / .csv) di atas.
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
