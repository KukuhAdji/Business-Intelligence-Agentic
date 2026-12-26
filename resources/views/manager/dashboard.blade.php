@extends('layouts.app')

@section('title', 'Ringkasan Operasional Manager')
@section('header', 'Ringkasan Operasional Harian Gerai')

@section('content')
<div class="space-y-6">
    {{-- 4 KPI Metric Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
            <div class="flex items-center justify-between gap-2">
                <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">Omset Hari Ini</p>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-sand text-ink">POS Ril</span>
            </div>
            <p class="mt-2 font-mono text-2xl sm:text-3xl font-bold text-ink tabular-nums">
                Rp {{ number_format($todayRevenue, 0, ',', '.') }}
            </p>
            <p class="mt-1.5 text-xs text-muted-mono">
                <span class="font-mono font-semibold text-ink tabular-nums">{{ $todaySalesCount }}</span> transaksi tercatat hari ini
            </p>
        </div>

        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
            <div class="flex items-center justify-between gap-2">
                <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">Transaksi Baru Pasca N-HiTS</p>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $newSalesSinceLastForecast > 0 ? 'bg-[#FFFBEB] text-[#92400E] border border-[#FDE68A]' : 'bg-[#ECFDF5] text-[#065F46] border border-[#A7F3D0]' }}">
                    {{ $newSalesSinceLastForecast > 0 ? 'Siap Analisa' : 'Mutakhir' }}
                </span>
            </div>
            <p class="mt-2 font-mono text-2xl sm:text-3xl font-bold text-ink tabular-nums">
                {{ number_format($newSalesSinceLastForecast, 0, ',', '.') }}
            </p>
            <p class="mt-1.5 text-xs text-muted-mono">
                Run terakhir: <span class="font-mono text-ink">{{ $latestRun?->run_at?->translatedFormat('d M H:i') ?? 'Belum dijalankan' }}</span>
            </p>
        </div>

        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
            <div class="flex items-center justify-between gap-2">
                <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">Bahan Mendekati ROP</p>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $nearRopIngredients->isNotEmpty() ? 'bg-[#FFF1F2] text-[#9F1239] border border-[#FECDD3]' : 'bg-[#ECFDF5] text-[#065F46] border border-[#A7F3D0]' }}">
                    {{ $nearRopIngredients->isNotEmpty() ? 'Perlu Pantau' : 'Aman' }}
                </span>
            </div>
            <p class="mt-2 font-mono text-2xl sm:text-3xl font-bold tabular-nums {{ $nearRopIngredients->isNotEmpty() ? 'text-[#9F1239]' : 'text-[#065F46]' }}">
                {{ $nearRopIngredients->count() }} <span class="text-sm font-normal text-muted-mono">bahan</span>
            </p>
            <p class="mt-1.5 text-xs text-muted-mono">
                <span class="font-mono font-semibold text-ink tabular-nums">{{ $activeAlertsCount }}</span> peringatan aktif 30 hari
            </p>
        </div>

        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
            <div class="flex items-center justify-between gap-2">
                <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">Booking &amp; Acara Hari Ini</p>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-sand text-ink">Ruang</span>
            </div>
            <p class="mt-2 font-mono text-2xl sm:text-3xl font-bold text-ink tabular-nums">
                {{ $todayReservations->count() }} <span class="text-sm font-normal text-muted-mono">jadwal</span>
            </p>
            <p class="mt-1.5 text-xs text-muted-mono">
                Pantau check-in di Operasional Ruang
            </p>
        </div>
    </div>

    {{-- Contextual N-HiTS Callout --}}
    <div class="bg-[#FAF7F1] rounded-2xl border border-[#241A15]/12 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="space-y-1">
            <p class="font-mono text-[10px] uppercase tracking-[0.14em] text-burgundy font-semibold">Siklus Kerja Manager</p>
            <p class="text-sm font-semibold text-ink">
                Catat transaksi harian lalu jalankan analisa N-HiTS 30 hari untuk memicu peringatan stok bulan berikutnya ke Pemilik.
            </p>
        </div>
        <div class="flex flex-wrap gap-2.5 shrink-0">
            <a href="{{ route('manager.sales.index') }}"
               class="min-h-11 inline-flex items-center px-4 rounded-xl border border-[#241A15]/20 bg-ivory hover:bg-sand text-xs font-semibold text-ink">
                Catat Penjualan / Impor CSV
            </a>
            <a href="{{ route('manager.forecasts.index') }}"
               class="min-h-11 inline-flex items-center px-5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold">
                Buka Analisa N-HiTS 30 Hari
            </a>
        </div>
    </div>

    {{-- Bottom Two-Column Operational Panels --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Jadwal Ruangan Hari Ini --}}
        <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs space-y-4">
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
                <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/10 p-6 text-center space-y-2">
                    <p class="text-sm font-medium text-ink">Belum ada booking ruangan hari ini.</p>
                    <p class="text-xs text-muted-mono">Booking baru dari halaman pelanggan akan tampil di daftar ini secara langsung.</p>
                </div>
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
                                    {{ $res->start_time->format('H:i') }}-{{ $res->end_time->format('H:i') }} WIB &middot; {{ $res->table?->code }} ({{ $res->table?->name }})
                                </p>
                            </div>
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold shrink-0 {{ $res->status === 'confirmed' ? 'bg-[#ECFDF5] text-[#065F46]' : 'bg-[#FFFBEB] text-[#92400E]' }}">
                                {{ match ($res->status) {
                                    'confirmed' => 'Terkonfirmasi',
                                    'awaiting_confirmation' => 'Menunggu Email (10m)',
                                    'completed' => 'Check-In Selesai',
                                    default => ucfirst(str_replace('_', ' ', $res->status)),
                                } }}
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Pengiriman Barang dari Mitra Pemasok --}}
        <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs space-y-4">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-serif text-xl font-semibold text-ink">Pengiriman PO Mitra Pemasok</h2>
                    <p class="text-xs text-muted-mono">Pesanan stok yang dikirim Agentic AI dan siap diterima di gudang.</p>
                </div>
                <a href="{{ route('manager.inventory.index', ['tab' => 'stocks']) }}" class="text-xs font-semibold text-burgundy hover:underline">
                    Terima Barang
                </a>
            </div>

            @if ($incomingOrders->isEmpty())
                <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/10 p-6 text-center space-y-2">
                    <p class="text-sm font-medium text-ink">Tidak ada pengiriman PO dalam perjalanan.</p>
                    <p class="text-xs text-muted-mono">Jalankan analisa N-HiTS 30 hari jika ada bahan baku yang mendekati titik pesan ulang.</p>
                </div>
            @else
                <div class="divide-y divide-[#241A15]/8">
                    @foreach ($incomingOrders as $order)
                        <div class="py-3 flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-xs font-bold text-ink">{{ $order->po_code }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $order->status === 'confirmed_by_supplier' ? 'bg-[#ECFDF5] text-[#065F46]' : 'bg-[#FFFBEB] text-[#92400E]' }}">
                                        {{ $order->status === 'confirmed_by_supplier' ? 'Dikonfirmasi Mitra' : 'Menunggu Mitra' }}
                                    </span>
                                </div>
                                <p class="text-xs text-muted-mono mt-0.5">{{ $order->supplier?->name }} &middot; Target: {{ $order->expected_delivery_date?->translatedFormat('d M Y') ?? '-' }}</p>
                            </div>
                            <form method="POST" action="{{ route('manager.inventory.po.receive', $order) }}">
                                @csrf
                                <button type="submit"
                                        class="min-h-11 px-3.5 rounded-lg bg-[#065F46] hover:bg-emerald-900 text-white text-xs font-semibold shrink-0">
                                    Terima Barang
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</div>
@endsection
