@extends('layouts.app')

@section('title', 'Prediksi Penjualan & Stok')
@section('header', 'Prediksi Penjualan & Peringatan Stok')

@section('content')
<div class="space-y-6" x-data="{ runningNhits: false }">
    {{-- Control Bar --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs flex flex-col xl:flex-row xl:items-end justify-between gap-4">
        <form method="GET" action="{{ route('manager.forecasts.index') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 flex-1">
            <div>
                <label for="horizon" class="block text-xs font-semibold text-ink mb-1">Horizon Proyeksi</label>
                <select id="horizon" name="horizon" onchange="this.form.submit()"
                        class="w-full min-h-11 rounded-xl border border-[#241A15]/20 px-3 py-2 text-sm bg-white text-ink">
                    <option value="30" @selected($horizon === 30)>30 Hari (Bulan Berikutnya)</option>
                    <option value="14" @selected($horizon === 14)>14 Hari Ke Depan</option>
                    <option value="7" @selected($horizon === 7)>7 Hari Ke Depan</option>
                </select>
            </div>

            <div>
                <label for="target" class="block text-xs font-semibold text-ink mb-1">Target Analisa</label>
                <select id="target" name="target" onchange="this.form.submit()"
                        class="w-full min-h-11 rounded-xl border border-[#241A15]/20 px-3 py-2 text-sm bg-white text-ink">
                    <option value="revenue" @selected($target === 'revenue')>Total Omzet Harian (IDR)</option>
                    @foreach ($ingredients as $ing)
                        <option value="ingredient:{{ $ing->id }}" @selected($target === 'ingredient:'.$ing->id)>
                            Bahan: {{ $ing->name }} ({{ $ing->unit }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="run_id" class="block text-xs font-semibold text-ink mb-1">Riwayat Eksekusi N-HiTS</label>
                <select id="run_id" name="run_id" onchange="this.form.submit()"
                        class="w-full min-h-11 rounded-xl border border-[#241A15]/20 px-3 py-2 text-sm bg-white text-ink">
                    @forelse ($runs as $run)
                        <option value="{{ $run->id }}" @selected($activeRun?->id === $run->id)>
                            {{ $run->run_code }} ({{ $run->run_at?->format('d/m H:i') }})
                        </option>
                    @empty
                        <option value="">Belum ada eksekusi N-HiTS</option>
                    @endforelse
                </select>
            </div>
        </form>

        <form method="POST"
              action="{{ route('manager.forecasts.run') }}"
              @submit="runningNhits = true"
              class="shrink-0">
            @csrf
            <input type="hidden" name="horizon_days" value="{{ $horizon }}">
            <button type="submit"
                    :disabled="runningNhits"
                    class="w-full sm:w-auto min-h-11 inline-flex items-center justify-center gap-2 px-5 rounded-xl bg-burgundy hover:bg-burgundy-dark disabled:opacity-60 text-[#FAF7F1] text-sm font-semibold transition-colors">
                <span x-text="runningNhits ? 'Menjalankan Prediksi {{ $horizon }} Hari...' : 'Perbarui Prediksi {{ $horizon }} Hari Sekarang'"></span>
            </button>
        </form>
    </div>

    {{-- Inference Loading Notice --}}
    <div x-show="runningNhits" x-cloak class="rounded-2xl bg-[#FAF7F1] border border-[#241A15]/15 p-5 space-y-2">
        <p class="text-xs font-semibold text-burgundy">
            Sedang menghitung prediksi penjualan &amp; kebutuhan stok {{ $horizon }} hari ke depan...
        </p>
        <p class="text-xs text-muted-mono">
            Sistem membaca histori transaksi terbaru, menghitung perkiraan beserta rentang wajarnya, mendeteksi potensi kekurangan stok, dan mengirim peringatan ke Pemilik.
        </p>
    </div>

    {{-- Accuracy Strip (Plain Language + Collapsible Technical Details) --}}
    @if ($activeRun)
        @php
            $accPct = $activeRun->wape !== null ? max(0, round(100 - ((float) $activeRun->wape * 100), 1)) : null;
        @endphp
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <x-stat-card
                label="Akurasi Prediksi Historis"
                :value="$accPct !== null ? '±'.$accPct.'%' : '—'"
                :badge="$accPct !== null && $accPct >= 88 ? 'Sangat Baik' : ($accPct !== null ? 'Cukup' : 'Belum Ada')"
                :badgeVariant="$accPct !== null && $accPct >= 88 ? 'success' : 'warning'">
                Rata-rata selisih harian: <span class="font-mono text-ink">{{ $activeRun->mae !== null ? 'Rp '.number_format((float) $activeRun->mae, 0, ',', '.') : '-' }}</span>
            </x-stat-card>

            <x-stat-card
                label="Status Keyakinan Prediksi"
                :value="match ($viewConfidenceStatus ?? ($hasLowConfidenceInView ? 'low_confidence' : 'high_confidence')) {
                    'low_confidence' => 'Rendah',
                    'medium_confidence' => 'Menengah',
                    default => 'Tinggi',
                }"
                :badge="match ($viewConfidenceStatus ?? ($hasLowConfidenceInView ? 'low_confidence' : 'high_confidence')) {
                    'low_confidence' => 'Wajib Review Owner',
                    'medium_confidence' => 'Pantau Volatilitas',
                    default => 'Terverifikasi',
                }"
                :badgeVariant="match ($viewConfidenceStatus ?? ($hasLowConfidenceInView ? 'low_confidence' : 'high_confidence')) {
                    'low_confidence' => 'danger',
                    'medium_confidence' => 'warning',
                    default => 'success',
                }">
                Berdasarkan kestabilan pola penjualan terbaru.
            </x-stat-card>

            <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs flex flex-col justify-between">
                <p class="text-xs font-semibold text-muted-mono">Detail Teknis Model</p>
                <details class="mt-2 text-xs text-muted-mono">
                    <summary class="font-semibold text-burgundy hover:underline select-none">Lihat detail teknis</summary>
                    <div class="mt-2 pt-2 border-t border-[#241A15]/10 space-y-1 font-mono text-xs">
                        <p>Model: <strong class="text-ink">{{ $activeRun->model_used }}</strong></p>
                        <p>Run: <strong class="text-ink">{{ $activeRun->run_code }}</strong></p>
                        <p>WAPE: <strong class="text-ink">{{ $activeRun->wape !== null ? number_format((float) $activeRun->wape * 100, 2).'%' : '-' }}</strong> &middot; MAPE: <strong class="text-ink">{{ $activeRun->mape !== null ? number_format((float) $activeRun->mape * 100, 2).'%' : '-' }}</strong></p>
                    </div>
                </details>
            </div>
        </div>
    @endif

    {{-- Quantile Fan Chart --}}
    <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 class="font-serif text-xl font-semibold text-ink">
                    {{ $selectedIngredient ? "Proyeksi Konsumsi {$selectedIngredient->name} ({$selectedIngredient->unit}) {$horizon} Hari" : "Realisasi vs Proyeksi Omzet N-HiTS {$horizon} Hari" }}
                </h2>
                <p class="text-xs text-muted-mono">
                    Garis solid hitam adalah aktual, garis putus burgundy adalah median <span class="font-mono">q50</span>, dan pita khaki adalah rentang kuantil <span class="font-mono">q10-q90</span>.
                </p>
            </div>
        </div>

        @if ($results->isEmpty())
            <div class="bg-[#FAF7F1] border border-[#241A15]/10 rounded-2xl p-8 text-center space-y-3">
                <p class="text-sm font-semibold text-ink">Belum ada eksekusi prediksi N-HiTS untuk periode bulan depan.</p>
                <p class="text-xs text-muted-mono max-w-md mx-auto">
                    Pastikan penjualan terbaru sudah tercatat, lalu klik tombol Olahan Analisa N-HiTS Sekarang di atas.
                </p>
            </div>
        @else
            <div class="h-72 sm:h-80">
                <canvas id="managerNhitsChart"
                        aria-label="Grafik kuantil N-HiTS q10 q50 q90 untuk {{ $selectedIngredient ? $selectedIngredient->name : 'Total Omzet' }} selama {{ $horizon }} hari"></canvas>
            </div>
        @endif
    </section>

    {{-- Next-Month Stock Alerts & AI Automation Status --}}
    @if ($activeAlerts->isNotEmpty())
        <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="font-serif text-xl font-semibold text-ink">
                        Status Peringatan Stok Bulan Depan &amp; Otomasi Agentic AI
                    </h2>
                    <p class="text-xs text-muted-mono">
                        Agentic AI membaca prediksi N-HiTS lalu menerbitkan peringatan stok dan draf PO ke halaman Pemilik untuk menunggu ACC sebelum email dikirim ke supplier.
                    </p>
                </div>
                <form method="POST" action="{{ route('manager.forecasts.evaluate-alerts') }}">
                    @csrf
                    <input type="hidden" name="forecast_run_id" value="{{ $activeRun?->id }}">
                    <button type="submit"
                            class="min-h-11 px-4 rounded-xl border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-xs font-semibold text-ink">
                        Evaluasi Peringatan Stok Bulan Depan
                    </button>
                </form>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach ($activeAlerts as $alert)
                    @php
                        $latestOrder = $alert->supplierOrders->sortByDesc('id')->first();
                    @endphp
                    <article class="rounded-xl border border-[#241A15]/12 bg-[#FAF7F1] p-4 space-y-2.5">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-semibold text-sm text-ink">{{ $alert->ingredient?->name }}</p>
                                <p class="font-mono text-[11px] text-muted-mono">
                                    {{ $alert->ingredient?->sku }} &middot; Mitra: {{ $alert->ingredient?->preferredSupplier?->name ?? '-' }}
                                </p>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $alert->severity === 'critical' ? 'bg-[#FFF1F2] text-[#9F1239] border border-[#FECDD3]' : 'bg-[#FFFBEB] text-[#92400E] border border-[#FDE68A]' }}">
                                {{ $alert->severity === 'critical' ? 'Kritis Segera' : 'Defisit Bulan Depan' }}
                            </span>
                        </div>

                        <div class="grid grid-cols-3 gap-2 text-xs">
                            <div>
                                <p class="text-muted-mono">Stok Saat Ini</p>
                                <p class="font-mono font-semibold text-ink tabular-nums">{{ number_format((float) $alert->current_stock_snapshot, 0, ',', '.') }} {{ $alert->ingredient?->unit }}</p>
                            </div>
                            <div>
                                <p class="text-muted-mono">Kebutuhan 30 Hr</p>
                                <p class="font-mono font-semibold text-burgundy tabular-nums">{{ number_format((float) $alert->projected_demand_30d, 0, ',', '.') }} {{ $alert->ingredient?->unit }}</p>
                            </div>
                            <div>
                                <p class="text-muted-mono">Est. Habis</p>
                                <p class="font-mono font-semibold text-[#9F1239] tabular-nums">{{ $alert->projected_stockout_date?->translatedFormat('d M Y') ?? '-' }}</p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 pt-1.5 border-t border-[#241A15]/10 text-[11px]">
                            <span class="px-2.5 py-0.5 rounded-full bg-[#ECFDF5] text-[#065F46] border border-[#A7F3D0] font-semibold">
                                Notifikasi Terkirim ke Pemilik ({{ $alert->notified_owner_at?->format('d/m H:i') ?? 'Baru' }})
                            </span>
                            @if ($latestOrder)
                                <span class="px-2.5 py-0.5 rounded-full bg-sand text-ink font-mono font-semibold">
                                    {{ $latestOrder->po_code }}: {{ str_replace('_', ' ', $latestOrder->status) }}
                                </span>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Full 30-Day Ingredient Projection Table --}}
    <section class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
        <div class="p-5 sm:px-6 border-b border-[#241A15]/10">
            <h2 class="font-serif text-xl font-semibold text-ink">
                Tabel Kecukupan Stok Bahan Baku ({{ $horizon }} Hari Ke Depan)
            </h2>
            <p class="text-xs text-muted-mono">Klik nama bahan untuk melihat kurva kuantil N-HiTS dan garis ambang ROP-nya.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-[#241A15]/10 text-sm">
                <thead class="bg-[#FAF7F1] font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">
                    <tr>
                        <th class="px-5 py-3 text-left">Bahan Baku</th>
                        <th class="px-5 py-3 text-right">Stok Saat Ini</th>
                        <th class="px-5 py-3 text-right">Proyeksi {{ $horizon }} Hr (q50)</th>
                        <th class="px-5 py-3 text-right">Batas Atas (q90)</th>
                        <th class="px-5 py-3 text-right">ROP Saran AI</th>
                        <th class="px-5 py-3 text-right">Est. Tanggal Habis</th>
                        <th class="px-5 py-3 text-left">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#241A15]/8 bg-ivory">
                    @forelse ($ingredientComparisons as $row)
                        @php
                            $ing = $row['ingredient'];
                            $isDeficit = $row['deficit_qty'] > 0 || (float) $ing->current_stock <= (float) $ing->reorder_point;
                        @endphp
                        <tr class="hover:bg-[#F3ECE0]/60 transition-colors">
                            <td class="px-5 py-3.5">
                                <a href="{{ route('manager.forecasts.index', ['horizon' => $horizon, 'target' => 'ingredient:'.$ing->id, 'run_id' => $activeRun?->id]) }}"
                                   class="font-semibold text-ink hover:text-burgundy hover:underline">
                                    {{ $ing->name }}
                                </a>
                                <p class="font-mono text-[11px] text-muted-mono">
                                    {{ $ing->sku }}
                                    @if ($ing->category === 'perishable' && $ing->shelf_life_days)
                                        &middot; Umur simpan {{ $ing->shelf_life_days }} hr
                                    @endif
                                </p>
                            </td>
                            <td class="px-5 py-3.5 text-right font-mono font-semibold tabular-nums {{ $isDeficit ? 'text-[#9F1239]' : 'text-ink' }}">
                                {{ number_format((float) $ing->current_stock, 0, ',', '.') }} {{ $ing->unit }}
                            </td>
                            <td class="px-5 py-3.5 text-right font-mono tabular-nums text-ink">
                                {{ number_format($row['total_q50'], 0, ',', '.') }} {{ $ing->unit }}
                            </td>
                            <td class="px-5 py-3.5 text-right font-mono tabular-nums text-muted-mono">
                                {{ number_format($row['total_q90'], 0, ',', '.') }} {{ $ing->unit }}
                            </td>
                            <td class="px-5 py-3.5 text-right font-mono tabular-nums text-ink">
                                {{ $row['rop_suggested'] !== null ? number_format($row['rop_suggested'], 0, ',', '.').' '.$ing->unit : '-' }}
                            </td>
                            <td class="px-5 py-3.5 text-right font-mono tabular-nums">
                                @if ($row['projected_stockout_date'])
                                    <span class="font-semibold {{ ($row['days_until_stockout'] ?? 99) <= 7 ? 'text-[#9F1239]' : 'text-ink' }}">
                                        {{ $row['projected_stockout_date']->translatedFormat('d M Y') }}
                                    </span>
                                    <span class="block text-[10px] text-muted-mono">~{{ $row['days_until_stockout'] }} hr</span>
                                @else
                                    <span class="text-[#065F46]">Aman</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if ($isDeficit)
                                        <x-badge variant="danger">Defisit {{ $horizon }} Hr</x-badge>
                                    @else
                                        <x-badge variant="success">Stok Cukup</x-badge>
                                    @endif

                                    @if ($row['confidence_status'] === 'low_confidence')
                                        <x-badge variant="warning">Keyakinan Rendah</x-badge>
                                    @elseif ($row['confidence_status'] === 'medium_confidence')
                                        <x-badge variant="neutral">Keyakinan Menengah</x-badge>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-8 text-center text-sm text-muted-mono">
                                Belum ada proyeksi bahan baku. Jalankan analisa N-HiTS untuk menghasilkan proyeksi 30 hari.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const ctx = document.getElementById('managerNhitsChart');
    if (!ctx || !window.Chart) return;

    const payload = @json($chartPayload);
    if (!payload.labels || payload.labels.length === 0) return;

    const isRevenue = @json($selectedIngredient === null);
    const unitLabel = @json($selectedIngredient?->unit ?? 'Rp');

    const datasets = [];
    if (Array.isArray(payload.historical) && payload.historical.some((v) => v !== null)) {
        datasets.push({
            label: isRevenue ? 'Aktual Historis (Rp)' : `Konsumsi Aktual 14 Hr (${unitLabel})`,
            data: payload.historical,
            borderColor: '#241A15',
            backgroundColor: '#241A15',
            borderWidth: 2.5,
            tension: 0.3,
            pointRadius: 2.5,
            spanGaps: false,
        });
    }

    datasets.push(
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
            label: 'Prediksi Median N-HiTS (q50)',
            data: payload.q50,
            borderColor: '#6B1D23',
            backgroundColor: '#6B1D23',
            borderWidth: 2.5,
            borderDash: [6, 4],
            tension: 0.3,
            pointRadius: 2.5,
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
    );

    if (!isRevenue && payload.rop_line !== null && payload.rop_line !== undefined) {
        datasets.push({
            label: `Ambang ROP Saran AI (${Math.round(payload.rop_line).toLocaleString('id-ID')} ${unitLabel})`,
            data: payload.labels.map(() => payload.rop_line),
            borderColor: '#D97706',
            backgroundColor: '#D97706',
            borderWidth: 1.8,
            borderDash: [8, 4],
            pointRadius: 0,
            fill: false,
        });
    }

    new window.Chart(ctx, {
        type: 'line',
        data: { labels: payload.labels, datasets },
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
                            const val = Math.round(context.parsed.y).toLocaleString('id-ID');
                            return isRevenue
                                ? `${context.dataset.label}: Rp ${val}`
                                : `${context.dataset.label}: ${val} ${unitLabel}`;
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        color: '#6E6259',
                        callback: (value) => isRevenue
                            ? 'Rp ' + Number(value).toLocaleString('id-ID')
                            : Number(value).toLocaleString('id-ID') + ' ' + unitLabel
                    },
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
