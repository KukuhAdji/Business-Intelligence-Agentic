@extends('layouts.app')

@section('title', 'Monitor Eksekutif')
@section('header', 'Monitor Eksekutif Bisnis')

@section('content')
<div class="space-y-6">
    {{-- Top Executive AI Command Shortcut Bar --}}
    <section class="bg-burgundy-tile rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 text-[#F6F1E7] space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="space-y-1.5 max-w-3xl">
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-khaki">Ringkasan Eksekutif BRISE</p>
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
            <label for="quick-owner-cmd" class="sr-only">Tulis perintah cepat untuk AI Command Center</label>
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

    {{-- 4 Executive KPI Cards (Gross Margin promoted to its own card; Partnership separated from bookings) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <x-stat-card
            label="Perkiraan Omset 30 Hari"
            :value="'Rp '.number_format($projectedRevenue30d, 0, ',', '.')"
            badge="Prediksi 30 Hr"
            badgeVariant="neutral">
            @if ($revenueDeltaPct !== null)
                <span class="font-mono font-semibold {{ $revenueDeltaPct >= 0 ? 'text-[#065F46]' : 'text-[#9F1239]' }}">
                    {{ $revenueDeltaPct >= 0 ? '+' : '' }}{{ $revenueDeltaPct }}%
                </span>
                dibanding 30 hari terakhir
            @else
                Realisasi 30 hr: <span class="font-mono text-ink">Rp {{ number_format($actualRevenue30d, 0, ',', '.') }}</span>
            @endif
        </x-stat-card>

        <x-stat-card
            label="Margin Kotor (30 Hari)"
            :value="$grossMarginPct !== null ? $grossMarginPct.'%' : '-'"
            :badge="$grossMarginPct !== null && $grossMarginPct >= 50 ? 'Sehat' : ($grossMarginPct !== null ? 'Pantau' : 'Belum Ada')"
            :badgeVariant="$grossMarginPct !== null && $grossMarginPct >= 50 ? 'success' : ($grossMarginPct !== null ? 'warning' : 'neutral')"
            :valueClass="$grossMarginPct !== null && $grossMarginPct >= 50 ? 'text-[#065F46]' : 'text-ink'">
            Realisasi omset: <span class="font-mono text-ink">Rp {{ number_format($actualRevenue30d, 0, ',', '.') }}</span>
        </x-stat-card>

        <x-stat-card
            label="Peringatan Stok Bulan Depan"
            :value="$criticalAlertsCount"
            unit="bahan"
            :badge="$criticalAlertsCount > 0 ? 'Perlu Arahan' : 'Aman'"
            :badgeVariant="$criticalAlertsCount > 0 ? 'danger' : 'success'"
            :valueClass="$criticalAlertsCount > 0 ? 'text-[#9F1239]' : 'text-[#065F46]'">
            <span class="font-mono font-semibold text-ink">{{ $activeSupplierOrdersCount }}</span> PO aktif
            (<span class="font-mono text-[#065F46] font-semibold">{{ $confirmedSupplierOrdersCount }}</span> dikonfirmasi pemasok)
        </x-stat-card>

        <x-stat-card
            label="Pengajuan Kerja Sama"
            :value="$pendingPartnershipsCount ?? $pendingPartnerships->count()"
            unit="proposal"
            :badge="($pendingPartnershipsCount ?? $pendingPartnerships->count()) > 0 ? 'Menunggu ACC' : 'Kosong'"
            :badgeVariant="($pendingPartnershipsCount ?? $pendingPartnerships->count()) > 0 ? 'warning' : 'neutral'">
            <a href="{{ route('owner.decisions.index') }}" class="font-semibold text-burgundy hover:underline">
                Tinjau di Keputusan &amp; Kebijakan
            </a>
        </x-stat-card>
    </div>

    {{-- STRATEGIC CHARTS FIRST --}}
    {{-- Chart 1: 30-Day Revenue Projection Fan Chart --}}
    @php
        $accuracyPct = ($latestRun && $latestRun->wape !== null)
            ? max(0, round(100 - ((float) $latestRun->wape * 100), 1))
            : null;
    @endphp
    <x-chart-card
        title="Bagaimana Perkiraan Omset 30 Hari ke Depan?"
        :subtitle="'Perbandingan omset 14 hari terakhir dengan perkiraan 30 hari ke depan (batas atas: Rp '.number_format($projectedRevenueQ90, 0, ',', '.').').'"
        canvasId="ownerRevenueChart"
        heightClass="h-72 sm:h-80"
        :empty="! $latestRun"
        emptyTitle="Belum ada data proyeksi omset 30 hari."
        emptyDescription="Setelah Manager memperbarui prediksi penjualan, kurva proyeksi bulan depan tampil otomatis di sini."
        :summary="$latestRun ? 'Garis hitam adalah omset aktual, garis burgundy putus-putus adalah perkiraan utama, dan area krem adalah rentang wajar.'.($accuracyPct !== null ? ' Tingkat akurasi historis: ~'.$accuracyPct.'%.' : '') : null">
        <x-slot:headerRight>
            @if ($accuracyPct !== null)
                <x-badge :variant="$accuracyPct >= 85 ? 'success' : 'warning'">
                    Akurasi ±{{ $accuracyPct }}%
                </x-badge>
            @endif
        </x-slot:headerRight>

        @if ($latestRun)
            <details class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/10 px-4 py-2.5 text-xs text-muted-mono">
                <summary class="font-semibold text-ink select-none">Detail teknis model prediksi</summary>
                <div class="mt-2 pt-2 border-t border-[#241A15]/10 flex flex-wrap gap-x-6 gap-y-1 font-mono text-xs">
                    <span>Model: <strong class="text-ink">{{ $latestRun->model_used }}</strong></span>
                    <span>Kode Eksekusi: <strong class="text-ink">{{ $latestRun->run_code }}</strong></span>
                    <span>WAPE: <strong class="text-ink">{{ number_format((float) $latestRun->wape * 100, 2) }}%</strong></span>
                    <span>Rentang kuantil: <strong class="text-ink">q10–q90 (median q50)</strong></span>
                </div>
            </details>
        @endif
    </x-chart-card>

    {{-- Row 2 Charts: Weekly Revenue vs Margin Combo (7 cols) + Menu Revenue Share Doughnut (5 cols) --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <x-chart-card
            class="lg:col-span-7"
            title="Bisnis Tumbuh Sehat atau Hanya Ramai?"
            subtitle="Omset mingguan (batang) dibandingkan persentase margin kotor (garis) selama 8 minggu terakhir."
            canvasId="ownerWeeklyComboChart"
            heightClass="h-64 sm:h-72"
            :empty="! $weeklyComboChart['hasData']"
            emptyTitle="Belum ada data penjualan 8 minggu terakhir."
            emptyDescription="Grafik tren omset dan margin muncul otomatis saat transaksi kasir tercatat."
            :summary="$weeklyComboChart['summary']" />

        <x-chart-card
            class="lg:col-span-5"
            title="Sumber Omset Terbesar dari Mana?"
            subtitle="Kontribusi 5 menu teratas terhadap total omset 30 hari terakhir."
            canvasId="ownerMenuShareChart"
            heightClass="h-64 sm:h-72"
            :empty="! $menuShareChart['hasData']"
            emptyTitle="Belum ada data kontribusi menu."
            emptyDescription="Catat transaksi untuk melihat porsi omset per menu."
            :summary="$menuShareChart['summary']" />
    </div>

    {{-- Row 3 Charts: Menu Engineering Matrix Bubble (7 cols) + Supplier PO Pipeline Stacked Bar (5 cols) --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <x-chart-card
            class="lg:col-span-7"
            title="Menu Mana yang Dipertahankan atau Dievaluasi?"
            subtitle="Peta popularitas (jumlah terjual) vs margin kotor (%). Kanan atas = menu unggulan."
            canvasId="ownerMenuEngineeringChart"
            heightClass="h-72"
            :empty="! $menuEngineeringChart['hasData']"
            emptyTitle="Butuh minimal 2 menu terjual dalam 30 hari terakhir."
            emptyDescription="Peta evaluasi menu akan membantu memetakan menu unggulan, potensial, dan margin tipis."
            :summary="$menuEngineeringChart['summary']" />

        <x-chart-card
            class="lg:col-span-5"
            title="Apakah Rantai Pasok Berjalan Lancar?"
            subtitle="Sebaran status seluruh pesanan pembelian (PO) ke pemasok."
            canvasId="ownerPoPipelineChart"
            heightClass="h-72"
            :empty="! $poPipelineChart['hasData']"
            emptyTitle="Belum ada pesanan pembelian (PO) tercatat."
            emptyDescription="Draf PO akan muncul otomatis saat peringatan defisit stok terdeteksi."
            :summary="$poPipelineChart['summary']">
            <x-slot:headerRight>
                <a href="{{ route('owner.stock-alerts.index') }}" class="text-xs font-semibold text-burgundy hover:underline">
                    Kelola PO
                </a>
            </x-slot:headerRight>
        </x-chart-card>
    </div>

    {{-- OPERATIONAL ACTIONS & FEEDS BELOW CHARTS --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Left: StockAlertSupplierCard with 4-Step Horizontal Tracker --}}
        <x-card class="space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="font-serif text-xl font-semibold text-ink">Peringatan Stok Bulan Depan &amp; Status Pemasok</h2>
                    <p class="text-xs text-muted-mono">Pelacakan 4 tahap dari deteksi stok hingga konfirmasi pemasok.</p>
                </div>
                <a href="{{ route('owner.stock-alerts.index') }}" class="text-xs font-semibold text-burgundy hover:underline shrink-0">
                    Lihat Semua
                </a>
            </div>

            @if ($stockAlerts->isEmpty())
                <x-empty-state
                    variant="success"
                    title="Tidak ada peringatan defisit stok aktif."
                    description="Seluruh proyeksi bahan baku 30 hari berada dalam kondisi aman." />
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
                                    <p class="font-mono text-xs text-muted-mono">
                                        {{ $alert->ingredient?->sku }} &middot; Est. Habis {{ $alert->projected_stockout_date?->translatedFormat('d M Y') ?? '-' }}
                                        &middot; {{ $order?->supplier?->name ?? $alert->ingredient?->preferredSupplier?->name ?? '-' }}
                                    </p>
                                </div>
                                <div class="flex flex-wrap items-center gap-2 shrink-0">
                                    @if ($canAccNow)
                                        <form x-ref="accForm{{ $order->id }}"
                                              method="POST"
                                              action="{{ route('owner.stock-alerts.dispatch', $order) }}">
                                            @csrf
                                            <button type="button"
                                                    :disabled="accLoading"
                                                    @click="$dispatch('brise-confirm', {
                                                        title: 'Setujui & Kirim Email ke Pemasok?',
                                                        message: 'Sistem akan mengirim email permintaan pasokan ' + @js($order->po_code) + ' ke ' + @js($order->supplier?->name ?? 'pemasok') + ' dengan batas konfirmasi 1x24 jam.',
                                                        confirmText: 'Ya, ACC & Kirim Email',
                                                        variant: 'brand',
                                                        onConfirm: () => { accLoading = true; $refs.accForm{{ $order->id }}.submit(); }
                                                    })"
                                                    class="min-h-11 px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark disabled:opacity-60 text-[#FAF7F1] text-xs font-semibold transition-colors">
                                                <span x-text="accLoading ? 'Menyusun Email...' : 'ACC Alert & Kirim Email AI'"></span>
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
                            <ol class="grid grid-cols-2 sm:grid-cols-4 gap-1.5 text-xs font-medium">
                                @foreach ([1 => '1. Deteksi', 2 => '2. ACC Owner', 3 => '3. Email AI', 4 => '4. ACC Pemasok'] as $idx => $label)
                                    <li class="px-2 py-1.5 rounded-lg text-center border {{ $step >= $idx ? 'bg-[#065F46] text-[#FAF7F1] border-[#065F46] font-semibold' : 'bg-ivory text-muted-mono border-[#241A15]/12' }}">
                                        {{ $label }}
                                    </li>
                                @endforeach
                            </ol>
                        </article>
                    @endforeach
                </div>
            @endif
        </x-card>

        {{-- Right: Partnership Opportunities with Fit Score --}}
        <x-card class="space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="font-serif text-xl font-semibold text-ink">Pengajuan Kerja Sama Bisnis Masuk</h2>
                    <p class="text-xs text-muted-mono">Skor kecocokan: ≥80 sangat cocok (hijau), 60–79 perlu pertimbangan, &lt;60 kurang cocok.</p>
                </div>
                <a href="{{ route('owner.decisions.index') }}" class="text-xs font-semibold text-burgundy hover:underline shrink-0">
                    Keputusan Bisnis
                </a>
            </div>

            @if ($pendingPartnerships->isEmpty())
                <x-empty-state
                    title="Belum ada pengajuan kerja sama yang menunggu keputusan."
                    description="Proposal baru dari halaman /kerjasama akan dievaluasi otomatis dan tampil di sini." />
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
                                    <p class="font-mono text-xs font-bold text-burgundy">{{ $inq->inquiry_code }}</p>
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
        </x-card>
    </div>

    {{-- Supplier Confirmation Messages Feed --}}
    <x-card class="space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 class="font-serif text-xl font-semibold text-ink">Konfirmasi Pemasok Terbaru</h2>
                <p class="text-xs text-muted-mono">
                    Laporan otomatis saat pemasok mengonfirmasi permintaan stok dalam batas 1x24 jam.
                </p>
            </div>
            <a href="{{ route('owner.stock-alerts.index', ['status' => 'confirmed_by_supplier']) }}"
               class="min-h-11 inline-flex items-center px-4 rounded-xl border border-[#241A15]/18 bg-[#FAF7F1] hover:bg-sand text-xs font-semibold text-ink shrink-0 transition-colors">
                Lihat Semua Konfirmasi
            </a>
        </div>

        @if ($supplierAccMessages->isEmpty())
            <x-empty-state
                title="Belum ada konfirmasi ACC dari pemasok."
                description="Setelah Anda menyetujui peringatan stok dan pemasok mengklik tombol konfirmasi di email, laporan akan tampil otomatis di sini." />
        @else
            <div class="space-y-3">
                @foreach ($supplierAccMessages as $msg)
                    @php
                        $payload = is_array($msg->payload) ? $msg->payload : [];
                        $isUnread = $msg->read_at === null;
                    @endphp
                    <article class="rounded-xl border p-4 flex flex-col md:flex-row md:items-start justify-between gap-4 {{ $isUnread ? 'bg-[#ECFDF5] border-[#A7F3D0]' : 'bg-[#FAF7F1] border-[#241A15]/12' }}">
                        <div class="space-y-1.5 min-w-0">
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <x-badge :variant="$isUnread ? 'success' : 'neutral'">
                                    {{ $isUnread ? 'Pesan Baru' : 'Terkonfirmasi Pemasok' }}
                                </x-badge>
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
                                <p class="font-mono text-xs text-muted-mono">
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
    </x-card>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    if (!window.briseChart) return;
    window.briseChart.quantileFan('ownerRevenueChart', @json($chartPayload));
    window.briseChart.revenueMarginCombo('ownerWeeklyComboChart', @json($weeklyComboChart));
    window.briseChart.doughnut('ownerMenuShareChart', @json($menuShareChart), { isCurrency: true });
    window.briseChart.menuEngineeringBubble('ownerMenuEngineeringChart', @json($menuEngineeringChart));
    window.briseChart.stackedPoPipeline('ownerPoPipelineChart', @json($poPipelineChart));
});
</script>
@endpush
