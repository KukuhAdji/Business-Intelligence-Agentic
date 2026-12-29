@extends('layouts.app')

@section('title', 'Asisten AI Operasional')
@section('header', 'Asisten AI Operasional')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.css" crossorigin="anonymous">
<style>
    @keyframes mgrFadeSlide {
        from { opacity: 0; transform: translateY(8px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .mgr-enter {
        animation: mgrFadeSlide 0.26s cubic-bezier(0.16, 1, 0.3, 1) both;
    }
    .mgr-shell {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 1.25rem;
        align-items: stretch;
    }
    @media (min-width: 1024px) {
        .mgr-shell {
            grid-template-columns: minmax(0, 1fr) 296px;
            height: calc(100vh - 118px);
            min-height: 560px;
            max-height: calc(100vh - 118px);
            overflow: hidden;
        }
        .mgr-console-card,
        .mgr-context-rail {
            height: 100%;
            min-height: 0;
        }
        .mgr-context-rail {
            overflow-y: auto;
            padding-right: 2px;
        }
    }
    .mgr-console-card {
        display: flex;
        flex-direction: row;
        overflow: hidden;
        min-height: 600px;
    }
    .mgr-history-pane {
        width: 232px;
        flex-shrink: 0;
        display: flex;
        flex-direction: column;
        min-height: 0;
        background: #F4EFE6;
        border-right: 1px solid rgba(36, 26, 21, 0.1);
    }
    .mgr-chat-main {
        flex: 1 1 auto;
        min-width: 0;
        min-height: 0;
        display: flex;
        flex-direction: column;
    }
    .mgr-scroll-area {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
        overscroll-behavior: contain;
        scroll-behavior: smooth;
    }
    .mgr-scroll-area::-webkit-scrollbar,
    .mgr-context-rail::-webkit-scrollbar {
        width: 6px;
    }
    .mgr-scroll-area::-webkit-scrollbar-thumb,
    .mgr-context-rail::-webkit-scrollbar-thumb {
        background: rgba(36, 26, 21, 0.16);
        border-radius: 999px;
    }
    .mgr-prose {
        font-family: "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, sans-serif;
        font-size: 0.91rem;
        line-height: 1.7;
        color: #1F1713;
        overflow-wrap: anywhere;
    }
    .mgr-prose > *:first-child { margin-top: 0; }
    .mgr-prose > *:last-child { margin-bottom: 0; }
    .mgr-prose h1, .mgr-prose h2, .mgr-prose h3, .mgr-prose h4 {
        font-weight: 700;
        color: #1A120E;
        margin-top: 1rem;
        margin-bottom: 0.35rem;
        line-height: 1.35;
    }
    .mgr-prose h2 { font-size: 1.02rem; }
    .mgr-prose h3 { font-size: 0.94rem; }
    .mgr-prose p { margin: 0.5rem 0; }
    .mgr-prose ul, .mgr-prose ol { margin: 0.45rem 0; padding-left: 1.3rem; }
    .mgr-prose ul { list-style-type: disc; }
    .mgr-prose ol { list-style-type: decimal; }
    .mgr-prose li { margin: 0.25rem 0; }
    .mgr-prose strong { font-weight: 700; color: #140D0A; }
    .mgr-prose code {
        font-family: "JetBrains Mono", ui-monospace, monospace;
        font-size: 0.78rem;
        background: rgba(36, 26, 21, 0.06);
        padding: 0.12rem 0.38rem;
        border-radius: 0.35rem;
    }
    .mgr-prose pre {
        background: #201713;
        color: #FAF7F1;
        padding: 0.85rem 1rem;
        border-radius: 0.75rem;
        overflow-x: auto;
        margin: 0.7rem 0;
        font-size: 0.78rem;
    }
    .mgr-prose pre code { background: transparent; color: inherit; padding: 0; }
    .mgr-prose .mgr-table-wrap {
        width: 100%;
        overflow-x: auto;
        margin: 0.75rem 0;
        border: 1px solid rgba(36, 26, 21, 0.12);
        border-radius: 0.75rem;
        background: #FFFFFF;
    }
    .mgr-prose table { width: 100%; border-collapse: collapse; font-size: 0.81rem; }
    .mgr-prose th, .mgr-prose td {
        border-bottom: 1px solid rgba(36, 26, 21, 0.08);
        padding: 0.5rem 0.7rem;
        text-align: left;
        vertical-align: top;
    }
    .mgr-prose tr:last-child td { border-bottom: none; }
    .mgr-prose th {
        background: #FAF7F1;
        font-weight: 600;
        font-size: 0.72rem;
        color: #5C4B42;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }
    .mgr-prose blockquote {
        border-left: 2.5px solid #6E1E2B;
        padding-left: 0.85rem;
        margin: 0.65rem 0;
        color: #5C4B42;
    }
    .mgr-prose .katex-display {
        margin: 0.75rem 0;
        padding: 0.7rem 0.9rem;
        background: #FFFFFF;
        border: 1px solid rgba(36, 26, 21, 0.1);
        border-radius: 0.75rem;
        overflow-x: auto;
    }
</style>
@endpush

@section('content')
<div class="mgr-shell"
     x-data="managerAssistantApp({
        threads: @js($threads),
        quickPrompts: @js($quickPrompts),
        initialMessage: @js($initialMessage),
        chatUrl: '{{ route('manager.assistant.chat') }}',
        renameUrlBase: '{{ url('/manager/asisten-ai/threads') }}',
        csrfToken: '{{ csrf_token() }}'
     })"
     x-init="init()">

    {{-- Main Multi-Thread Chat Workspace --}}
    <div class="mgr-console-card relative rounded-2xl border border-[#241A15]/12 bg-ivory shadow-sm">
        {{-- Thread History Pane --}}
        <aside x-show="historyOpen"
               x-transition:enter="transition ease-out duration-200"
               x-transition:enter-start="opacity-0 -translate-x-2"
               x-transition:enter-end="opacity-100 translate-x-0"
               class="mgr-history-pane max-md:absolute max-md:inset-y-0 max-md:left-0 max-md:z-30 max-md:shadow-xl">
            <div class="p-3 border-b border-[#241A15]/10 flex items-center gap-2">
                <button type="button"
                        @click="startNewThread()"
                        class="flex-1 min-h-10 px-3 rounded-xl bg-burgundy hover:bg-burgundy/90 text-[#FAF7F1] text-xs font-semibold flex items-center justify-center gap-2 transition cursor-pointer">
                    <span>+ Percakapan Baru</span>
                </button>
                <button type="button" @click="historyOpen = false" aria-label="Tutup panel riwayat"
                        class="md:hidden min-h-10 min-w-10 inline-flex items-center justify-center rounded-xl border border-[#241A15]/12 text-ink hover:bg-sand/60">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="flex-1 overflow-y-auto p-2 space-y-1">
                <template x-if="threads.length === 0">
                    <p class="px-2 py-6 text-center text-[11px] text-muted-mono">Belum ada riwayat diskusi operasional.</p>
                </template>
                <template x-for="thr in threads" :key="thr.id">
                    <div class="group relative rounded-xl transition"
                         :class="activeThreadId === thr.id ? 'bg-[#241A15] text-[#FAF7F1]' : 'hover:bg-[#241A15]/6 text-ink'">
                        <template x-if="editingThreadId === thr.id">
                            <form @submit.prevent="saveRename(thr)" class="p-2 space-y-1.5">
                                <input type="text" x-model="editingTitle" @keydown.escape.prevent="cancelRename()"
                                       class="w-full rounded-lg bg-white border border-burgundy/40 px-2.5 py-1.5 text-xs text-ink focus:outline-none"
                                       placeholder="Judul percakapan...">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button" @click="cancelRename()" class="px-2 py-0.5 rounded-md text-[10px] font-medium opacity-80 hover:opacity-100">Batal</button>
                                    <button type="submit" class="px-2.5 py-0.5 rounded-md bg-burgundy text-[#FAF7F1] text-[10px] font-semibold">Simpan</button>
                                </div>
                            </form>
                        </template>
                        <template x-if="editingThreadId !== thr.id">
                            <div class="flex items-center gap-1 px-2 py-2">
                                <button type="button" @click="selectThread(thr.id)" class="flex-1 min-w-0 text-left px-1 cursor-pointer">
                                    <p class="text-xs font-semibold truncate" x-text="thr.title"></p>
                                    <p class="font-mono text-[10px] mt-0.5 opacity-70" x-text="thr.updated_at || ''"></p>
                                </button>
                                <div class="flex items-center gap-0.5 shrink-0 opacity-75 group-hover:opacity-100">
                                    <button type="button" @click.stop="beginRename(thr)" title="Ubah judul" class="p-1.5 rounded-lg hover:bg-black/15 text-[10px] cursor-pointer">Edit</button>
                                    <button type="button" @click.stop="confirmDeleteThread(thr)" title="Hapus percakapan" class="p-1.5 rounded-lg hover:bg-rose-600/20 text-[10px] cursor-pointer">Hapus</button>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </aside>

        {{-- Chat Column --}}
        <div class="mgr-chat-main bg-[#FAF7F1]">
            {{-- Console Header --}}
            <div class="px-4 sm:px-5 py-3 border-b border-[#241A15]/10 bg-ivory flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2.5 min-w-0">
                    <button type="button" @click="historyOpen = !historyOpen" aria-label="Toggle riwayat percakapan"
                            class="h-9 w-9 inline-flex items-center justify-center rounded-lg border border-[#241A15]/12 bg-[#FAF7F1] hover:bg-sand/70 text-ink shrink-0 transition-colors cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h10M4 18h16"/>
                        </svg>
                    </button>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <h2 class="font-serif text-lg font-semibold text-ink truncate" x-text="activeThreadTitle()"></h2>
                            <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-full font-mono text-[10px] font-semibold bg-sand text-ink border border-[#241A15]/15">
                                Akses: Operasional (Read-Only)
                            </span>
                        </div>
                        <p class="text-[11px] text-muted-mono mt-0.5 truncate">
                            Tanya penjualan, prediksi N-HiTS, menu/HPP/margin, stok &amp; ROP, supplier, serta booking ruang.
                        </p>
                    </div>
                </div>
                <button type="button" @click="startNewThread()"
                        class="md:hidden min-h-9 px-3 rounded-lg bg-burgundy text-[#FAF7F1] text-xs font-semibold">
                    + Baru
                </button>
            </div>

            {{-- Scrollable Message Stream --}}
            <div class="mgr-scroll-area px-4 sm:px-6 py-5 space-y-5" x-ref="scrollArea">
                {{-- Empty State --}}
                <template x-if="currentMessages().length === 0 && !sending">
                    <div class="max-w-2xl mx-auto py-8 mgr-enter">
                        <div class="text-center mb-6">
                            <p class="font-mono text-[10px] uppercase tracking-[0.2em] text-burgundy font-semibold">
                                BRISE Operational Intelligence
                            </p>
                            <h3 class="mt-2 font-serif text-2xl font-semibold text-ink">
                                Apa yang ingin dicek hari ini?
                            </h3>
                            <p class="mt-1.5 text-sm text-muted-mono">
                                Data ditarik langsung secara real-time dari basis data operasional Manager.
                            </p>
                        </div>
                        <div class="grid sm:grid-cols-2 gap-2.5">
                            <template x-for="(prompt, idx) in quickPrompts" :key="idx">
                                <button type="button"
                                        @click="sendMessage(prompt)"
                                        class="text-left p-3.5 rounded-xl border border-[#241A15]/12 bg-ivory hover:border-burgundy/40 hover:bg-white transition shadow-2xs">
                                    <p class="text-xs font-medium text-ink leading-relaxed" x-text="prompt"></p>
                                </button>
                            </template>
                        </div>
                    </div>
                </template>

                {{-- Messages --}}
                <template x-for="(msg, mIdx) in currentMessages()" :key="msg.id || mIdx">
                    <div class="space-y-3 mgr-enter">
                        {{-- User Bubble --}}
                        <div class="flex justify-end">
                            <div class="max-w-[85%] rounded-2xl rounded-tr-sm bg-[#241A15] text-[#FAF7F1] px-4 py-3 text-sm leading-relaxed shadow-xs">
                                <p x-text="msg.message_text"></p>
                                <p class="mt-1.5 font-mono text-[10px] text-[#C9B294]/80 text-right" x-text="msg.created_at || ''"></p>
                            </div>
                        </div>

                        {{-- Assistant Reply --}}
                        <div class="flex justify-start">
                            <div class="w-full max-w-[92%] space-y-2.5">
                                <div class="rounded-2xl rounded-tl-sm border border-[#241A15]/10 bg-white px-5 py-4 shadow-2xs">
                                    <div class="flex flex-wrap items-center justify-between gap-2 pb-2.5 mb-2.5 border-b border-[#241A15]/8">
                                        <span class="font-mono text-[10px] font-semibold uppercase tracking-wider text-burgundy">
                                            Asisten Operasional AI
                                        </span>
                                        <div class="flex items-center gap-2 font-mono text-[10px] text-muted-mono">
                                            <span x-show="msg.execution_ms" x-text="(msg.execution_ms || 0) + ' ms'"></span>
                                            <button type="button"
                                                    x-show="msg.tool_steps && msg.tool_steps.length > 0"
                                                    @click="msg.traceOpen = !msg.traceOpen"
                                                    class="px-2 py-0.5 rounded-md border border-[#241A15]/15 hover:bg-sand text-ink">
                                                <span x-text="msg.traceOpen ? 'Sembunyikan Sumber' : 'Sumber Data (' + (msg.tool_steps?.length || 0) + ')'"></span>
                                            </button>
                                        </div>
                                    </div>

                                    {{-- Tool Trace --}}
                                    <div x-show="msg.traceOpen"
                                         x-cloak
                                         class="mb-3 rounded-xl bg-[#FAF7F1] border border-[#241A15]/10 p-3 space-y-1">
                                        <template x-for="(step, sIdx) in (msg.tool_steps || [])" :key="sIdx">
                                            <p class="font-mono text-[11px] text-ink/80" x-text="step"></p>
                                        </template>
                                    </div>

                                    {{-- Markdown + KaTeX Content --}}
                                    <div class="mgr-prose" x-html="renderMarkdown(msg.reply_text)"></div>

                                    {{-- Clarification Options --}}
                                    <template x-if="msg.execution_result && msg.execution_result.clarification">
                                        <div class="mt-4 pt-3 border-t border-[#241A15]/10 space-y-2">
                                            <p class="text-xs font-semibold text-ink" x-text="msg.execution_result.clarification.question"></p>
                                            <div class="space-y-1.5">
                                                <template x-for="(opt, oIdx) in (msg.execution_result.clarification.options || [])" :key="oIdx">
                                                    <button type="button"
                                                            @click="sendMessage(opt.command)"
                                                            class="w-full text-left px-3.5 py-2 rounded-xl border border-[#241A15]/15 bg-[#FAF7F1] hover:border-burgundy/50 hover:bg-sand/40 text-xs font-medium text-ink transition">
                                                        <span x-text="opt.label"></span>
                                                    </button>
                                                </template>
                                            </div>
                                        </div>
                                    </template>

                                    {{-- Recommended Follow-up Questions --}}
                                    <template x-if="msg.execution_result && msg.execution_result.recommended_actions && msg.execution_result.recommended_actions.length > 0">
                                        <div class="mt-4 pt-3 border-t border-[#241A15]/10">
                                            <p class="font-mono text-[10px] uppercase tracking-wider font-semibold text-muted-mono mb-2">
                                                Saran Pertanyaan Lanjutan
                                            </p>
                                            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-2">
                                                <template x-for="(act, aIdx) in msg.execution_result.recommended_actions" :key="aIdx">
                                                    <button type="button"
                                                            @click="sendMessage(act.command)"
                                                            class="text-left p-2.5 rounded-xl border border-[#241A15]/12 bg-[#FAF7F1] hover:border-burgundy/40 hover:bg-white transition">
                                                        <p class="text-xs font-semibold text-ink" x-text="act.title"></p>
                                                        <p class="text-[11px] text-muted-mono mt-0.5 line-clamp-2" x-text="act.description"></p>
                                                    </button>
                                                </template>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>

                {{-- Optimistic User Bubble + Loading Indicator --}}
                <div x-show="sending" x-cloak class="space-y-3 mgr-enter">
                    <template x-if="pendingMessage">
                        <div class="flex justify-end">
                            <div class="max-w-[85%] rounded-2xl rounded-tr-sm bg-[#241A15] text-[#FAF7F1] px-4 py-3 text-sm leading-relaxed shadow-xs">
                                <p class="whitespace-pre-line" x-text="pendingMessage"></p>
                            </div>
                        </div>
                    </template>
                    <div class="flex justify-start">
                        <div class="rounded-2xl rounded-tl-sm border border-[#241A15]/10 bg-white px-5 py-3.5 text-xs text-muted-mono flex items-center gap-2.5">
                            <span class="inline-block w-2 h-2 rounded-full bg-burgundy animate-pulse"></span>
                            <span>Membaca data operasional terbaru...</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Composer --}}
            <form @submit.prevent="submitDraft()" class="p-3 sm:p-4 border-t border-[#241A15]/10 bg-ivory">
                <div class="flex items-end gap-2">
                    <textarea x-model="draft"
                              @keydown.enter.exact.prevent="submitDraft()"
                              rows="2"
                              maxlength="1500"
                              :disabled="sending"
                              placeholder="Tanyakan penjualan, stok kritis, prediksi N-HiTS, HPP/margin menu, supplier, atau booking ruang..."
                              class="flex-1 resize-none rounded-xl border border-[#241A15]/18 bg-white px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono focus:outline-none focus:ring-2 focus:ring-burgundy/25 focus:border-burgundy/50 disabled:opacity-60"></textarea>
                    <button type="submit"
                            :disabled="sending || draft.trim().length < 2"
                            class="min-h-11 px-5 rounded-xl bg-burgundy hover:bg-burgundy/90 disabled:opacity-40 text-[#FAF7F1] text-sm font-semibold transition shrink-0">
                        Kirim
                    </button>
                </div>
                <p x-show="errorMsg" x-cloak class="mt-1.5 text-xs text-rose-700" x-text="errorMsg"></p>
            </form>
        </div>
    </div>

    {{-- Right Context Rail --}}
    <aside class="mgr-context-rail space-y-4">
        <div class="rounded-2xl border border-[#241A15]/12 bg-ivory p-4 space-y-3">
            <p class="font-mono text-[10px] uppercase tracking-[0.16em] font-semibold text-muted-mono">
                Status Operasional Saat Ini
            </p>
            <div class="grid grid-cols-1 gap-2">
                <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/10 px-3 py-2.5 flex items-center justify-between">
                    <span class="text-xs text-muted-mono">Stok di bawah ROP</span>
                    <span class="font-mono text-sm font-bold tabular-nums {{ $lowStockCount > 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                        {{ $lowStockCount }}
                    </span>
                </div>
                <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/10 px-3 py-2.5 flex items-center justify-between">
                    <span class="text-xs text-muted-mono">Peringatan Stok Aktif</span>
                    <span class="font-mono text-sm font-bold tabular-nums {{ $activeAlertsCount > 0 ? 'text-burgundy' : 'text-ink' }}">
                        {{ $activeAlertsCount }}
                    </span>
                </div>
                <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/10 px-3 py-2.5 flex items-center justify-between">
                    <span class="text-xs text-muted-mono">Booking Ruang Hari Ini</span>
                    <span class="font-mono text-sm font-bold tabular-nums text-ink">
                        {{ $todayBookingsCount }}
                    </span>
                </div>
            </div>
        </div>

        <div class="rounded-2xl border border-[#241A15]/12 bg-ivory p-4 space-y-2.5">
            <p class="font-mono text-[10px] uppercase tracking-[0.16em] font-semibold text-muted-mono">
                Ruang Lingkup Akses Manager
            </p>
            <div class="text-xs space-y-1.5 text-ink/90">
                <p class="font-semibold text-emerald-800">Dapat Diakses (Baca):</p>
                <ul class="list-disc list-inside space-y-0.5 text-[11px] text-muted-mono">
                    <li>Omset, transaksi, &amp; menu terlaris</li>
                    <li>Prediksi N-HiTS 30 hari</li>
                    <li>Menu, HPP, margin, &amp; resep BOM</li>
                    <li>Stok fisik, ROP, &amp; mutasi stok</li>
                    <li>Alert stok, supplier, &amp; status PO</li>
                    <li>Operasional ruang &amp; reservasi</li>
                </ul>
            </div>
            <div class="pt-2 border-t border-[#241A15]/10 text-xs space-y-1.5">
                <p class="font-semibold text-rose-800">Dibatasi (Khusus Owner):</p>
                <ul class="list-disc list-inside space-y-0.5 text-[11px] text-muted-mono">
                    <li>Proposal kemitraan / investor</li>
                    <li>Guardrail &amp; plafon bisnis</li>
                    <li>Keputusan proposal &amp; audit log</li>
                    <li>Eksekusi kirim/alih PO &amp; promo</li>
                </ul>
            </div>
        </div>
    </aside>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/marked@14.1.2/marked.min.js" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/dompurify@3.1.7/dist/purify.min.js" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.js" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/contrib/auto-render.min.js" crossorigin="anonymous"></script>
<script>
function managerAssistantApp(config) {
    return {
        threads: Array.isArray(config.threads) ? config.threads : [],
        activeThreadId: (config.threads && config.threads.length > 0) ? config.threads[0].id : '',
        quickPrompts: Array.isArray(config.quickPrompts) ? config.quickPrompts : [],
        draft: config.initialMessage || '',
        pendingMessage: '',
        sending: false,
        errorMsg: '',
        historyOpen: window.innerWidth >= 768,
        editingThreadId: null,
        editingTitle: '',

        init() {
            this.$nextTick(() => this.scrollToBottom());
            if (this.draft && this.draft.trim().length >= 2) {
                this.activeThreadId = '';
                this.submitDraft();
            }
        },

        currentThread() {
            return this.threads.find(t => t.id === this.activeThreadId) || null;
        },

        currentMessages() {
            const t = this.currentThread();
            return t ? t.messages : [];
        },

        activeThreadTitle() {
            const t = this.currentThread();
            return t ? t.title : 'Percakapan Baru';
        },

        startNewThread() {
            this.activeThreadId = '';
            this.editingThreadId = null;
            this.errorMsg = '';
            if (window.innerWidth < 768) this.historyOpen = false;
            this.$nextTick(() => this.scrollToBottom());
        },

        selectThread(id) {
            this.activeThreadId = id;
            this.editingThreadId = null;
            this.errorMsg = '';
            if (window.innerWidth < 768) this.historyOpen = false;
            this.$nextTick(() => this.scrollToBottom());
        },

        beginRename(thr) {
            this.editingThreadId = thr.id;
            this.editingTitle = thr.title || '';
        },

        cancelRename() {
            this.editingThreadId = null;
            this.editingTitle = '';
        },

        async saveRename(thr) {
            const nextTitle = (this.editingTitle || '').trim();
            if (nextTitle.length < 2) return;
            try {
                const resp = await fetch(`${config.renameUrlBase}/${encodeURIComponent(thr.id)}`, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': config.csrfToken,
                    },
                    body: JSON.stringify({ title: nextTitle }),
                });
                const data = await resp.json().catch(() => ({}));
                if (resp.ok) {
                    thr.title = data.title || nextTitle;
                    this.cancelRename();
                } else {
                    this.errorMsg = data.message || 'Gagal mengubah judul percakapan.';
                }
            } catch (_) {
                this.errorMsg = 'Gagal mengubah judul percakapan.';
            }
        },

        confirmDeleteThread(thr) {
            window.dispatchEvent(new CustomEvent('brise-confirm', {
                detail: {
                    title: 'Hapus Riwayat Percakapan?',
                    message: `Riwayat diskusi "${thr.title || 'Tanpa judul'}" akan dihapus permanen.`,
                    confirmText: 'Ya, Hapus',
                    variant: 'danger',
                    onConfirm: () => this.deleteThread(thr.id),
                },
            }));
        },

        async deleteThread(id) {
            try {
                const resp = await fetch(`${config.renameUrlBase}/${encodeURIComponent(id)}`, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': config.csrfToken,
                    },
                });
                if (resp.ok) {
                    this.threads = this.threads.filter(t => t.id !== id);
                    if (this.activeThreadId === id) {
                        this.activeThreadId = this.threads.length > 0 ? this.threads[0].id : '';
                    }
                } else {
                    const data = await resp.json().catch(() => ({}));
                    this.errorMsg = data.message || 'Gagal menghapus percakapan.';
                }
            } catch (_) {
                this.errorMsg = 'Gagal menghapus percakapan.';
            }
        },

        submitDraft() {
            const text = (this.draft || '').trim();
            if (text.length < 2 || this.sending) return;
            this.draft = '';
            this.sendMessage(text);
        },

        async sendMessage(text) {
            const msg = String(text || '').trim();
            if (msg.length < 2 || this.sending) return;

            this.errorMsg = '';
            this.pendingMessage = msg;
            this.sending = true;
            this.$nextTick(() => this.scrollToBottom());

            try {
                const resp = await fetch(config.chatUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': config.csrfToken,
                    },
                    body: JSON.stringify({
                        message: msg,
                        thread_id: this.activeThreadId || null,
                    }),
                });

                const data = await resp.json().catch(() => ({}));
                if (!resp.ok) {
                    this.errorMsg = data.message || 'Gagal memproses pertanyaan.';
                    this.draft = msg;
                    return;
                }

                let thread = this.threads.find(t => t.id === data.thread_id);
                if (!thread) {
                    thread = {
                        id: data.thread_id,
                        title: data.thread_title || msg.slice(0, 44),
                        updated_at: data.updated_at || '',
                        messages: [],
                    };
                    this.threads.unshift(thread);
                } else {
                    thread.title = data.thread_title || thread.title;
                    thread.updated_at = data.updated_at || thread.updated_at;
                    this.threads = [thread, ...this.threads.filter(t => t.id !== thread.id)];
                }

                this.activeThreadId = thread.id;
                thread.messages.push({
                    id: data.id,
                    message_text: msg,
                    reply_text: data.reply_text || '',
                    intent: data.intent,
                    status: data.status,
                    tool_steps: data.tool_steps || [],
                    execution_result: data.execution_result || null,
                    execution_ms: data.execution_ms || 0,
                    created_at: data.created_at || '',
                    traceOpen: false,
                });

                this.$nextTick(() => this.scrollToBottom());
            } catch (_) {
                this.errorMsg = 'Koneksi bermasalah saat menghubungi server.';
                this.draft = msg;
            } finally {
                this.sending = false;
                this.pendingMessage = '';
            }
        },

        scrollToBottom() {
            const el = this.$refs.scrollArea;
            if (el) el.scrollTop = el.scrollHeight;
        },

        escapeHtml(str) {
            return String(str || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        },

        renderMarkdown(raw) {
            const text = String(raw || '');
            let html = '';
            if (window.marked && window.DOMPurify) {
                html = window.DOMPurify.sanitize(window.marked.parse(text, { breaks: true, gfm: true }));
                html = html.replace(/<table/g, '<div class="mgr-table-wrap"><table').replace(/<\/table>/g, '</table></div>');
            } else {
                html = '<p>' + this.escapeHtml(text).replace(/\n/g, '<br>') + '</p>';
            }
            if (window.katex && window.renderMathInElement) {
                const temp = document.createElement('div');
                temp.innerHTML = html;
                try {
                    window.renderMathInElement(temp, {
                        delimiters: [
                            { left: '$$', right: '$$', display: true },
                            { left: '$', right: '$', display: false },
                        ],
                        throwOnError: false,
                        trust: false,
                    });
                    return temp.innerHTML;
                } catch (_) {}
            }
            return html;
        },
    };
}
</script>
@endpush
