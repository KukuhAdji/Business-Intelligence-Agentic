@extends('layouts.app')

@section('title', 'Dasbor BI')
@section('header', 'Dasbor Intelijen Bisnis (BI)')

@section('content')
<div class="space-y-6">
    {{-- KPI Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        {{-- KPI 1: Proyeksi Omzet 7/14 Hari --}}
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
            <div class="flex items-center justify-between">
                <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">Proyeksi Omzet</p>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-sand text-ink">
                    7 / 14 Hari
                </span>
            </div>
            <p class="mt-2 text-2xl font-bold text-ink tabular-nums">
                Rp {{ number_format($projectedRevenue14d, 0, ',', '.') }}
            </p>
            <p class="mt-1 text-xs text-muted-mono">
                7 hari ke depan: <span class="font-semibold text-ink tabular-nums">Rp {{ number_format($projectedRevenue7d, 0, ',', '.') }}</span>
            </p>
        </div>

        {{-- KPI 2: Bahan Kritis --}}
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
            <div class="flex items-center justify-between">
                <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">Bahan Baku Kritis</p>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $criticalCount > 0 ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800' }}">
                    {{ $criticalCount > 0 ? 'Perlu Restok' : 'Aman' }}
                </span>
            </div>
            <p class="mt-2 text-2xl font-bold tabular-nums {{ $criticalCount > 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                {{ $criticalCount }} <span class="text-sm font-medium text-muted-mono">item</span>
            </p>
            <p class="mt-1 text-xs text-muted-mono">
                Stok saat ini &le; Reorder Point (ROP)
            </p>
        </div>

        {{-- KPI 3: Usulan Menunggu Persetujuan --}}
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
            <div class="flex items-center justify-between">
                <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">Antrean Persetujuan</p>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $pendingCount > 0 ? 'bg-amber-100 text-amber-800' : 'bg-sand text-muted-mono' }}">
                    HITL
                </span>
            </div>
            <p class="mt-2 text-2xl font-bold text-ink tabular-nums">
                {{ $pendingCount }} <span class="text-sm font-medium text-muted-mono">usulan</span>
            </p>
            <p class="mt-1 text-xs text-muted-mono">
                Menunggu keputusan Owner / Manager
            </p>
        </div>

        {{-- KPI 4: Status Agen & Rata-rata Waktu Respons --}}
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
            <div class="flex items-center justify-between">
                <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">Status Agen &amp; Latensi</p>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ ($aiHealth['ai_connected'] ?? false) ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                    {{ strtoupper($aiHealth['status'] ?? 'OFFLINE') }}
                </span>
            </div>
            <p class="mt-2 text-2xl font-bold text-ink tabular-nums">
                {{ $avgLatencyMs }} <span class="text-sm font-medium text-muted-mono">ms</span>
            </p>
            <p class="mt-1 text-xs text-muted-mono">
                Rata-rata respons ({{ $recentLogsCount }} aktivitas / 24 jam)
            </p>
        </div>
    </div>

    {{-- Chart: Historical vs 14-day Forecast with q10-q90 confidence band --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
            <div>
                <h2 class="font-serif text-lg sm:text-xl font-semibold text-ink">Omzet Historis vs Prediksi 14 Hari</h2>
                <p class="text-xs text-muted-mono">
                    Membandingkan penjualan 14 hari terakhir dengan proyeksi kuantil (pita kepercayaan <code class="font-mono px-1 py-0.5 bg-sand/70 rounded">q10</code>–<code class="font-mono px-1 py-0.5 bg-sand/70 rounded">q90</code>).
                </p>
            </div>
            <div class="flex items-center gap-2">
                @if($latestRun)
                    <span class="text-xs text-muted-mono">
                        Model: <strong class="font-mono text-ink">{{ $latestRun->model_used }}</strong>
                    </span>
                @endif
                <a href="{{ route('forecasts.index') }}"
                   class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-semibold bg-burgundy text-[#F6F1E7] hover:bg-burgundy-dark transition">
                    Detail Peramalan &rarr;
                </a>
            </div>
        </div>
        <div class="h-72 sm:h-80">
            <canvas id="dashboardRevenueChart"></canvas>
        </div>
    </div>

    {{-- Bottom Grid: Critical Stock & Recent Proposals --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Panel Stok Kritis --}}
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-serif text-lg font-semibold text-ink">Panel Stok Kritis &amp; Mudah Rusak</h2>
                    <p class="text-xs text-muted-mono">Bahan baku dengan stok &le; ROP beserta estimasi sisa hari habis.</p>
                </div>
                <a href="{{ route('master.ingredients.index') }}" class="text-xs font-semibold text-burgundy hover:underline">
                    Kelola Stok
                </a>
            </div>

            @if($criticalItems->isEmpty())
                <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-4 text-sm text-emerald-800">
                    Seluruh stok bahan baku saat ini berada di atas Reorder Point (ROP).
                </div>
            @else
                <div class="divide-y divide-[#241A15]/8">
                    @foreach($criticalItems as $item)
                        @php
                            $ing = $item['ingredient'];
                            $daysLeft = $item['days_remaining'];
                        @endphp
                        <div class="py-3 flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <p class="text-sm font-semibold text-ink">{{ $ing->name }}</p>
                                    @if($ing->category === 'perishable')
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-800">
                                            Perishable{{ $ing->shelf_life_days ? " ({$ing->shelf_life_days} hr)" : '' }}
                                        </span>
                                    @endif
                                </div>
                                <p class="text-xs text-muted-mono mt-0.5">
                                    SKU: <span class="font-mono">{{ $ing->sku }}</span> &middot; Pemasok: {{ $ing->preferredSupplier?->name ?? '-' }}
                                </p>
                            </div>
                            <div class="text-right shrink-0">
                                <p class="text-sm font-bold text-rose-700 font-mono tabular-nums">
                                    {{ number_format((float) $ing->current_stock, 0, ',', '.') }} {{ $ing->unit }}
                                </p>
                                <p class="text-[11px] text-muted-mono tabular-nums">
                                    ROP: {{ number_format((float) $ing->reorder_point, 0, ',', '.') }} {{ $ing->unit }}
                                    @if($daysLeft !== null)
                                        &middot; <span class="font-semibold text-rose-600">~{{ $daysLeft }} hari lagi</span>
                                    @endif
                                </p>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Daftar Singkat Usulan Terbaru --}}
        <div id="usulan-terbaru" class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-serif text-lg font-semibold text-ink">Usulan Agen Terbaru</h2>
                    <p class="text-xs text-muted-mono">Antrean aksi Tingkat 2 &amp; Tingkat 3 dari orkestrator AI.</p>
                </div>
                <span class="font-mono text-xs font-semibold text-muted-mono tabular-nums">{{ $pendingCount }} menunggu</span>
            </div>

            @if($recentProposals->isEmpty())
                <div class="rounded-xl bg-parchment border border-[#241A15]/10 p-4 text-sm text-muted-mono">
                    Belum ada usulan agen yang tercatat.
                </div>
            @else
                <div class="divide-y divide-[#241A15]/8">
                    @foreach($recentProposals as $proposal)
                        @php
                            $statusStyle = match ($proposal->status) {
                                'pending_approval' => 'bg-amber-100 text-amber-800',
                                'approved', 'executed' => 'bg-emerald-100 text-emerald-800',
                                'rejected' => 'bg-rose-100 text-rose-800',
                                default => 'bg-sand text-ink',
                            };
                            $tierBadgeStyle = $proposal->tier >= 3
                                ? 'bg-rose-100 text-rose-800'
                                : ($proposal->tier === 2 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800');
                        @endphp
                        <div class="py-3 flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-bold {{ $tierBadgeStyle }}">
                                        Tingkat {{ $proposal->tier }}
                                    </span>
                                    @if($proposal->is_escalated_by_gate || $proposal->confidence_level === 'low_confidence')
                                        <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-100 text-rose-800">
                                            Reliability Gate
                                        </span>
                                    @endif
                                    <p class="text-sm font-semibold text-ink truncate">{{ $proposal->title }}</p>
                                </div>
                                <p class="text-xs text-muted-mono mt-0.5 line-clamp-1">{{ $proposal->summary }}</p>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold shrink-0 {{ $statusStyle }}">
                                {{ str_replace('_', ' ', $proposal->status) }}
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const ctx = document.getElementById('dashboardRevenueChart');
    if (!ctx || !window.Chart) return;

    const payload = @json($chartPayload);

    new window.Chart(ctx, {
        type: 'line',
        data: {
            labels: payload.labels,
            datasets: [
                {
                    label: 'Omzet Historis (Rp)',
                    data: payload.historical,
                    borderColor: '#241A15',
                    backgroundColor: '#241A15',
                    borderWidth: 2.5,
                    tension: 0.3,
                    pointRadius: 3,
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
                    label: 'Prediksi Median (q50)',
                    data: payload.q50,
                    borderColor: '#6B1D23',
                    backgroundColor: '#6B1D23',
                    borderWidth: 2.5,
                    borderDash: [6, 4],
                    tension: 0.3,
                    pointRadius: 3,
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
                        label: (context) => {
                            if (context.parsed.y === null) return null;
                            return `${context.dataset.label}: Rp ${Math.round(context.parsed.y).toLocaleString('id-ID')}`;
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        color: '#6E6259',
                        callback: (value) => 'Rp ' + Number(value).toLocaleString('id-ID')
                    },
                    grid: { color: 'rgba(36, 26, 21, 0.08)' }
                },
                x: {
                    ticks: { color: '#6E6259' },
                    grid: { display: false }
                }
            }
        }
    });
});
</script>
@endpush
