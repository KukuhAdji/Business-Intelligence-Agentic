@extends('layouts.app')

@section('title', 'Audit Log Permanen')
@section('header', 'Audit Log Permanen (Read-Only)')

@section('content')
<div class="space-y-6" x-data="{ inspectLog: null }">

    {{-- Read-Only Notice --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h2 class="font-serif text-xl font-semibold text-ink">Jejak Audit Agen &amp; Keputusan Pengguna</h2>
            <p class="text-xs sm:text-sm text-muted-mono mt-1">
                Seluruh pemanggilan tool agen AI dan keputusan manusia dicatat permanen (hanya baca, tanpa fitur ubah/hapus).
            </p>
        </div>
        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold bg-parchment text-ink border border-[#241A15]/15 shrink-0">
            <svg class="w-4 h-4 text-muted-mono" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
            </svg>
            <span>Mode Hanya Baca (Immutable)</span>
        </span>
    </div>

    {{-- SLA Summary Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
            <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">Total Catatan Audit</p>
            <p class="text-2xl font-bold text-ink mt-1 font-mono tabular-nums">{{ number_format($slaStats['total_logs']) }}</p>
        </div>
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
            <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">Rata-rata Eksekusi</p>
            <p class="text-2xl font-bold text-ink mt-1 font-mono tabular-nums">{{ number_format($slaStats['avg_execution_ms']) }} <span class="text-sm font-normal text-muted-mono">ms</span></p>
        </div>
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
            <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">Kepatuhan SLA (&lt; 60 detik)</p>
            <p class="text-2xl font-bold text-emerald-700 mt-1 font-mono tabular-nums">{{ $slaStats['sla_compliant_pct'] }}%</p>
        </div>
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
            <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">Diblokir Guardrail</p>
            <p class="text-2xl font-bold text-rose-700 mt-1 font-mono tabular-nums">{{ $slaStats['blocked_count'] }}</p>
        </div>
    </div>

    {{-- Filter Bar --}}
    <form method="GET" action="{{ route('audit-logs.index') }}"
          class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end shadow-xs">
        <div>
            <label class="block text-xs font-semibold text-muted-mono mb-1">Nama Tool</label>
            <select name="tool_name" class="w-full rounded-xl border border-[#241A15]/20 bg-white text-ink text-sm">
                <option value="">Semua Tool</option>
                @foreach($toolOptions as $tool)
                    <option value="{{ $tool }}" @selected($filters['tool_name'] === $tool)>{{ $tool }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold text-muted-mono mb-1">Aktor</label>
            <select name="actor_type" class="w-full rounded-xl border border-[#241A15]/20 bg-white text-ink text-sm">
                <option value="all" @selected($filters['actor_type'] === 'all')>Semua Aktor</option>
                <option value="agent" @selected($filters['actor_type'] === 'agent')>Agen AI</option>
                <option value="user" @selected($filters['actor_type'] === 'user')>Pengguna (Owner/Manager)</option>
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold text-muted-mono mb-1">Tingkat (Tier)</label>
            <select name="tier" class="w-full rounded-xl border border-[#241A15]/20 bg-white text-ink text-sm">
                <option value="all" @selected($filters['tier'] === 'all')>Semua Tier</option>
                <option value="1" @selected($filters['tier'] === '1')>Tingkat 1</option>
                <option value="2" @selected($filters['tier'] === '2')>Tingkat 2</option>
                <option value="3" @selected($filters['tier'] === '3')>Tingkat 3</option>
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold text-muted-mono mb-1">Status</label>
            <select name="status" class="w-full rounded-xl border border-[#241A15]/20 bg-white text-ink text-sm">
                <option value="all" @selected($filters['status'] === 'all')>Semua Status</option>
                <option value="success" @selected($filters['status'] === 'success')>Success</option>
                <option value="blocked" @selected($filters['status'] === 'blocked')>Blocked</option>
                <option value="failed" @selected($filters['status'] === 'failed')>Failed</option>
                <option value="pending" @selected($filters['status'] === 'pending')>Pending</option>
            </select>
        </div>

        <div class="grid grid-cols-2 gap-2">
            <div>
                <label class="block text-xs font-semibold text-muted-mono mb-1">Dari</label>
                <input type="date" name="date_from" value="{{ $filters['date_from'] }}" class="w-full rounded-xl border border-[#241A15]/20 bg-white text-ink text-xs">
            </div>
            <div>
                <label class="block text-xs font-semibold text-muted-mono mb-1">Sampai</label>
                <input type="date" name="date_to" value="{{ $filters['date_to'] }}" class="w-full rounded-xl border border-[#241A15]/20 bg-white text-ink text-xs">
            </div>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="flex-1 px-4 py-2 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#F6F1E7] text-sm font-semibold cursor-pointer transition">
                Filter
            </button>
            <a href="{{ route('audit-logs.index') }}" class="px-3 py-2 rounded-xl border border-[#241A15]/20 bg-ivory hover:bg-sand/60 text-ink text-sm font-medium transition">
                Reset
            </a>
        </div>
    </form>

    {{-- Read-Only Table --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-xs sm:text-sm">
                <thead class="bg-parchment/80 border-b border-[#241A15]/10 font-mono text-[11px] uppercase tracking-wider text-muted-mono">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold">Waktu (WIB)</th>
                        <th class="px-4 py-3 text-left font-semibold">Nama Tool</th>
                        <th class="px-4 py-3 text-left font-semibold">Aktor</th>
                        <th class="px-4 py-3 text-center font-semibold">Tier</th>
                        <th class="px-4 py-3 text-right font-semibold">Durasi / SLA</th>
                        <th class="px-4 py-3 text-center font-semibold">Status</th>
                        <th class="px-4 py-3 text-right font-semibold">Inspeksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#241A15]/8">
                    @forelse($logs as $log)
                        @php
                            $statusClass = match ($log->status) {
                                'success' => 'bg-emerald-100 text-emerald-800',
                                'blocked' => 'bg-amber-100 text-amber-900',
                                'failed' => 'bg-rose-100 text-rose-800',
                                default => 'bg-stone-100 text-stone-700',
                            };
                            $slaOk = $log->execution_ms === null || $log->execution_ms < 60000;
                            $logJsonPayload = [
                                'id' => $log->id,
                                'tool_name' => $log->tool_name,
                                'actor' => $log->actor_type === 'agent' ? 'Agen AI' : ($log->actor?->name ?? 'User #'.$log->actor_id),
                                'tier' => $log->tier,
                                'status' => $log->status,
                                'execution_ms' => $log->execution_ms,
                                'created_at' => $log->created_at?->toDateTimeString(),
                                'input_summary' => $log->input_summary ?? [],
                                'output_summary' => $log->output_summary ?? [],
                            ];
                        @endphp
                        <tr class="hover:bg-parchment/50 transition-colors">
                            <td class="px-4 py-3 whitespace-nowrap text-muted-mono font-mono text-xs tabular-nums">
                                {{ $log->created_at?->translatedFormat('d M Y H:i:s') ?? '-' }}
                            </td>
                            <td class="px-4 py-3 font-mono font-semibold text-ink text-xs">
                                {{ $log->tool_name }}
                            </td>
                            <td class="px-4 py-3">
                                @if($log->actor_type === 'agent')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-sand text-ink">
                                        Agen AI
                                    </span>
                                @else
                                    <span class="font-medium text-ink">{{ $log->actor?->name ?? 'User #'.$log->actor_id }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-parchment text-ink border border-[#241A15]/10">
                                    T{{ $log->tier }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <span class="font-mono text-xs font-semibold text-ink tabular-nums">
                                    {{ $log->execution_ms !== null ? number_format($log->execution_ms).' ms' : '-' }}
                                </span>
                                @if($log->execution_ms !== null)
                                    <span class="ml-1 inline-flex px-1.5 py-0.5 rounded text-[10px] font-semibold {{ $slaOk ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                                        {{ $slaOk ? 'SLA < 60d' : '> 60d' }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold uppercase {{ $statusClass }}">
                                    {{ $log->status }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <button type="button"
                                        @click='inspectLog = @json($logJsonPayload)'
                                        class="px-3 py-1 rounded-lg border border-[#241A15]/20 bg-ivory hover:bg-sand/60 text-ink text-xs font-semibold cursor-pointer transition">
                                    Inspeksi JSON
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-stone-500">
                                Belum ada catatan audit yang sesuai dengan filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($logs->hasPages())
            <div class="px-4 py-3 border-t border-stone-200 bg-stone-50/50">
                {{ $logs->links() }}
            </div>
        @endif
    </div>

    {{-- JSON Inspector Modal --}}
    <div x-show="inspectLog" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#1B130F]/65 backdrop-blur-xs"
         @keydown.escape.window="inspectLog = null">
        <div class="bg-ivory rounded-2xl border border-[#241A15]/15 shadow-xl max-w-2xl w-full max-h-[85vh] flex flex-col overflow-hidden"
             @click.away="inspectLog = null">
            <div class="px-5 py-4 border-b border-[#241A15]/10 flex items-center justify-between bg-parchment/80">
                <div>
                    <h3 class="font-serif text-lg font-semibold text-ink" x-text="'Inspektor JSON — ' + (inspectLog?.tool_name || '')"></h3>
                    <p class="font-mono text-xs text-muted-mono tabular-nums" x-text="(inspectLog?.actor || '') + ' • ' + (inspectLog?.created_at || '')"></p>
                </div>
                <button type="button" @click="inspectLog = null" class="p-1.5 rounded-lg text-muted-mono hover:bg-[#241A15]/10 hover:text-ink cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <div class="p-5 overflow-y-auto space-y-4 text-xs">
                <div>
                    <p class="font-mono text-[11px] font-bold uppercase tracking-wider text-muted-mono mb-1.5">Input Summary</p>
                    <pre class="bg-[#241A15] text-amber-100 p-3.5 rounded-xl overflow-x-auto font-mono leading-relaxed"
                         x-text="JSON.stringify(inspectLog?.input_summary || {}, null, 2)"></pre>
                </div>
                <div>
                    <p class="font-mono text-[11px] font-bold uppercase tracking-wider text-muted-mono mb-1.5">Output Summary</p>
                    <pre class="bg-[#241A15] text-emerald-200 p-3.5 rounded-xl overflow-x-auto font-mono leading-relaxed"
                         x-text="JSON.stringify(inspectLog?.output_summary || {}, null, 2)"></pre>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
