@extends('layouts.app')

@section('title', 'Ringkasan Harian Manager')
@section('header', 'Ringkasan Harian Gerai')

@section('content')
<div class="space-y-6">
    {{-- 4 Operational KPI Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <x-stat-card
            label="Omset Hari Ini"
            :value="'Rp '.number_format($todayRevenue, 0, ',', '.')"
            badge="Kasir Hari Ini"
            badgeVariant="neutral">
            <span class="font-mono font-semibold text-ink tabular-nums">{{ $todaySalesCount }}</span> transaksi
            @if ($todayVsYesterdayPct !== null)
                &middot;
                <span class="font-mono font-semibold {{ $todayVsYesterdayPct >= 0 ? 'text-[#065F46]' : 'text-[#9F1239]' }}">
                    {{ $todayVsYesterdayPct >= 0 ? '+' : '' }}{{ $todayVsYesterdayPct }}%
                </span>
                vs kemarin
            @endif
        </x-stat-card>

        <x-stat-card
            label="Data Siap Dianalisa"
            :value="number_format($newSalesSinceLastForecast, 0, ',', '.')"
            unit="transaksi"
            :badge="$newSalesSinceLastForecast > 0 ? 'Siap Analisa' : 'Mutakhir'"
            :badgeVariant="$newSalesSinceLastForecast > 0 ? 'warning' : 'success'">
            Prediksi terakhir:
            <span class="font-mono text-ink">{{ $latestRun?->run_at?->translatedFormat('d M H:i') ?? 'Belum dijalankan' }}</span>
        </x-stat-card>

        <x-stat-card
            label="Bahan Mendekati Batas Pesan"
            :value="$nearRopIngredients->count()"
            unit="bahan"
            :badge="$nearRopIngredients->isNotEmpty() ? 'Perlu Pantau' : 'Aman'"
            :badgeVariant="$nearRopIngredients->isNotEmpty() ? 'danger' : 'success'"
            :valueClass="$nearRopIngredients->isNotEmpty() ? 'text-[#9F1239]' : 'text-[#065F46]'">
            <span class="font-mono font-semibold text-ink tabular-nums">{{ $activeAlertsCount }}</span> peringatan stok aktif 30 hari
        </x-stat-card>

        <x-stat-card
            label="Booking &amp; Okupansi Hari Ini"
            :value="$todayReservations->count()"
            unit="jadwal"
            :badge="($occupancyChart['occupancyPct'] ?? 0).'% terisi'"
            badgeVariant="neutral">
            Pantau check-in di <a href="{{ route('manager.spaces.index') }}" class="font-semibold text-burgundy hover:underline">Ruang &amp; Booking</a>
        </x-stat-card>
    </div>

    {{-- Contextual Action Bar --}}
    <div class="bg-[#FAF7F1] rounded-2xl border border-[#241A15]/12 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="space-y-1">
            <p class="text-xs font-semibold text-burgundy">Siklus Kerja Harian</p>
            <p class="text-sm font-semibold text-ink">
                Impor rekap penjualan mingguan atau bulanan (.xlsx / .csv), lalu perbarui prediksi 30 hari agar peringatan stok bulan depan terkirim otomatis ke Pemilik.
            </p>
        </div>
        <div class="flex flex-wrap gap-2.5 shrink-0">
            <a href="{{ route('manager.sales.index') }}"
               class="min-h-11 inline-flex items-center px-4 rounded-xl border border-[#241A15]/20 bg-ivory hover:bg-sand text-xs font-semibold text-ink transition-colors">
                Impor Penjualan (CSV / XLSX)
            </a>
            <a href="{{ route('manager.forecasts.index') }}"
               class="min-h-11 inline-flex items-center px-5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold transition-colors">
                Buka Prediksi Penjualan &amp; Stok
            </a>
        </div>
    </div>

    {{-- Row 1 Charts: 7-Day Revenue Comparison (8 cols) + Room Occupancy Doughnut (4 cols) --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <x-chart-card
            class="lg:col-span-8"
            title="Minggu Ini Lebih Ramai atau Sepi?"
            subtitle="Perbandingan omset 7 hari terakhir terhadap 7 hari sebelumnya."
            canvasId="mgrRevenue7dChart"
            heightClass="h-64 sm:h-72"
            :empty="! $revenue7dChart['hasData']"
            emptyTitle="Belum ada transaksi dalam 14 hari terakhir."
            emptyDescription="Impor rekap penjualan mingguan atau bulanan (.xlsx / .csv) untuk mulai melihat tren mingguan."
            :summary="$revenue7dChart['summary']" />

        <x-chart-card
            class="lg:col-span-4"
            title="Seberapa Penuh Ruang Hari Ini?"
            subtitle="Proporsi ruang &amp; meja yang memiliki jadwal booking hari ini."
            canvasId="mgrOccupancyChart"
            heightClass="h-64 sm:h-72"
            :empty="! $occupancyChart['hasData']"
            emptyTitle="Belum ada data ruang/meja."
            :summary="$occupancyChart['summary']">
            <x-slot:headerRight>
                <a href="{{ route('manager.spaces.index') }}" class="text-xs font-semibold text-burgundy hover:underline">
                    Kelola Ruang
                </a>
            </x-slot:headerRight>
        </x-chart-card>
    </div>

    {{-- Row 2 Charts: Peak Hours Today + Top 5 Best-Selling Menus + Critical Stock vs ROP --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <x-chart-card
            title="Kapan Jam Paling Sibuk Hari Ini?"
            subtitle="Jumlah transaksi per jam (08:00–22:00) untuk mengatur jadwal staf."
            canvasId="mgrPeakHoursChart"
            heightClass="h-64"
            :empty="! $peakHoursChart['hasData']"
            emptyTitle="Belum ada transaksi hari ini."
            emptyDescription="Distribusi jam sibuk muncul otomatis setelah ada transaksi tercatat hari ini."
            :summary="$peakHoursChart['summary']" />

        <x-chart-card
            title="Menu Apa yang Paling Laris?"
            subtitle="5 menu dengan porsi terjual tertinggi dalam 7 hari terakhir."
            canvasId="mgrTopMenusChart"
            heightClass="h-64"
            :empty="! $topMenusChart['hasData']"
            emptyTitle="Belum ada penjualan 7 hari terakhir."
            emptyDescription="Catat transaksi untuk melihat menu terlaris dan bahan yang cepat terpakai."
            :summary="$topMenusChart['summary']" />

        <x-chart-card
            title="Bahan Mana yang Harus Dipantau?"
            subtitle="Stok saat ini dibanding batas pesan ulang (100% = batas aman)."
            canvasId="mgrCriticalStockChart"
            heightClass="h-64"
            :empty="! $criticalStockChart['hasData']"
            emptyTitle="Semua stok bahan dalam kondisi aman."
            emptyDescription="Tidak ada bahan baku yang berada di dekat batas pesan ulang saat ini."
            :summary="$criticalStockChart['summary']">
            <x-slot:headerRight>
                <a href="{{ route('manager.inventory.index', ['tab' => 'stocks']) }}" class="text-xs font-semibold text-burgundy hover:underline">
                    Lihat Stok
                </a>
            </x-slot:headerRight>
        </x-chart-card>
    </div>

    {{-- Bottom Two-Column Operational Panels --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Jadwal Ruangan Hari Ini --}}
        <x-card class="space-y-4">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-serif text-xl font-semibold text-ink">Jadwal Ruangan Hari Ini</h2>
                    <p class="text-xs text-muted-mono">{{ now()->translatedFormat('l, d M Y') }}</p>
                </div>
                <a href="{{ route('manager.spaces.index') }}" class="text-xs font-semibold text-burgundy hover:underline">
                    Kelola Ruang
                </a>
            </div>

            @if ($todayReservations->isEmpty())
                <x-empty-state
                    title="Belum ada booking ruangan hari ini."
                    description="Booking baru dari halaman pelanggan akan tampil di daftar ini secara langsung." />
            @else
                <div class="divide-y divide-[#241A15]/8">
                    @foreach ($todayReservations as $res)
                        <div class="py-3 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-ink truncate">
                                    {{ $res->customer_name }}
                                    <span class="font-mono text-xs text-muted-mono">({{ $res->party_size }} org)</span>
                                </p>
                                <p class="font-mono text-xs text-muted-mono tabular-nums">
                                    {{ $res->start_time->format('H:i') }}–{{ $res->end_time->format('H:i') }} WIB &middot; {{ $res->table?->code }} ({{ $res->table?->name }})
                                </p>
                            </div>
                            <x-badge :variant="$res->status === 'confirmed' ? 'success' : ($res->status === 'completed' ? 'neutral' : 'warning')" class="shrink-0">
                                {{ match ($res->status) {
                                    'confirmed' => 'Terkonfirmasi',
                                    'awaiting_confirmation' => 'Menunggu Email (10m)',
                                    'completed' => 'Check-In Selesai',
                                    default => ucfirst(str_replace('_', ' ', $res->status)),
                                } }}
                            </x-badge>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-card>

        {{-- Pengiriman Barang dari Pemasok --}}
        <x-card class="space-y-4">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-serif text-xl font-semibold text-ink">Pengiriman PO Pemasok</h2>
                    <p class="text-xs text-muted-mono">Pesanan stok yang siap diterima di gudang gerai.</p>
                </div>
                <a href="{{ route('manager.inventory.index', ['tab' => 'stocks']) }}" class="text-xs font-semibold text-burgundy hover:underline">
                    Terima Barang
                </a>
            </div>

            @if ($incomingOrders->isEmpty())
                <x-empty-state
                    title="Tidak ada pengiriman PO dalam perjalanan."
                    description="Jalankan prediksi 30 hari jika ada bahan baku yang mendekati batas pesan ulang." />
            @else
                <div class="divide-y divide-[#241A15]/8">
                    @foreach ($incomingOrders as $order)
                        <div class="py-3 flex items-start justify-between gap-3" x-data="{ busy: false }">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-bold text-ink">{{ $order->po_code }}</span>
                                    <x-badge :variant="$order->status === 'confirmed_by_supplier' ? 'success' : 'warning'">
                                        {{ $order->status === 'confirmed_by_supplier' ? 'Dikonfirmasi Pemasok' : 'Menunggu Pemasok' }}
                                    </x-badge>
                                </div>
                                <p class="text-xs text-muted-mono mt-1">
                                    {{ $order->supplier?->name }} &middot; Target: {{ $order->expected_delivery_date?->translatedFormat('d M Y') ?? '-' }}
                                </p>
                            </div>
                            <form x-ref="receiveForm{{ $order->id }}"
                                  method="POST"
                                  action="{{ route('manager.inventory.po.receive', $order) }}">
                                @csrf
                                <button type="button"
                                        :disabled="busy"
                                        @click="$dispatch('brise-confirm', {
                                            title: 'Konfirmasi Penerimaan Barang',
                                            message: 'Pastikan barang fisik untuk ' + @js($order->po_code) + ' dari ' + @js($order->supplier?->name ?? 'pemasok') + ' sudah sesuai. Stok gudang akan bertambah otomatis.',
                                            confirmText: 'Ya, Terima Barang',
                                            variant: 'success',
                                            onConfirm: () => { busy = true; $refs.receiveForm{{ $order->id }}.submit(); }
                                        })"
                                        class="min-h-11 px-3.5 rounded-xl bg-[#065F46] hover:bg-[#044E3A] disabled:opacity-60 text-white text-xs font-semibold shrink-0 transition-colors">
                                    <span x-text="busy ? 'Memproses...' : 'Terima Barang'"></span>
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-card>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    if (!window.briseChart) return;
    window.briseChart.lineComparison('mgrRevenue7dChart', @json($revenue7dChart));
    window.briseChart.doughnut('mgrOccupancyChart', @json($occupancyChart), { unit: 'ruang' });
    window.briseChart.peakHoursBar('mgrPeakHoursChart', @json($peakHoursChart));
    window.briseChart.topMenusBar('mgrTopMenusChart', @json($topMenusChart));
    window.briseChart.bulletRop('mgrCriticalStockChart', @json($criticalStockChart));
});
</script>
@endpush
