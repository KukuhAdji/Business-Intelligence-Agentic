@extends('layouts.app')

@section('title', 'Executive Business Monitor')
@section('header', 'Executive Business Monitor')

@section('content')
<div class="space-y-6">
    {{-- Top Executive AI Command Shortcut Bar --}}
    <section class="bg-burgundy-tile rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 text-[#F6F1E7] space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="space-y-1.5 max-w-3xl">
                <p class="font-mono text-[10px] uppercase tracking-[0.16em] text-khaki">Ringkasan Eksekutif BRISE-Agent BI</p>
                <p class="font-serif text-xl sm:text-2xl leading-snug text-[#F6F1E7]">
                    {{ $narrativeSummary }}
                </p>
            </div>
            <a href="{{ route('owner.command-center.index') }}"
               class="min-h-11 inline-flex items-center justify-center px-5 rounded-xl bg-[#F6F1E7] hover:bg-sand text-ink text-xs font-bold shrink-0 transition-colors">
                Buka AI Command Center
            </a>
        </div>

        <form method="GET" action="{{ route('owner.command-center.index') }}"
              class="flex flex-col sm:flex-row gap-2 bg-[#1B130F]/35 p-2 rounded-xl border border-[#F6F1E7]/15">
            <label for="quick-owner-cmd" class="sr-only">Tulis perintah cepat untuk Agentic AI</label>
            <input id="quick-owner-cmd"
                   type="text"
                   name="cmd"
                   placeholder="Beri perintah ke AI, misal: Tampilkan daftar draf PO stok bulan depan yang menunggu ACC..."
                   class="flex-1 min-h-11 bg-transparent px-3 text-sm text-[#F6F1E7] placeholder:text-[#F6F1E7]/65 rounded-lg focus-visible:outline-2 focus-visible:outline-khaki focus-visible:outline-offset-2">
            <button type="submit"
                    class="min-h-11 px-5 rounded-lg bg-khaki hover:bg-[#d8c8b0] text-[#241A15] text-xs font-bold shrink-0 transition-colors">
                Kirim ke Command Center
            </button>
        </form>
    </section>

    {{-- 4 Executive KPI Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
            <div class="flex items-center justify-between gap-2">
                <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">Proyeksi Omset 30 Hari</p>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-sand text-ink">N-HiTS q50</span>
            </div>
            <p class="mt-2 font-mono text-2xl font-bold text-ink tabular-nums">
                Rp {{ number_format($projectedRevenue30d, 0, ',', '.') }}
            </p>
            <p class="mt-1.5 text-xs text-muted-mono">
                @if ($revenueDeltaPct !== null)
                    <span class="font-mono font-semibold {{ $revenueDeltaPct >= 0 ? 'text-[#065F46]' : 'text-[#9F1239]' }}">
                        {{ $revenueDeltaPct >= 0 ? '+' : '' }}{{ $revenueDeltaPct }}%
                    </span>
                    vs 30 hari sebelumnya
                @else
                    Realisasi 30 hr: <span class="font-mono text-ink">Rp {{ number_format($actualRevenue30d, 0, ',', '.') }}</span>
                @endif
                @if ($grossMarginPct !== null)
                    &middot; Margin <span class="font-mono font-semibold text-ink">{{ $grossMarginPct }}%</span>
                @endif
            </p>
        </div>

        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
            <div class="flex items-center justify-between gap-2">
                <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">Peringatan Stok Bulan Depan</p>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $criticalAlertsCount > 0 ? 'bg-[#FFF1F2] text-[#9F1239] border border-[#FECDD3]' : 'bg-[#ECFDF5] text-[#065F46] border border-[#A7F3D0]' }}">
                    {{ $criticalAlertsCount > 0 ? 'Perlu Arahan' : 'Aman' }}
                </span>
            </div>
            <p class="mt-2 font-mono text-2xl font-bold tabular-nums {{ $criticalAlertsCount > 0 ? 'text-[#9F1239]' : 'text-[#065F46]' }}">
                {{ $criticalAlertsCount }} <span class="text-sm font-normal text-muted-mono">bahan</span>
            </p>
            <p class="mt-1.5 text-xs text-muted-mono">
                Deteksi defisit 30 hari dari analisa Manager
            </p>
        </div>

        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
            <div class="flex items-center justify-between gap-2">
                <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">Status PO Mitra Stok</p>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-[#ECFDF5] text-[#065F46] border border-[#A7F3D0]">
                    {{ $confirmedSupplierOrdersCount }} dikonfirmasi
                </span>
            </div>
            <p class="mt-2 font-mono text-2xl font-bold text-ink tabular-nums">
                {{ $activeSupplierOrdersCount }} <span class="text-sm font-normal text-muted-mono">PO aktif</span>
            </p>
            <p class="mt-1.5 text-xs text-muted-mono">
                Dikoordinasikan langsung oleh Supply Chain Agent
            </p>
        </div>

        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
            <div class="flex items-center justify-between gap-2">
                <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">Peluang Kerja Sama</p>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-sand text-ink">Tier 3</span>
            </div>
            <p class="mt-2 font-mono text-2xl font-bold text-ink tabular-nums">
                {{ $pendingPartnerships->count() }} <span class="text-sm font-normal text-muted-mono">proposal</span>
            </p>
            <p class="mt-1.5 text-xs text-muted-mono">
                Okupansi hari ini: <span class="font-mono font-semibold text-ink">{{ $todayConfirmedBookings }}</span> booking aktif
            </p>
        </div>
    </div>

    {{-- Agentic AI Messages: Supplier ACC Confirmation Feed --}}
    <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 class="font-serif text-xl font-semibold text-ink">Pesan Agentic AI: Konfirmasi Supplier</h2>
                <p class="text-xs text-muted-mono">
                    Laporan langsung dari Supply Chain AI saat supplier menekan tombol konfirmasi 1x24 jam pada email permintaan stok.
                </p>
            </div>
            <a href="{{ route('owner.stock-alerts.index', ['status' => 'confirmed_by_supplier']) }}"
               class="min-h-11 inline-flex items-center px-4 rounded-xl border border-[#241A15]/18 bg-[#FAF7F1] hover:bg-sand text-xs font-semibold text-ink shrink-0 transition-colors">
                Lihat Semua ACC Supplier
            </a>
        </div>

        @if ($supplierAccMessages->isEmpty())
            <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/10 p-5 text-xs text-muted-mono">
                Belum ada konfirmasi ACC dari supplier. Setelah Anda menyetujui (ACC) peringatan stok N-HiTS dan supplier mengklik tombol konfirmasi 1x24 jam di email, pesan Agentic AI akan tampil otomatis di sini.
            </div>
        @else
            <div class="space-y-3">
                @foreach ($supplierAccMessages as $msg)
                    @php
                        $payload = is_array($msg->payload) ? $msg->payload : [];
                        $isUnread = $msg->read_at === null;
                    @endphp
                    <article class="rounded-xl border p-4 flex flex-col md:flex-row md:items-start justify-between gap-4 {{ $isUnread ? 'bg-[#ECFDF5] border-[#A7F3D0]' : 'bg-[#FAF7F1] border-[#241A15]/12' }}">
                        <div class="space-y-1.5 min-w-0">
                            <div class="flex flex-wrap items-center gap-2 text-[11px]">
                                <span class="px-2.5 py-0.5 rounded-full font-semibold {{ $isUnread ? 'bg-[#065F46] text-[#FAF7F1]' : 'bg-sand text-ink' }}">
                                    {{ $isUnread ? 'Pesan Baru Agentic AI' : 'Terkonfirmasi Supplier' }}
                                </span>
                                @if (! empty($payload['po_code']))
                                    <span class="font-mono font-bold text-burgundy">{{ $payload['po_code'] }}</span>
                                @endif
                                <span class="font-mono text-muted-mono">
                                    {{ $msg->created_at?->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') }} WIB
                                </span>
                            </div>
                            <p class="text-sm font-semibold text-ink">{{ $msg->title }}</p>
                            <p class="text-sm text-ink/90 leading-relaxed">{{ $msg->body }}</p>
                            @if (! empty($payload['supplier_email']))
                                <p class="font-mono text-[11px] text-muted-mono">
                                    Email kontak lanjutan: {{ $payload['supplier_email'] }}
                                </p>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <a href="{{ $msg->action_url ?: route('owner.stock-alerts.index') }}"
                               class="min-h-11 inline-flex items-center justify-center px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold transition-colors">
                                Lihat Detail PO
                            </a>
                            @if ($isUnread)
                                <form method="POST" action="{{ route('notifications.read', $msg) }}">
                                    @csrf
                                    <button type="submit"
                                            class="min-h-11 inline-flex items-center justify-center px-3.5 rounded-xl border border-[#241A15]/20 bg-ivory hover:bg-sand text-xs font-semibold text-ink transition-colors">
                                        Tandai Dibaca
                                    </button>
                                </form>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    {{-- Main 30-Day Quantile Fan Chart --}}
    <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="font-serif text-xl font-semibold text-ink">Realisasi Omset 14 Hari vs Proyeksi N-HiTS 30 Hari Bulan Berikutnya</h2>
                <p class="text-xs text-muted-mono">
                    Pita kuantil <span class="font-mono">q10-q90</span> (batas atas total 30 hari: <span class="font-mono font-semibold text-ink">Rp {{ number_format($projectedRevenueQ90, 0, ',', '.') }}</span>).
                </p>
            </div>
            @if ($latestRun)
                <span class="font-mono text-xs text-muted-mono">
                    <strong class="text-ink">{{ $latestRun->model_used }}</strong> &middot; {{ $latestRun->run_code }} &middot; WAPE {{ number_format((float) $latestRun->wape * 100, 2) }}%
                </span>
            @endif
        </div>

        @if (! $latestRun)
            <div class="rounded-2xl bg-[#FAF7F1] border border-[#241A15]/10 p-8 text-center space-y-2">
                <p class="text-sm font-semibold text-ink">Belum ada data proyeksi N-HiTS 30 hari.</p>
                <p class="text-xs text-muted-mono">Setelah Manager menjalankan olahan analisa N-HiTS, kurva proyeksi bulan depan tampil otomatis di sini.</p>
            </div>
        @else
            <div class="h-72 sm:h-80">
                <canvas id="ownerRevenueChart"
                        aria-label="Grafik realisasi omset 14 hari dibandingkan proyeksi N-HiTS 30 hari bulan berikutnya"></canvas>
            </div>
        @endif
    </section>

    {{-- Bottom Two-Column Grid: StockAlertSupplierCard + Partnerships --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Left: StockAlertSupplierCard with 4-Step Horizontal Tracker --}}
        <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="font-serif text-xl font-semibold text-ink">Peringatan Stok Bulan Depan &amp; Status Mitra</h2>
                    <p class="text-xs text-muted-mono">Pelacakan 4 tahap dari prediksi N-HiTS hingga konfirmasi mitra pemasok.</p>
                </div>
                <a href="{{ route('owner.stock-alerts.index') }}" class="text-xs font-semibold text-burgundy hover:underline shrink-0">
                    Lihat Semua
                </a>
            </div>

            @if ($stockAlerts->isEmpty())
                <div class="rounded-xl bg-[#ECFDF5] border border-[#A7F3D0] p-6 text-center space-y-1.5">
                    <p class="text-sm font-semibold text-[#065F46]">Tidak ada peringatan defisit stok aktif.</p>
                    <p class="text-xs text-emerald-900">Seluruh proyeksi bahan baku 30 hari berada dalam kondisi aman.</p>
                </div>
            @else
                <div class="space-y-4">
                    @foreach ($stockAlerts as $alert)
                        @php
                            $order = $alert->supplierOrders->sortByDesc('id')->first();
                            $step = 2;
                            if ($order && in_array($order->status, ['sent_by_ai', 'confirmed_by_supplier', 'delivered'], true)) {
                                $step = 3;
                            }
                            if ($order && in_array($order->status, ['confirmed_by_supplier', 'delivered'], true)) {
                                $step = 4;
                            }
                            $canAccNow = $order && in_array($order->status, ['draft', 'rejected_by_supplier', 'expired_unconfirmed'], true);
                        @endphp
                        <article class="rounded-xl border border-[#241A15]/12 bg-[#FAF7F1] p-4 space-y-3" x-data="{ accLoading: false }">
                            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="font-semibold text-sm text-ink">{{ $alert->ingredient?->name }}</p>
                                    <p class="font-mono text-[11px] text-muted-mono">
                                        {{ $alert->ingredient?->sku }} &middot; Est. Habis {{ $alert->projected_stockout_date?->translatedFormat('d M Y') ?? '-' }}
                                        &middot; {{ $order?->supplier?->name ?? $alert->ingredient?->preferredSupplier?->name ?? '-' }}
                                    </p>
                                </div>
                                <div class="flex flex-wrap items-center gap-2 shrink-0">
                                    @if ($canAccNow)
                                        <form method="POST"
                                              action="{{ route('owner.stock-alerts.dispatch', $order) }}"
                                              @submit="accLoading = true">
                                            @csrf
                                            <button type="submit"
                                                    :disabled="accLoading"
                                                    class="min-h-11 px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark disabled:opacity-60 text-[#FAF7F1] text-xs font-semibold transition-colors">
                                                <span x-text="accLoading ? 'AI Menyusun Email...' : 'ACC Alert & Kirim Email AI'"></span>
                                            </button>
                                        </form>
                                    @endif
                                    <a href="{{ route('owner.stock-alerts.index', ['selected' => $alert->id]) }}"
                                       class="min-h-11 inline-flex items-center px-3.5 rounded-xl border border-[#241A15]/18 bg-ivory hover:bg-sand text-xs font-semibold text-ink transition-colors">
                                        Detail PO
                                    </a>
                                </div>
                            </div>

                            {{-- 4-Step Horizontal Tracker --}}
                            <ol class="grid grid-cols-2 sm:grid-cols-4 gap-1.5 text-[10px] font-mono">
                                @foreach ([1 => '1. N-HiTS', 2 => '2. ACC Owner', 3 => '3. Email AI', 4 => '4. ACC Mitra'] as $idx => $label)
                                    <li class="px-2 py-1.5 rounded-lg text-center border {{ $step >= $idx ? 'bg-[#065F46] text-[#FAF7F1] border-[#065F46] font-semibold' : 'bg-ivory text-muted-mono border-[#241A15]/12' }}">
                                        {{ $label }}
                                    </li>
                                @endforeach
                            </ol>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Right: Partnership Opportunities with Fit Score --}}
        <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="font-serif text-xl font-semibold text-ink">Pengajuan Kerja Sama Bisnis Masuk</h2>
                    <p class="text-xs text-muted-mono">Sponsorship, Mitra Supplier, Investor, dan Open Tenant yang dievaluasi AI.</p>
                </div>
                <a href="{{ route('owner.decisions.index') }}" class="text-xs font-semibold text-burgundy hover:underline shrink-0">
                    Keputusan Bisnis
                </a>
            </div>

            @if ($pendingPartnerships->isEmpty())
                <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/10 p-6 text-center space-y-1.5">
                    <p class="text-sm font-medium text-ink">Belum ada pengajuan kerja sama yang menunggu keputusan.</p>
                    <p class="text-xs text-muted-mono">Proposal baru dari halaman /kerjasama akan dievaluasi AI dan tampil di sini.</p>
                </div>
            @else
                <div class="divide-y divide-[#241A15]/10">
                    @foreach ($pendingPartnerships as $inq)
                        @php
                            $score = (float) ($inq->fit_score ?? 0);
                            $barClass = $score >= 80 ? 'bg-[#065F46]' : ($score >= 60 ? 'bg-[#92400E]' : 'bg-[#9F1239]');
                        @endphp
                        <div class="py-3.5 space-y-2">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="font-mono text-[11px] font-bold text-burgundy">{{ $inq->inquiry_code }}</p>
                                    <p class="text-sm font-semibold text-ink truncate">{{ $inq->event_title }}</p>
                                    <p class="text-xs text-muted-mono">
                                        {{ $inq->partnershipTypeLabel() }} &middot; {{ $inq->organization_name }} &middot; {{ $inq->budget_idr ? 'Rp '.number_format($inq->budget_idr, 0, ',', '.') : ($inq->requested_date?->translatedFormat('d M Y') ?? 'Fleksibel') }}
                                    </p>
                                </div>
                                <span class="font-mono text-xs font-bold text-ink shrink-0 tabular-nums">{{ number_format($score, 1) }}/100</span>
                            </div>
                            <div class="w-full h-2 rounded-full bg-sand overflow-hidden">
                                <div class="h-full rounded-full {{ $barClass }}" style="width: {{ min(100, max(0, $score)) }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const ctx = document.getElementById('ownerRevenueChart');
    if (!ctx || !window.Chart) return;
    const payload = @json($chartPayload);
    if (!payload.labels || payload.labels.length === 0) return;

    new window.Chart(ctx, {
        type: 'line',
        data: {
            labels: payload.labels,
            datasets: [
                {
                    label: 'Omzet Aktual (Rp)',
                    data: payload.historical,
                    borderColor: '#241A15',
                    backgroundColor: '#241A15',
                    borderWidth: 2.5,
                    tension: 0.3,
                    pointRadius: 2.5,
                    spanGaps: false,
                },
                {
                    label: 'Batas Atas (q90)',
                    data: payload.q90,
                    borderColor: 'rgba(201, 178, 148, 0.55)',
                    backgroundColor: 'rgba(201, 178, 148, 0.25)',
                    borderWidth: 1,
                    borderDash: [4, 4],
                    pointRadius: 0,
                    tension: 0.3,
                    fill: '+2',
                    spanGaps: false,
                },
                {
                    label: 'Proyeksi Median N-HiTS (q50)',
                    data: payload.q50,
                    borderColor: '#6B1D23',
                    backgroundColor: '#6B1D23',
                    borderWidth: 2.5,
                    borderDash: [6, 4],
                    tension: 0.3,
                    pointRadius: 2,
                    fill: false,
                    spanGaps: false,
                },
                {
                    label: 'Batas Bawah (q10)',
                    data: payload.q10,
                    borderColor: 'rgba(201, 178, 148, 0.55)',
                    backgroundColor: 'transparent',
                    borderWidth: 1,
                    borderDash: [4, 4],
                    pointRadius: 0,
                    tension: 0.3,
                    fill: false,
                    spanGaps: false,
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, color: '#241A15' } },
                tooltip: {
                    callbacks: {
                        label: (context) => context.parsed.y === null ? null : `${context.dataset.label}: Rp ${Math.round(context.parsed.y).toLocaleString('id-ID')}`
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { color: '#6E6259', callback: (v) => 'Rp ' + Number(v).toLocaleString('id-ID') },
                    grid: { color: 'rgba(36, 26, 21, 0.08)' }
                },
                x: {
                    ticks: { color: '#6E6259', maxRotation: 0, autoSkipPadding: 14 },
                    grid: { display: false }
                }
            }
        }
    });
});
</script>
@endpush
