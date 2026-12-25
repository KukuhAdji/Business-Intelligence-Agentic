@extends('layouts.app')

@section('title', 'AI Executive Command Center')
@section('header', 'AI Executive Command Center')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start"
     x-data="ownerCommandConsole({
         executeUrl: '{{ route('owner.command-center.execute') }}',
         csrfToken: '{{ csrf_token() }}',
         initialCommand: @js($initialCommand),
         initialHistory: @js($sessions->map(fn ($s) => [
             'command_text' => $s->command_text,
             'reply_text' => $s->reply_text,
             'intent' => $s->intent,
             'status' => $s->status,
             'tool_steps' => $s->tool_steps ?? [],
             'execution_result' => $s->execution_result,
             'execution_ms' => $s->execution_ms,
             'created_at' => $s->created_at?->translatedFormat('d M Y H:i'),
         ])->values()->all())
     })"
     x-init="init()">

    {{-- Left Column (8/12): OwnerCommandConsole --}}
    <div class="lg:col-span-8 bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs flex flex-col min-h-[580px] lg:h-[720px]">
        <div class="px-5 py-4 border-b border-[#241A15]/10 bg-[#FAF7F1] rounded-t-2xl flex items-center justify-between gap-3">
            <div>
                <h2 class="font-serif text-xl font-semibold text-ink">Konsol Komando Eksekutif</h2>
                <p class="text-xs text-muted-mono">
                    Berikan instruksi bahasa alami untuk eksekusi PO ke mitra, kunci ruang kerja sama, aktifkan bundling promo, atau ubah guardrail.
                </p>
            </div>
            <span class="font-mono text-[10px] uppercase tracking-wider px-2.5 py-1 rounded-full bg-sand text-ink shrink-0">
                Otoritas Pemilik
            </span>
        </div>

        {{-- Command & Execution Proof Stream --}}
        <div x-ref="cmdScroll" class="flex-1 overflow-y-auto p-5 space-y-5">
            <template x-if="history.length === 0">
                <div class="bg-[#FAF7F1] border border-[#241A15]/10 rounded-2xl p-6 space-y-2 text-center">
                    <p class="text-sm font-semibold text-ink">Siap menerima instruksi bisnis Anda.</p>
                    <p class="text-xs text-muted-mono max-w-md mx-auto">
                        Pilih salah satu perintah kontekstual di bawah atau ketik instruksi Anda sendiri. Setiap langkah pemanggilan tool agen tampil transparan di sini.
                    </p>
                </div>
            </template>

            <template x-for="(item, idx) in history" :key="idx">
                <div class="space-y-3">
                    {{-- Owner Command Bubble --}}
                    <div class="flex justify-end">
                        <div class="bg-burgundy text-[#FAF7F1] rounded-2xl rounded-br-xs px-4 py-3 max-w-[85%] text-sm leading-relaxed">
                            <p x-text="item.command_text"></p>
                        </div>
                    </div>

                    {{-- Agent Tool Stream & Execution Proof Card --}}
                    <div class="flex justify-start">
                        <div class="bg-[#F6F1E7] text-ink border border-[#241A15]/12 rounded-2xl rounded-bl-xs p-4 max-w-[95%] w-full space-y-3">
                            <div class="flex items-center justify-between gap-2 text-[11px] font-mono text-muted-mono">
                                <span class="uppercase tracking-wider text-burgundy font-semibold" x-text="'Tool: ' + (item.intent || 'executive')"></span>
                                <span x-text="(item.execution_ms ? item.execution_ms + ' ms · ' : '') + (item.created_at || '')"></span>
                            </div>

                            {{-- Tool Steps --}}
                            <template x-if="item.tool_steps && item.tool_steps.length > 0">
                                <div class="bg-ivory/80 rounded-xl p-3 border border-[#241A15]/8 space-y-1">
                                    <template x-for="(st, sIdx) in item.tool_steps" :key="sIdx">
                                        <p class="font-mono text-[11px] text-muted-mono" x-text="(sIdx + 1) + '. ' + st"></p>
                                    </template>
                                </div>
                            </template>

                            <p class="text-sm text-ink leading-relaxed whitespace-pre-line" x-text="item.reply_text"></p>

                            {{-- Proof Card: Dispatched POs --}}
                            <template x-if="item.execution_result && item.execution_result.type === 'po_dispatch' && item.execution_result.orders && item.execution_result.orders.length > 0">
                                <div class="bg-ivory rounded-xl border border-[#A7F3D0] p-3.5 space-y-2 text-xs">
                                    <p class="font-mono text-[10px] uppercase tracking-wider font-bold text-[#065F46]">Bukti Eksekusi PO ke Mitra</p>
                                    <div class="overflow-x-auto">
                                        <table class="min-w-full text-xs">
                                            <thead>
                                                <tr class="text-left font-mono text-[10px] text-muted-mono border-b border-[#241A15]/10">
                                                    <th class="py-1.5 pr-3">Kode PO</th>
                                                    <th class="py-1.5 pr-3">Mitra Pemasok</th>
                                                    <th class="py-1.5 pr-3 text-right">Nilai</th>
                                                    <th class="py-1.5 text-right">Tautan</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-[#241A15]/8">
                                                <template x-for="ord in item.execution_result.orders" :key="ord.po_code">
                                                    <tr>
                                                        <td class="py-1.5 pr-3 font-mono font-bold text-ink" x-text="ord.po_code"></td>
                                                        <td class="py-1.5 pr-3 text-ink" x-text="ord.supplier_name"></td>
                                                        <td class="py-1.5 pr-3 text-right font-mono tabular-nums" x-text="ord.total_idr ? 'Rp ' + Number(ord.total_idr).toLocaleString('id-ID') : '-'"></td>
                                                        <td class="py-1.5 text-right space-x-2">
                                                            <template x-if="ord.pdf_storage_path">
                                                                <a :href="'/storage/' + ord.pdf_storage_path" target="_blank" class="font-semibold text-burgundy hover:underline">PDF</a>
                                                            </template>
                                                            <template x-if="ord.confirm_url">
                                                                <a :href="ord.confirm_url" target="_blank" class="font-semibold text-[#065F46] hover:underline">Link Mitra</a>
                                                            </template>
                                                        </td>
                                                    </tr>
                                                </template>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </template>

                            {{-- Proof Card: Partnership Room Lock --}}
                            <template x-if="item.execution_result && item.execution_result.type === 'partnership_lock'">
                                <div class="bg-[#ECFDF5] rounded-xl border border-[#A7F3D0] p-3.5 text-xs space-y-1 text-[#065F46]">
                                    <p class="font-mono text-[10px] uppercase tracking-wider font-bold">Bukti Penguncian Ruang Kerja Sama</p>
                                    <p class="font-semibold" x-text="item.execution_result.organization_name + ' · ' + item.execution_result.event_title"></p>
                                    <p class="font-mono" x-text="'Kode Booking: ' + item.execution_result.booking_code + ' · ' + item.execution_result.table + ' · ' + item.execution_result.schedule"></p>
                                </div>
                            </template>

                            {{-- Proof Card: Promo Bundling --}}
                            <template x-if="item.execution_result && item.execution_result.type === 'promo_bundle'">
                                <div class="bg-ivory rounded-xl border border-[#241A15]/14 p-3.5 text-xs space-y-1">
                                    <p class="font-mono text-[10px] uppercase tracking-wider font-bold text-burgundy">Promo Bundling Aktif di Katalog AI</p>
                                    <p class="font-semibold text-ink" x-text="item.execution_result.bundle.bundle_title"></p>
                                    <p class="font-mono text-muted-mono" x-text="'Harga: Rp ' + Number(item.execution_result.bundle.bundle_price_idr).toLocaleString('id-ID') + ' · Margin: ' + item.execution_result.bundle.margin_pct + '%'"></p>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </template>

            <div x-show="loading" x-cloak class="flex justify-start">
                <div class="bg-[#F6F1E7] border border-[#241A15]/12 rounded-2xl px-4 py-3 font-mono text-[11px] text-muted-mono">
                    Executive Command Agent sedang memvalidasi guardrail dan mengeksekusi perintah...
                </div>
            </div>
        </div>

        {{-- Quick Contextual Prompts & Input Bar --}}
        <div class="p-4 border-t border-[#241A15]/10 bg-ivory rounded-b-2xl space-y-3">
            <div class="flex flex-wrap gap-2">
                @foreach ($quickPrompts as $qp)
                    <button type="button"
                            @click="runQuick(@js($qp))"
                            class="min-h-10 px-3 rounded-full bg-sand/75 hover:bg-burgundy hover:text-[#FAF7F1] border border-[#241A15]/12 text-ink text-xs font-medium text-left transition-colors">
                        {{ \Illuminate\Support\Str::limit($qp, 72) }}
                    </button>
                @endforeach
            </div>

            <form @submit.prevent="submitCommand()" class="flex flex-col sm:flex-row gap-2">
                <label for="owner-command-input" class="sr-only">Tulis perintah bisnis ke Agentic AI</label>
                <input id="owner-command-input"
                       type="text"
                       x-model="commandInput"
                       :disabled="loading"
                       placeholder="Contoh: Eksekusi semua PO stok bulan depan dan suruh AI hubungi mitra pemasoknya sekarang..."
                       class="flex-1 min-h-12 rounded-xl bg-white border border-[#241A15]/20 px-4 py-2.5 text-sm text-ink placeholder:text-muted-mono/65 focus:border-burgundy">
                <button type="submit"
                        :disabled="loading || !commandInput.trim()"
                        class="min-h-12 px-6 rounded-xl bg-burgundy hover:bg-burgundy-dark disabled:opacity-50 text-[#FAF7F1] text-sm font-semibold shrink-0 transition-colors">
                    Perintahkan AI
                </button>
            </form>
            <p x-show="errorMsg" x-cloak class="text-xs font-medium text-[#9F1239]" x-text="errorMsg"></p>
        </div>
    </div>

    {{-- Right Column (4/12): Live Decision Context Snapshot --}}
    <aside class="lg:col-span-4 space-y-4">
        <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="font-serif text-lg font-semibold text-ink">Peringatan Stok Aktif</h2>
                <a href="{{ route('owner.stock-alerts.index') }}" class="text-xs font-semibold text-burgundy hover:underline">Kelola</a>
            </div>
            @forelse ($pendingAlerts as $alert)
                @php $po = $alert->supplierOrders->sortByDesc('id')->first(); @endphp
                <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/10 p-3 text-xs space-y-1">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-semibold text-ink">{{ $alert->ingredient?->name }}</span>
                        <span class="font-mono text-[10px] font-bold text-[#9F1239]">{{ $po?->po_code ?? $alert->alert_code }}</span>
                    </div>
                    <p class="font-mono text-[11px] text-muted-mono tabular-nums">
                        Stok {{ number_format((float) $alert->current_stock_snapshot, 0, ',', '.') }} vs 30hr {{ number_format((float) $alert->projected_demand_30d, 0, ',', '.') }} {{ $alert->ingredient?->unit }}
                    </p>
                </div>
            @empty
                <p class="text-xs text-muted-mono">Tidak ada peringatan stok tertunda.</p>
            @endforelse
        </section>

        <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="font-serif text-lg font-semibold text-ink">Proposal Kerja Sama</h2>
                <a href="{{ route('owner.decisions.index') }}" class="text-xs font-semibold text-burgundy hover:underline">Detail</a>
            </div>
            @forelse ($pendingPartnerships as $inq)
                <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/10 p-3 text-xs space-y-1">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-mono font-bold text-burgundy">{{ $inq->inquiry_code }}</span>
                        <span class="font-mono font-semibold text-ink">{{ number_format((float) ($inq->fit_score ?? 0), 0) }}/100</span>
                    </div>
                    <p class="font-semibold text-ink">{{ $inq->organization_name }}</p>
                    <p class="text-muted-mono">{{ $inq->event_title }} &middot; {{ $inq->guests_estimate }} org</p>
                </div>
            @empty
                <p class="text-xs text-muted-mono">Tidak ada proposal kerja sama menunggu keputusan.</p>
            @endforelse
        </section>

        <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs space-y-2.5">
            <h2 class="font-serif text-lg font-semibold text-ink">Batas Guardrail Aktif</h2>
            <dl class="divide-y divide-[#241A15]/8 text-xs">
                @foreach ($rules as $rule)
                    @php $val = is_array($rule->value) ? collect($rule->value)->first() : $rule->value; @endphp
                    <div class="py-2 flex items-center justify-between gap-2">
                        <dt class="text-muted-mono">{{ $rule->label }}</dt>
                        <dd class="font-mono font-semibold text-ink shrink-0 tabular-nums">
                            @if (str_contains($rule->key, 'idr'))
                                Rp {{ number_format((int) $val, 0, ',', '.') }}
                            @elseif (str_contains($rule->key, 'pct'))
                                {{ $val }}%
                            @else
                                {{ $val }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>
    </aside>
</div>
@endsection

@push('scripts')
<script>
function ownerCommandConsole(config) {
    return {
        loading: false,
        errorMsg: '',
        commandInput: '',
        history: Array.isArray(config.initialHistory) ? config.initialHistory : [],
        init() {
            this.scrollToBottom();
            if (config.initialCommand && config.initialCommand.trim() !== '') {
                this.commandInput = config.initialCommand.trim();
                this.submitCommand();
            }
        },
        runQuick(text) {
            this.commandInput = text;
            this.submitCommand();
        },
        async submitCommand() {
            const cmd = this.commandInput.trim();
            if (!cmd || this.loading) return;
            this.errorMsg = '';
            this.loading = true;
            this.commandInput = '';
            this.scrollToBottom();

            try {
                const res = await fetch(config.executeUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': config.csrfToken
                    },
                    body: JSON.stringify({ command: cmd })
                });
                const data = await res.json();
                if (!res.ok) {
                    this.errorMsg = data.message || 'Perintah tidak dapat diproses.';
                    this.commandInput = cmd;
                    return;
                }
                this.history.push({
                    command_text: cmd,
                    reply_text: data.reply_text,
                    intent: data.intent,
                    status: data.status,
                    tool_steps: data.tool_steps || [],
                    execution_result: data.execution_result || null,
                    execution_ms: data.execution_ms || null,
                    created_at: data.created_at || 'Baru saja'
                });
            } catch (e) {
                this.errorMsg = 'Koneksi ke Executive Command Agent terputus. Coba kirim ulang.';
                this.commandInput = cmd;
            } finally {
                this.loading = false;
                this.scrollToBottom();
            }
        },
        scrollToBottom() {
            this.$nextTick(() => {
                if (this.$refs.cmdScroll) {
                    this.$refs.cmdScroll.scrollTop = this.$refs.cmdScroll.scrollHeight;
                }
            });
        }
    };
}
</script>
@endpush
