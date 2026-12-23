@extends('layouts.app')

@section('title', 'Pusat Persetujuan HITL')
@section('header', 'Pusat Persetujuan (Human-in-the-Loop)')

@section('content')
<div class="space-y-6"
     x-data="approvalCenter(@js($proposals), {{ $selectedId ? (int) $selectedId : 'null' }})">

    {{-- Top Header & Proactive Ops Scan Trigger --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <h2 class="font-serif text-xl font-semibold text-ink">Antrean Persetujuan Terpadu</h2>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-900 tabular-nums">
                    {{ $counts['pending'] }} Menunggu
                </span>
            </div>
            <p class="text-xs sm:text-sm text-muted-mono mt-1">
                Tinjau usulan PO, Promo Bundling, Kemitraan, dan Reservasi dari agen AI.
                Batas Guardrail aktif: Plafon PO <strong class="font-mono text-ink tabular-nums">Rp {{ number_format($plafonPoIdr, 0, ',', '.') }}</strong>
                &bull; Margin Promo Min. <strong class="font-mono text-ink tabular-nums">{{ number_format($minPromoMarginPct, 1) }}%</strong>.
            </p>
        </div>

        <form method="POST" action="{{ route('approvals.scan') }}" class="shrink-0">
            @csrf
            <button type="submit"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#F6F1E7] text-sm font-semibold shadow-xs transition cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <span>Pindai Stok &amp; Omzet (Simulasi Agen)</span>
            </button>
        </form>
    </div>

    {{-- Summary Strip --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
            <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">Menunggu Persetujuan</p>
            <p class="text-2xl font-bold text-ink mt-1 tabular-nums">{{ $counts['pending'] }}</p>
        </div>
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
            <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">Hard-Gate Tingkat 3 (Owner)</p>
            <p class="text-2xl font-bold text-rose-700 mt-1 tabular-nums">{{ $counts['tier3_pending'] }}</p>
        </div>
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
            <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">Eskalasi Low Confidence</p>
            <p class="text-2xl font-bold text-amber-700 mt-1 tabular-nums">{{ $counts['low_confidence'] }}</p>
        </div>
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
            <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">Disetujui / Dieksekusi</p>
            <p class="text-2xl font-bold text-emerald-700 mt-1 tabular-nums">{{ $counts['executed'] }}</p>
        </div>
    </div>

    {{-- Filter Bar --}}
    <form method="GET" action="{{ route('approvals.index') }}"
          class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end shadow-xs">
        <div>
            <label class="block text-xs font-semibold text-muted-mono mb-1">Status</label>
            <select name="status" class="w-full rounded-xl border border-[#241A15]/20 bg-white text-ink text-sm focus:border-burgundy focus:ring-burgundy/20">
                <option value="pending_approval" @selected($filters['status'] === 'pending_approval')>Menunggu Persetujuan</option>
                <option value="approved" @selected($filters['status'] === 'approved')>Disetujui</option>
                <option value="executed" @selected($filters['status'] === 'executed')>Dieksekusi</option>
                <option value="rejected" @selected($filters['status'] === 'rejected')>Ditolak</option>
                <option value="all" @selected($filters['status'] === 'all')>Semua Status</option>
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold text-muted-mono mb-1">Tipe Usulan</label>
            <select name="type" class="w-full rounded-xl border border-[#241A15]/20 bg-white text-ink text-sm focus:border-burgundy focus:ring-burgundy/20">
                <option value="all" @selected($filters['type'] === 'all')>Semua Tipe</option>
                <option value="po" @selected($filters['type'] === 'po')>Purchase Order (PO)</option>
                <option value="promo" @selected($filters['type'] === 'promo')>Promo &amp; Bundling</option>
                <option value="partnership" @selected($filters['type'] === 'partnership')>Kemitraan</option>
                <option value="reservation" @selected($filters['type'] === 'reservation')>Reservasi</option>
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold text-muted-mono mb-1">Tingkat Risiko</label>
            <select name="tier" class="w-full rounded-xl border border-[#241A15]/20 bg-white text-ink text-sm focus:border-burgundy focus:ring-burgundy/20">
                <option value="all" @selected($filters['tier'] === 'all')>Semua Tier</option>
                <option value="3" @selected($filters['tier'] === '3')>Tingkat 3 (Khusus Owner)</option>
                <option value="2" @selected($filters['tier'] === '2')>Tingkat 2 (Manager / Owner)</option>
                <option value="1" @selected($filters['tier'] === '1')>Tingkat 1 (Otomatis)</option>
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold text-muted-mono mb-1">Reliabilitas Forecast</label>
            <select name="confidence" class="w-full rounded-xl border border-[#241A15]/20 bg-white text-ink text-sm focus:border-burgundy focus:ring-burgundy/20">
                <option value="all" @selected($filters['confidence'] === 'all')>Semua Level</option>
                <option value="low_confidence" @selected($filters['confidence'] === 'low_confidence')>Low Confidence / Eskalasi Gate</option>
            </select>
        </div>

        <div class="flex gap-2">
            <button type="submit"
                    class="flex-1 px-4 py-2 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#F6F1E7] text-sm font-semibold transition cursor-pointer">
                Terapkan
            </button>
            <a href="{{ route('approvals.index') }}"
               class="px-3 py-2 rounded-xl border border-[#241A15]/20 bg-ivory hover:bg-sand/60 text-ink text-sm font-medium transition">
                Reset
            </a>
        </div>
    </form>

    {{-- Split View: Queue List + Side Detail Panel --}}
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        {{-- Queue List --}}
        <div class="xl:col-span-7 space-y-3">
            @forelse($proposals as $item)
                <button type="button"
                        @click="selectProposal({{ $item['id'] }})"
                        :class="selectedId === {{ $item['id'] }} ? 'ring-2 ring-burgundy/50 border-burgundy/40 bg-sand/30' : 'border-[#241A15]/10 bg-ivory hover:border-[#241A15]/25'"
                        class="w-full text-left rounded-2xl border p-4 transition shadow-xs cursor-pointer block">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="font-mono text-xs font-bold text-ink bg-parchment border border-[#241A15]/10 px-2 py-0.5 rounded-md tabular-nums">
                                {{ $item['proposal_code'] }}
                            </span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-sand text-ink">
                                {{ $item['type_label'] }}
                            </span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $item['tier'] >= 3 ? 'bg-rose-100 text-rose-800' : ($item['tier'] === 2 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800') }}">
                                Tingkat {{ $item['tier'] }}
                            </span>
                            @if($item['is_low_confidence'])
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                                    Low Confidence (Gate)
                                </span>
                            @endif
                        </div>

                        @php
                            $statusBadge = match ($item['status']) {
                                'pending_approval' => 'bg-amber-100 text-amber-900',
                                'approved', 'executed' => 'bg-emerald-100 text-emerald-800',
                                'rejected' => 'bg-rose-100 text-rose-800',
                                default => 'bg-sand text-ink',
                            };
                            $statusLabel = match ($item['status']) {
                                'pending_approval' => 'Menunggu',
                                'approved' => 'Disetujui',
                                'executed' => 'Dieksekusi',
                                'rejected' => 'Ditolak',
                                default => $item['status'],
                            };
                        @endphp
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $statusBadge }}">
                            {{ $statusLabel }}
                        </span>
                    </div>

                    <h3 class="text-sm sm:text-base font-bold text-ink">{{ $item['title'] }}</h3>
                    @if($item['summary'])
                        <p class="text-xs sm:text-sm text-muted-mono mt-1 line-clamp-2">{{ $item['summary'] }}</p>
                    @endif

                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-[11px] text-muted-mono">
                        <span class="tabular-nums">Dibuat: {{ $item['created_at'] ?? '-' }}</span>
                        <div class="flex items-center gap-3">
                            @if($item['requires_owner'] && $item['status'] === 'pending_approval' && !$item['can_decide'])
                                <span class="text-rose-700 font-semibold">Memerlukan Persetujuan Owner</span>
                            @endif
                            @if($item['latency_ms'])
                                <span class="font-mono tabular-nums">Latensi agen: {{ $item['latency_ms'] }} ms</span>
                            @endif
                        </div>
                    </div>
                </button>
            @empty
                <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-8 text-center">
                    <p class="text-sm font-semibold text-ink">Tidak ada usulan yang cocok dengan filter saat ini.</p>
                    <p class="text-xs text-muted-mono mt-1">Klik "Pindai Stok &amp; Omzet (Simulasi Agen)" atau ubah filter status.</p>
                </div>
            @endforelse
        </div>

        {{-- Right Slide/Sticky Detail Panel --}}
        <div class="xl:col-span-5 xl:sticky xl:top-20">
            <template x-if="selected">
                <div class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-sm overflow-hidden">
                    {{-- Panel Header --}}
                    <div class="p-5 border-b border-[#241A15]/10 bg-parchment/70">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-mono text-xs font-bold text-ink bg-ivory border border-[#241A15]/15 px-2.5 py-1 rounded-lg tabular-nums"
                                  x-text="selected.proposal_code"></span>
                            <div class="flex items-center gap-1.5">
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold"
                                      :class="selected.tier >= 3 ? 'bg-rose-100 text-rose-800' : (selected.tier === 2 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800')"
                                      x-text="'Tingkat ' + selected.tier"></span>
                                <template x-if="selected.is_low_confidence">
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-100 text-rose-800">
                                        Low Confidence
                                    </span>
                                </template>
                            </div>
                        </div>
                        <h3 class="font-serif text-xl font-semibold text-ink mt-2" x-text="selected.title"></h3>
                        <p class="text-xs text-muted-mono mt-0.5" x-text="selected.type_label"></p>
                    </div>

                    <div class="p-5 space-y-5">
                        {{-- Hard-Gate Tier 3 Banner for Store Manager --}}
                        <template x-if="selected.status === 'pending_approval' && !selected.can_decide">
                            <div class="rounded-xl bg-rose-50 border border-rose-200 p-3.5 text-xs sm:text-sm text-rose-900 flex items-start gap-2.5">
                                <svg class="w-5 h-5 text-rose-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                </svg>
                                <div>
                                    <p class="font-bold">Memerlukan Persetujuan Owner (Hard-Gate Tingkat 3)</p>
                                    <p class="text-xs text-rose-800 mt-0.5">
                                        Anda masuk sebagai Store Manager. Usulan PO, keputusan final kemitraan, atau eskalasi Forecast Reliability Gate hanya dapat disetujui/ditolak oleh Owner.
                                    </p>
                                </div>
                            </div>
                        </template>

                        {{-- Summary --}}
                        <div>
                            <h4 class="text-xs font-bold uppercase tracking-wider text-stone-500 mb-1.5">Alasan & Ringkasan Agen</h4>
                            <p class="text-sm text-stone-700 leading-relaxed" x-text="selected.summary || 'Tidak ada ringkasan tambahan.'"></p>
                        </div>

                        {{-- Supporting Evidence: PO --}}
                        <template x-if="selected.proposal_type === 'po'">
                            <div class="space-y-3">
                                <h4 class="text-xs font-bold uppercase tracking-wider text-stone-500">Bukti Data Stok & Pemasok</h4>
                                <div class="rounded-xl border border-stone-200 overflow-hidden">
                                    <table class="w-full text-xs">
                                        <thead class="bg-stone-50 text-stone-600 border-b border-stone-200">
                                            <tr>
                                                <th class="px-3 py-2 text-left font-semibold">Bahan</th>
                                                <th class="px-3 py-2 text-right font-semibold">Stok / ROP</th>
                                                <th class="px-3 py-2 text-right font-semibold">Qty PO</th>
                                                <th class="px-3 py-2 text-right font-semibold">Subtotal</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-stone-100">
                                            <template x-for="(item, idx) in selected.evidence_items" :key="idx">
                                                <tr>
                                                    <td class="px-3 py-2">
                                                        <p class="font-semibold text-espresso-900" x-text="item.name"></p>
                                                        <p class="text-[11px] text-stone-500" x-text="'Pemasok: ' + item.supplier_name"></p>
                                                    </td>
                                                    <td class="px-3 py-2 text-right">
                                                        <span class="font-semibold text-rose-700"
                                                              x-text="item.current_stock !== null ? formatNumber(item.current_stock) : '-'"></span>
                                                        <span class="text-stone-400">/</span>
                                                        <span class="text-stone-600"
                                                              x-text="item.reorder_point !== null ? formatNumber(item.reorder_point) : '-'"></span>
                                                        <span class="text-[10px] text-stone-400 block" x-text="item.unit"></span>
                                                    </td>
                                                    <td class="px-3 py-2 text-right font-semibold text-espresso-900"
                                                        x-text="formatNumber(item.quantity) + ' ' + item.unit"></td>
                                                    <td class="px-3 py-2 text-right font-semibold text-espresso-900"
                                                        x-text="formatIdr(item.subtotal_idr)"></td>
                                                </tr>
                                            </template>
                                        </tbody>
                                        <tfoot class="bg-stone-50 border-t border-stone-200">
                                            <tr>
                                                <td colspan="3" class="px-3 py-2 text-right font-bold text-stone-700">Total Estimasi PO</td>
                                                <td class="px-3 py-2 text-right font-bold text-espresso-900"
                                                    x-text="formatIdr(selected.effective_payload?.total_idr || 0)"></td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                        </template>

                        {{-- Supporting Evidence: Promo --}}
                        <template x-if="selected.proposal_type === 'promo'">
                            <div class="rounded-xl border border-stone-200 bg-stone-50/70 p-3.5 space-y-2 text-xs">
                                <h4 class="font-bold uppercase tracking-wider text-stone-500">Bukti Margin & Harga Promo</h4>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <span class="text-stone-500">Harga Bundle:</span>
                                        <p class="font-bold text-espresso-900" x-text="formatIdr(selected.effective_payload?.bundle_price_idr || 0)"></p>
                                    </div>
                                    <div>
                                        <span class="text-stone-500">Estimasi Margin:</span>
                                        <p class="font-bold"
                                           :class="(selected.effective_payload?.estimated_margin_pct || 0) >= {{ $minPromoMarginPct }} ? 'text-emerald-700' : 'text-rose-700'"
                                           x-text="(selected.effective_payload?.estimated_margin_pct ?? '-') + '%'"></p>
                                    </div>
                                </div>
                            </div>
                        </template>

                        {{-- Supporting Evidence: Partnership / Reservation --}}
                        <template x-if="selected.proposal_type !== 'po' && selected.proposal_type !== 'promo'">
                            <div class="rounded-xl border border-stone-200 bg-stone-50/70 p-3.5 space-y-2 text-xs">
                                <h4 class="font-bold uppercase tracking-wider text-stone-500">Detail Payload</h4>
                                <pre class="text-[11px] text-stone-700 whitespace-pre-wrap font-mono bg-white p-2.5 rounded-lg border border-stone-200"
                                     x-text="JSON.stringify(selected.effective_payload, null, 2)"></pre>
                            </div>
                        </template>

                        {{-- Decision Info if Already Decided --}}
                        <template x-if="selected.status !== 'pending_approval'">
                            <div class="rounded-xl border p-3.5 text-xs space-y-1.5"
                                 :class="selected.status === 'rejected' ? 'bg-rose-50 border-rose-200 text-rose-900' : 'bg-emerald-50 border-emerald-200 text-emerald-900'">
                                <p class="font-bold">
                                    Status: <span class="uppercase" x-text="selected.status"></span>
                                </p>
                                <p x-show="selected.decider_name" x-text="'Diputuskan oleh: ' + selected.decider_name + ' (' + (selected.decided_at || '-') + ')'"></p>
                                <template x-if="selected.rejection_reason">
                                    <p class="mt-1"><strong>Alasan Penolakan:</strong> <span x-text="selected.rejection_reason"></span></p>
                                </template>
                                <template x-if="selected.print_po_url">
                                    <div class="pt-2">
                                        <a :href="selected.print_po_url"
                                           target="_blank"
                                           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-burgundy text-[#F6F1E7] font-semibold hover:bg-burgundy-dark transition">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                                            </svg>
                                            <span>Cetak / Unduh Draf PO</span>
                                        </a>
                                    </div>
                                </template>
                            </div>
                        </template>

                        {{-- Action Buttons (Only when pending & user has authority) --}}
                        <template x-if="selected.status === 'pending_approval' && selected.can_decide">
                            <div class="space-y-4 pt-2 border-t border-stone-200">
                                <div class="flex flex-wrap gap-2">
                                    <form method="POST" :action="selected.approve_url" class="flex-1">
                                        @csrf
                                        <button type="submit"
                                                class="w-full px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition cursor-pointer">
                                            Approve
                                        </button>
                                    </form>

                                    <button type="button"
                                            @click="activeForm = (activeForm === 'edit' ? null : 'edit')"
                                            class="px-4 py-2.5 rounded-xl bg-amber-100 hover:bg-amber-200 text-amber-900 text-sm font-semibold transition cursor-pointer">
                                        Edit & Approve
                                    </button>

                                    <button type="button"
                                            @click="activeForm = (activeForm === 'reject' ? null : 'reject')"
                                            class="px-4 py-2.5 rounded-xl bg-rose-100 hover:bg-rose-200 text-rose-800 text-sm font-semibold transition cursor-pointer">
                                        Reject
                                    </button>
                                </div>

                                {{-- Edit & Approve Form --}}
                                <form x-show="activeForm === 'edit'" x-cloak method="POST" :action="selected.edit_approve_url"
                                      class="rounded-xl border border-amber-200 bg-amber-50/60 p-4 space-y-3">
                                    @csrf
                                    @method('PATCH')
                                    <p class="text-xs font-bold text-amber-900">Ubah Nilai Sebelum Menyetujui</p>

                                    <template x-if="selected.proposal_type === 'po'">
                                        <div class="space-y-2">
                                            <template x-for="(item, idx) in selected.evidence_items" :key="idx">
                                                <div>
                                                    <label class="block text-xs font-medium text-stone-700 mb-1"
                                                           x-text="item.name + ' (' + item.unit + ')'"></label>
                                                    <input type="number"
                                                           :name="'quantities[' + idx + ']'"
                                                           :value="item.quantity"
                                                           min="1"
                                                           required
                                                           class="w-full rounded-lg border-stone-300 text-sm focus:border-amber-500 focus:ring-amber-500">
                                                </div>
                                            </template>
                                        </div>
                                    </template>

                                    <template x-if="selected.proposal_type === 'promo'">
                                        <div class="grid grid-cols-2 gap-2">
                                            <div>
                                                <label class="block text-xs font-medium text-stone-700 mb-1">Harga Bundle (IDR)</label>
                                                <input type="number"
                                                       name="bundle_price_idr"
                                                       :value="selected.effective_payload?.bundle_price_idr || 35000"
                                                       min="1000"
                                                       class="w-full rounded-lg border-stone-300 text-sm">
                                            </div>
                                            <div>
                                                <label class="block text-xs font-medium text-stone-700 mb-1">Estimasi Margin (%)</label>
                                                <input type="number"
                                                       step="0.1"
                                                       name="estimated_margin_pct"
                                                       :value="selected.effective_payload?.estimated_margin_pct || 40"
                                                       min="0"
                                                       max="100"
                                                       class="w-full rounded-lg border-stone-300 text-sm">
                                            </div>
                                        </div>
                                    </template>

                                    <template x-if="selected.proposal_type === 'partnership_reply'">
                                        <div>
                                            <label class="block text-xs font-medium text-stone-700 mb-1">Draf Pesan Balasan</label>
                                            <textarea name="draft_message" rows="3"
                                                      class="w-full rounded-lg border-stone-300 text-xs"
                                                      x-text="selected.effective_payload?.draft_message || ''"></textarea>
                                        </div>
                                    </template>

                                    <div>
                                        <label class="block text-xs font-medium text-stone-700 mb-1">Catatan Perubahan (Opsional)</label>
                                        <input type="text" name="notes" placeholder="Misal: disesuaikan dengan kapasitas gudang"
                                               class="w-full rounded-lg border-stone-300 text-sm">
                                    </div>

                                    <button type="submit"
                                            class="w-full px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold cursor-pointer">
                                        Simpan Perubahan & Setujui
                                    </button>
                                </form>

                                {{-- Reject Form --}}
                                <form x-show="activeForm === 'reject'" x-cloak method="POST" :action="selected.reject_url"
                                      class="rounded-xl border border-rose-200 bg-rose-50/60 p-4 space-y-3">
                                    @csrf
                                    <div>
                                        <label class="block text-xs font-bold text-rose-900 mb-1">
                                            Alasan Penolakan (Wajib — Disimpan ke Memori Agen)
                                        </label>
                                        <textarea name="rejection_reason"
                                                  rows="3"
                                                  required
                                                  minlength="5"
                                                  placeholder="Jelaskan alasan penolakan agar agen AI tidak mengulangi rekomendasi serupa..."
                                                  class="w-full rounded-lg border-rose-300 text-sm focus:border-rose-500 focus:ring-rose-500"></textarea>
                                    </div>
                                    <button type="submit"
                                            class="w-full px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-sm font-semibold cursor-pointer">
                                        Konfirmasi Tolak Usulan
                                    </button>
                                </form>
                            </div>
                        </template>
                    </div>
                </div>
            </template>

            <template x-if="!selected">
                <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-8 text-center text-sm text-muted-mono shadow-xs">
                    Pilih salah satu usulan di sebelah kiri untuk melihat detail bukti data dan tombol aksi.
                </div>
            </template>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function approvalCenter(proposals, initialId) {
    return {
        proposals: proposals,
        selectedId: initialId,
        activeForm: null,
        get selected() {
            return this.proposals.find(p => p.id === this.selectedId) || null;
        },
        selectProposal(id) {
            this.selectedId = id;
            this.activeForm = null;
        },
        formatIdr(value) {
            return 'Rp ' + Number(value || 0).toLocaleString('id-ID');
        },
        formatNumber(value) {
            return Number(value || 0).toLocaleString('id-ID');
        }
    };
}
</script>
@endpush
