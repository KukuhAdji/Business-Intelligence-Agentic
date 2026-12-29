@extends('layouts.app')

@section('title', 'Audit Log Permanen')
@section('header', 'Jejak Audit Permanen (Immutable)')

@section('content')
<div class="space-y-6" x-data="{ inspectLog: null }">
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h2 class="font-serif text-xl font-semibold text-ink">Akuntabilitas Agen AI &amp; Eksekusi Keputusan</h2>
            <p class="text-xs sm:text-sm text-muted-mono mt-0.5">
                Dilindungi trigger PostgreSQL append-only pada Supabase. Catatan tidak dapat diubah maupun dihapus oleh peran mana pun.
            </p>
        </div>
        <span class="inline-flex items-center px-3 py-1.5 rounded-full text-xs font-semibold bg-sand text-ink border border-[#241A15]/15 shrink-0">
            Mode Hanya Baca (Immutable)
        </span>
    </div>

    {{-- 4 SLA & Guardrail Metrics --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
            <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">Total Catatan Audit</p>
            <p class="text-2xl font-bold text-ink mt-1.5 font-mono tabular-nums">{{ number_format($slaStats['total_logs']) }}</p>
        </div>
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
            <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">Rata-rata Eksekusi</p>
            <p class="text-2xl font-bold text-ink mt-1.5 font-mono tabular-nums">{{ number_format($slaStats['avg_execution_ms']) }} <span class="text-sm font-normal text-muted-mono">ms</span></p>
        </div>
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
            <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">Kepatuhan SLA (&lt; 30 dtk)</p>
            <p class="text-2xl font-bold text-[#065F46] mt-1.5 font-mono tabular-nums">{{ $slaStats['sla_compliant_pct'] }}%</p>
        </div>
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
            <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.14em] text-muted-mono">Diblokir Guardrail</p>
            <p class="text-2xl font-bold text-[#9F1239] mt-1.5 font-mono tabular-nums">{{ $slaStats['blocked_count'] }}</p>
        </div>
    </div>

    {{-- Responsive Filter Bar --}}
    <form method="GET" action="{{ route('owner.audit-log.index') }}"
          class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end shadow-xs">
        <div class="lg:col-span-2">
            <label for="f_tool" class="block text-xs font-semibold text-ink mb-1">Nama Tool</label>
            <select id="f_tool" name="tool_name" class="w-full min-h-11 rounded-xl border border-[#241A15]/20 bg-white px-3 text-xs text-ink">
                <option value="">Semua Tool</option>
                @foreach ($toolOptions as $tool)
                    <option value="{{ $tool }}" @selected($filters['tool_name'] === $tool)>{{ $tool }}</option>
                @endforeach
            </select>
        </div>

        <div class="lg:col-span-2">
            <label for="f_actor" class="block text-xs font-semibold text-ink mb-1">Aktor</label>
            <select id="f_actor" name="actor_type" class="w-full min-h-11 rounded-xl border border-[#241A15]/20 bg-white px-3 text-xs text-ink">
                <option value="all" @selected($filters['actor_type'] === 'all')>Semua Aktor</option>
                <option value="agent" @selected($filters['actor_type'] === 'agent')>Agen AI</option>
                <option value="user" @selected($filters['actor_type'] === 'user')>Pemilik / Manager</option>
            </select>
        </div>

        <div class="lg:col-span-1">
            <label for="f_tier" class="block text-xs font-semibold text-ink mb-1">Tier</label>
            <select id="f_tier" name="tier" class="w-full min-h-11 rounded-xl border border-[#241A15]/20 bg-white px-2.5 text-xs text-ink">
                <option value="all" @selected($filters['tier'] === 'all')>Semua</option>
                <option value="1" @selected($filters['tier'] === '1')>T1</option>
                <option value="2" @selected($filters['tier'] === '2')>T2</option>
                <option value="3" @selected($filters['tier'] === '3')>T3</option>
            </select>
        </div>

        <div class="lg:col-span-1">
            <label for="f_status" class="block text-xs font-semibold text-ink mb-1">Status</label>
            <select id="f_status" name="status" class="w-full min-h-11 rounded-xl border border-[#241A15]/20 bg-white px-2.5 text-xs text-ink">
                <option value="all" @selected($filters['status'] === 'all')>Semua</option>
                <option value="success" @selected($filters['status'] === 'success')>Success</option>
                <option value="partial" @selected($filters['status'] === 'partial')>Partial</option>
                <option value="blocked" @selected($filters['status'] === 'blocked')>Blocked</option>
                <option value="failed" @selected($filters['status'] === 'failed')>Failed</option>
            </select>
        </div>

        <div class="lg:col-span-2">
            <label for="f_from" class="block text-xs font-semibold text-ink mb-1">Dari Tanggal</label>
            <input id="f_from" type="date" name="date_from" value="{{ $filters['date_from'] }}" class="w-full min-h-11 rounded-xl border border-[#241A15]/20 bg-white px-3 text-xs text-ink">
        </div>

        <div class="lg:col-span-2">
            <label for="f_to" class="block text-xs font-semibold text-ink mb-1">Sampai Tanggal</label>
            <input id="f_to" type="date" name="date_to" value="{{ $filters['date_to'] }}" class="w-full min-h-11 rounded-xl border border-[#241A15]/20 bg-white px-3 text-xs text-ink">
        </div>

        <div class="lg:col-span-2 flex gap-2">
            <button type="submit" class="flex-1 min-h-11 px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold">
                Filter
            </button>
            <a href="{{ route('owner.audit-log.index') }}" class="min-h-11 inline-flex items-center px-3 rounded-xl border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-xs font-semibold text-ink">
                Reset
            </a>
        </div>
    </form>

    {{-- Read-Only Audit Table --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-xs sm:text-sm">
                <thead class="bg-[#FAF7F1] border-b border-[#241A15]/10 font-mono text-[10px] uppercase tracking-[0.14em] text-muted-mono">
                    <tr>
                        <th class="px-4 py-3 text-left">Waktu (WIB)</th>
                        <th class="px-4 py-3 text-left">Nama Tool</th>
                        <th class="px-4 py-3 text-left">Aktor</th>
                        <th class="px-4 py-3 text-center">Tier</th>
                        <th class="px-4 py-3 text-right">Durasi</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-right">Inspeksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#241A15]/8">
                    @forelse ($logs as $log)
                        @php
                            $statusClass = match ($log->status) {
                                'success' => 'bg-[#ECFDF5] text-[#065F46]',
                                'blocked' => 'bg-[#FFFBEB] text-[#92400E]',
                                'failed' => 'bg-[#FFF1F2] text-[#9F1239]',
                                default => 'bg-sand text-ink',
                            };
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
                        <tr class="hover:bg-[#F3ECE0]/60 transition-colors">
                            <td class="px-4 py-3 whitespace-nowrap font-mono text-xs text-muted-mono tabular-nums">
                                {{ $log->created_at?->translatedFormat('d M Y H:i:s') ?? '-' }}
                            </td>
                            <td class="px-4 py-3 font-mono font-semibold text-xs text-ink">{{ $log->tool_name }}</td>
                            <td class="px-4 py-3">
                                @if ($log->actor_type === 'agent')
                                    <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-sand text-ink">Agen AI</span>
                                @else
                                    <span class="font-medium text-ink">{{ $log->actor?->name ?? 'User #'.$log->actor_id }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center font-mono text-xs">T{{ $log->tier }}</td>
                            <td class="px-4 py-3 text-right font-mono text-xs font-semibold text-ink tabular-nums">
                                {{ $log->execution_ms !== null ? number_format($log->execution_ms).' ms' : '-' }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold uppercase {{ $statusClass }}">{{ $log->status }}</span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <button type="button"
                                        @click="inspectLog = @js($logJsonPayload)"
                                        class="min-h-9 px-3 rounded-lg border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-ink text-xs font-semibold">
                                    Inspeksi JSON
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-sm text-muted-mono">
                                Belum ada catatan audit yang sesuai dengan filter saat ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($logs->hasPages())
            <div class="px-4 py-3 border-t border-[#241A15]/10">
                {{ $logs->links() }}
            </div>
        @endif
    </div>

    {{-- ImmutableJsonInspector Modal --}}
    <div x-show="inspectLog" x-cloak
         role="dialog"
         aria-modal="true"
         aria-label="Inspektor JSON Audit Log"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#1B130F]/65 backdrop-blur-xs"
         @keydown.escape.window="inspectLog = null">
        <div class="bg-ivory rounded-2xl border border-[#241A15]/15 shadow-xl max-w-2xl w-full max-h-[85vh] flex flex-col overflow-hidden"
             @click.away="inspectLog = null">
            <div class="px-5 py-4 border-b border-[#241A15]/10 flex items-center justify-between bg-[#FAF7F1]">
                <div>
                    <h3 class="font-serif text-lg font-semibold text-ink" x-text="'Inspektor JSON : ' + (inspectLog?.tool_name || '')"></h3>
                    <p class="font-mono text-xs text-muted-mono tabular-nums" x-text="(inspectLog?.actor || '') + ' · ' + (inspectLog?.created_at || '')"></p>
                </div>
                <button type="button" @click="inspectLog = null" aria-label="Tutup inspektor JSON"
                        class="min-h-11 min-w-11 inline-flex items-center justify-center rounded-xl text-muted-mono hover:bg-sand hover:text-ink">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <div class="p-5 overflow-y-auto space-y-4 text-xs">
                <div>
                    <p class="font-mono text-[10px] font-bold uppercase tracking-wider text-muted-mono mb-1.5">Input Summary</p>
                    <pre class="bg-[#241A15] text-[#F6F1E7] p-3.5 rounded-xl overflow-x-auto font-mono leading-relaxed"
                         x-text="JSON.stringify(inspectLog?.input_summary || {}, null, 2)"></pre>
                </div>
                <div>
                    <p class="font-mono text-[10px] font-bold uppercase tracking-wider text-muted-mono mb-1.5">Output Summary</p>
                    <pre class="bg-[#241A15] text-[#C9B294] p-3.5 rounded-xl overflow-x-auto font-mono leading-relaxed"
                         x-text="JSON.stringify(inspectLog?.output_summary || {}, null, 2)"></pre>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
