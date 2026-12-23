@extends('layouts.app')

@section('title', 'Peramalan Stok & Omzet')
@section('header', 'Peramalan Stok & Omzet (Fitur 1)')

@section('content')
<div class="space-y-6">
    {{-- Filter Bar & Trigger Button --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs flex flex-col lg:flex-row lg:items-end justify-between gap-4">
        <form method="GET" action="{{ route('forecasts.index') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 flex-1">
            <div>
                <label for="horizon" class="block text-xs font-semibold text-muted-mono mb-1">Horizon Peramalan</label>
                <select id="horizon" name="horizon" onchange="this.form.submit()"
                        class="w-full rounded-xl border border-[#241A15]/20 px-3 py-2 text-sm bg-white text-ink focus:border-burgundy outline-none">
                    <option value="7" @selected($horizon === 7)>7 Hari Ke Depan</option>
                    <option value="14" @selected($horizon === 14)>14 Hari Ke Depan</option>
                </select>
            </div>

            <div>
                <label for="target" class="block text-xs font-semibold text-muted-mono mb-1">Target Peramalan</label>
                <select id="target" name="target" onchange="this.form.submit()"
                        class="w-full rounded-xl border border-[#241A15]/20 px-3 py-2 text-sm bg-white text-ink focus:border-burgundy outline-none">
                    <option value="revenue" @selected($target === 'revenue')>Total Omzet Harian (IDR)</option>
                    @foreach($ingredients as $ing)
                        <option value="ingredient:{{ $ing->id }}" @selected($target === 'ingredient:'.$ing->id)>
                            Bahan: {{ $ing->name }} ({{ $ing->unit }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="run_id" class="block text-xs font-semibold text-muted-mono mb-1">Riwayat Run</label>
                <select id="run_id" name="run_id" onchange="this.form.submit()"
                        class="w-full rounded-xl border border-[#241A15]/20 px-3 py-2 text-sm bg-white text-ink focus:border-burgundy outline-none">
                    @forelse($runs as $run)
                        <option value="{{ $run->id }}" @selected($activeRun?->id === $run->id)>
                            {{ $run->run_code }} ({{ $run->run_at?->format('d/m H:i') }})
                        </option>
                    @empty
                        <option value="">Belum ada data run</option>
                    @endforelse
                </select>
            </div>
        </form>

        <form method="POST" action="{{ route('forecasts.run') }}" class="shrink-0">
            @csrf
            <input type="hidden" name="horizon_days" value="{{ $horizon }}">
            <button type="submit"
                    class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#F6F1E7] text-sm font-semibold transition cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
                <span>Jalankan Peramalan Terbaru</span>
            </button>
        </form>
    </div>

    {{-- Model Metrics & Reliability Gate Banner --}}
    @if($activeRun)
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
                <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">Model Terpilih</p>
                <p class="mt-1 text-sm font-bold text-ink">{{ $activeRun->model_used }}</p>
                <p class="mt-0.5 text-[11px] text-muted-mono">Kode: <span class="font-mono">{{ $activeRun->run_code }}</span></p>
            </div>

            <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
                <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">WAPE (Error Persentase)</p>
                <p class="mt-1 text-xl font-bold text-ink font-mono tabular-nums">
                    {{ $activeRun->wape !== null ? number_format((float) $activeRun->wape * 100, 2).'%' : '-' }}
                </p>
                <p class="mt-0.5 text-[11px] text-muted-mono">Weighted Absolute Percentage Error</p>
            </div>

            <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
                <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">MAE (Rata-rata Deviasi)</p>
                <p class="mt-1 text-xl font-bold text-ink font-mono tabular-nums">
                    {{ $activeRun->mae !== null ? 'Rp '.number_format((float) $activeRun->mae, 0, ',', '.') : '-' }}
                </p>
                <p class="mt-0.5 text-[11px] text-muted-mono">Mean Absolute Error</p>
            </div>

            <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
                <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">Status Kepercayaan</p>
                <div class="mt-1.5">
                    @if($hasLowConfidenceInView)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-200">
                            Keyakinan Rendah (Reliability Gate)
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                            Keyakinan Tinggi
                        </span>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Forecast Chart --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
            <div>
                <h2 class="font-serif text-lg sm:text-xl font-semibold text-ink">
                    Kurva Kuantil {{ $selectedIngredient ? "Kebutuhan {$selectedIngredient->name} ({$selectedIngredient->unit})" : 'Omzet Harian (IDR)' }}
                </h2>
                <p class="text-xs text-muted-mono">Menampilkan proyeksi {{ $horizon }} hari dengan pita interval kepercayaan <span class="font-mono">q10–q90</span>.</p>
            </div>
        </div>

        @if($results->isEmpty())
            <div class="rounded-xl bg-parchment border border-[#241A15]/10 p-6 text-center text-sm text-muted-mono">
                Belum ada data hasil peramalan untuk target dan run yang dipilih.
            </div>
        @else
            <div class="h-72">
                <canvas id="forecastTargetChart"></canvas>
            </div>
        @endif
    </div>

    {{-- Ingredient ROP Comparison Table --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
        <div class="p-5 sm:px-6 border-b border-[#241A15]/10 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="font-serif text-lg font-semibold text-ink">Perbandingan ROP, Stok Saat Ini &amp; Kebutuhan Harian Prediksi</h2>
                <p class="text-xs text-muted-mono">Evaluasi kecukupan stok bahan baku untuk {{ $horizon }} hari ke depan.</p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-[#241A15]/10 text-sm">
                <thead class="bg-parchment/80 font-mono text-[11px] font-semibold uppercase tracking-wider text-muted-mono">
                    <tr>
                        <th class="px-5 py-3 text-left">Bahan Baku</th>
                        <th class="px-5 py-3 text-right">Stok Saat Ini</th>
                        <th class="px-5 py-3 text-right">ROP Saat Ini</th>
                        <th class="px-5 py-3 text-right">ROP Saran AI</th>
                        <th class="px-5 py-3 text-right">Kebutuhan / Hari (q50)</th>
                        <th class="px-5 py-3 text-right">Estimasi Habis</th>
                        <th class="px-5 py-3 text-left">Kepercayaan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#241A15]/8 bg-ivory">
                    @forelse($ingredientComparisons as $row)
                        @php
                            $ing = $row['ingredient'];
                            $isCritical = (float) $ing->current_stock <= (float) $ing->reorder_point;
                        @endphp
                        <tr class="hover:bg-parchment/50 transition-colors">
                            <td class="px-5 py-3.5">
                                <a href="{{ route('forecasts.index', ['horizon' => $horizon, 'target' => 'ingredient:'.$ing->id, 'run_id' => $activeRun?->id]) }}"
                                   class="font-semibold text-ink hover:text-burgundy hover:underline">
                                    {{ $ing->name }}
                                </a>
                                <p class="font-mono text-xs text-muted-mono">{{ $ing->sku }}</p>
                            </td>
                            <td class="px-5 py-3.5 text-right font-mono font-semibold tabular-nums {{ $isCritical ? 'text-rose-700' : 'text-ink' }}">
                                {{ number_format((float) $ing->current_stock, 0, ',', '.') }} {{ $ing->unit }}
                            </td>
                            <td class="px-5 py-3.5 text-right font-mono tabular-nums text-muted-mono">
                                {{ number_format((float) $ing->reorder_point, 0, ',', '.') }} {{ $ing->unit }}
                            </td>
                            <td class="px-5 py-3.5 text-right font-mono font-medium tabular-nums text-ink">
                                {{ $row['rop_suggested'] !== null ? number_format($row['rop_suggested'], 0, ',', '.').' '.$ing->unit : '-' }}
                            </td>
                            <td class="px-5 py-3.5 text-right font-mono tabular-nums text-ink">
                                {{ number_format($row['avg_daily_demand'], 1, ',', '.') }} {{ $ing->unit }}/hr
                            </td>
                            <td class="px-5 py-3.5 text-right font-mono tabular-nums">
                                @if($row['days_until_stockout'] !== null)
                                    <span class="font-semibold {{ $row['days_until_stockout'] <= 3 ? 'text-rose-700' : 'text-ink' }}">
                                        ~{{ $row['days_until_stockout'] }} hari
                                    </span>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="px-5 py-3.5">
                                @if($row['confidence_status'] === 'low_confidence')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-rose-100 text-rose-800">
                                        Keyakinan Rendah (Reliability Gate)
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                                        Tinggi
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-6 text-center text-muted-mono">
                                Belum ada hasil peramalan per bahan baku pada run ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Forecast Runs History --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
        <div class="p-5 sm:px-6 border-b border-[#241A15]/10">
            <h2 class="font-serif text-lg font-semibold text-ink">Riwayat Eksekusi Peramalan (<code class="font-mono text-xs bg-sand/70 px-1.5 py-0.5 rounded">forecast_runs</code>)</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-[#241A15]/10 text-sm">
                <thead class="bg-parchment/80 font-mono text-[11px] font-semibold uppercase tracking-wider text-muted-mono">
                    <tr>
                        <th class="px-5 py-3 text-left">Kode Run</th>
                        <th class="px-5 py-3 text-left">Waktu</th>
                        <th class="px-5 py-3 text-left">Model</th>
                        <th class="px-5 py-3 text-right">Horizon</th>
                        <th class="px-5 py-3 text-right">WAPE</th>
                        <th class="px-5 py-3 text-left">Kepercayaan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#241A15]/8 bg-ivory">
                    @forelse($runs as $run)
                        <tr class="hover:bg-parchment/50 transition-colors {{ $activeRun?->id === $run->id ? 'bg-sand/45' : '' }}">
                            <td class="px-5 py-3 font-mono text-xs font-semibold text-ink">
                                <a href="{{ route('forecasts.index', ['horizon' => $horizon, 'target' => $target, 'run_id' => $run->id]) }}" class="hover:text-burgundy hover:underline">
                                    {{ $run->run_code }}
                                </a>
                            </td>
                            <td class="px-5 py-3 text-muted-mono tabular-nums">{{ $run->run_at?->format('d M Y H:i') }}</td>
                            <td class="px-5 py-3 font-mono text-xs text-ink">{{ $run->model_used }}</td>
                            <td class="px-5 py-3 text-right font-mono tabular-nums text-ink">{{ $run->horizon_days }} hr</td>
                            <td class="px-5 py-3 text-right font-mono tabular-nums text-ink">{{ $run->wape !== null ? number_format((float) $run->wape * 100, 2).'%' : '-' }}</td>
                            <td class="px-5 py-3">
                                @if($run->confidence_status === 'low_confidence')
                                    <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-rose-100 text-rose-800">
                                        Keyakinan Rendah (Reliability Gate)
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                                        {{ $run->confidence_status }}
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-6 text-center text-muted-mono">Belum ada riwayat peramalan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const ctx = document.getElementById('forecastTargetChart');
    if (!ctx || !window.Chart) return;

    const payload = @json($chartPayload);
    if (!payload.labels || payload.labels.length === 0) return;

    const isRevenue = @json($selectedIngredient === null);
    const unitLabel = @json($selectedIngredient?->unit ?? 'Rp');

    new window.Chart(ctx, {
        type: 'line',
        data: {
            labels: payload.labels,
            datasets: [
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
                },
                {
                    label: 'Prediksi Median (q50)',
                    data: payload.q50,
                    borderColor: '#6B1D23',
                    backgroundColor: '#6B1D23',
                    borderWidth: 2.5,
                    tension: 0.3,
                    pointRadius: 3,
                    fill: false,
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
                    ticks: { color: '#6E6259' },
                    grid: { display: false }
                }
            }
        }
    });
});
</script>
@endpush
