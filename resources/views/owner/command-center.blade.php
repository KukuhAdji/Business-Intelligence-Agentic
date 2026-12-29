@extends('layouts.app')

@section('title', 'AI Executive Command Center')
@section('header', 'AI Executive Command Center')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.css" crossorigin="anonymous">
<style>
    @keyframes agyFadeSlide {
        from { opacity: 0; transform: translateY(8px); }
        to { opacity: 1; transform: translateY(0); }
    }
    @keyframes agyPulseDot {
        0%, 100% { transform: scale(0.9); opacity: 0.65; }
        50% { transform: scale(1.18); opacity: 1; }
    }
    .agy-enter {
        animation: agyFadeSlide 0.28s cubic-bezier(0.16, 1, 0.3, 1) both;
    }
    .agy-pulse-dot {
        animation: agyPulseDot 1.6s ease-in-out infinite;
    }
    /* Fixed viewport workspace so ONLY inner chat & side panels scroll */
    .agy-shell {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 1.25rem;
        align-items: stretch;
    }
    @media (min-width: 1024px) {
        .agy-shell {
            grid-template-columns: minmax(0, 1fr) 310px;
            height: calc(100vh - 118px);
            min-height: 560px;
            max-height: calc(100vh - 118px);
            overflow: hidden;
        }
        .agy-console-card,
        .agy-context-rail {
            height: 100%;
            min-height: 0;
        }
        .agy-context-rail {
            overflow-y: auto;
            padding-right: 2px;
        }
    }
    .agy-console-card {
        display: flex;
        flex-direction: row;
        overflow: hidden;
        min-height: 600px;
    }
    .agy-history-pane {
        width: 236px;
        flex-shrink: 0;
        display: flex;
        flex-direction: column;
        min-height: 0;
        background: #F4EFE6;
        border-right: 1px solid rgba(36, 26, 21, 0.1);
    }
    .agy-chat-main {
        flex: 1 1 auto;
        min-width: 0;
        min-height: 0;
        display: flex;
        flex-direction: column;
    }
    .agy-scroll-area {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
        overscroll-behavior: contain;
        scroll-behavior: smooth;
    }
    .agy-scroll-area::-webkit-scrollbar,
    .agy-context-rail::-webkit-scrollbar {
        width: 6px;
    }
    .agy-scroll-area::-webkit-scrollbar-thumb,
    .agy-context-rail::-webkit-scrollbar-thumb {
        background: rgba(36, 26, 21, 0.16);
        border-radius: 999px;
    }
    .agy-scroll-area::-webkit-scrollbar-thumb:hover,
    .agy-context-rail::-webkit-scrollbar-thumb:hover {
        background: rgba(110, 30, 43, 0.35);
    }
    .agy-icon {
        width: 14px;
        height: 14px;
        flex-shrink: 0;
        display: inline-block;
    }
    .agy-icon-sm {
        width: 12px;
        height: 12px;
        flex-shrink: 0;
        display: inline-block;
    }
    /* Claude-clean editorial Markdown + KaTeX typography */
    .agy-prose {
        font-family: "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, sans-serif;
        font-size: 0.91rem;
        line-height: 1.72;
        color: #1F1713;
        overflow-wrap: anywhere;
    }
    .agy-prose > *:first-child { margin-top: 0; }
    .agy-prose > *:last-child { margin-bottom: 0; }
    .agy-prose h1, .agy-prose h2, .agy-prose h3, .agy-prose h4 {
        font-family: "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, sans-serif;
        font-weight: 700;
        color: #1A120E;
        letter-spacing: -0.01em;
        margin-top: 1.05rem;
        margin-bottom: 0.4rem;
        line-height: 1.35;
    }
    .agy-prose h2 { font-size: 1.04rem; }
    .agy-prose h3 { font-size: 0.95rem; }
    .agy-prose p { margin: 0.55rem 0; }
    .agy-prose ul, .agy-prose ol {
        margin: 0.5rem 0;
        padding-left: 1.35rem;
    }
    .agy-prose ul { list-style-type: disc; }
    .agy-prose ol { list-style-type: decimal; }
    .agy-prose li { margin: 0.28rem 0; }
    .agy-prose strong { font-weight: 700; color: #140D0A; }
    .agy-prose code {
        font-family: "JetBrains Mono", ui-monospace, monospace;
        font-size: 0.78rem;
        background: rgba(36, 26, 21, 0.06);
        padding: 0.12rem 0.38rem;
        border-radius: 0.35rem;
    }
    .agy-prose pre {
        background: #201713;
        color: #FAF7F1;
        padding: 0.85rem 1rem;
        border-radius: 0.75rem;
        overflow-x: auto;
        margin: 0.7rem 0;
        font-size: 0.78rem;
    }
    .agy-prose pre code { background: transparent; color: inherit; padding: 0; }
    .agy-prose .agy-table-wrap {
        width: 100%;
        overflow-x: auto;
        margin: 0.75rem 0;
        border: 1px solid rgba(36, 26, 21, 0.12);
        border-radius: 0.75rem;
        background: #FFFFFF;
    }
    .agy-prose table {
        width: 100%;
        border-collapse: collapse;
        margin: 0;
        font-size: 0.81rem;
    }
    .agy-prose th, .agy-prose td {
        border-bottom: 1px solid rgba(36, 26, 21, 0.08);
        padding: 0.55rem 0.75rem;
        text-align: left;
        vertical-align: top;
    }
    .agy-prose tr:last-child td { border-bottom: none; }
    .agy-prose th {
        background: #FAF7F1;
        font-weight: 600;
        font-size: 0.72rem;
        color: #5C4B42;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }
    .agy-prose tbody tr:hover td {
        background: rgba(250, 247, 241, 0.7);
    }
    .agy-prose blockquote {
        border-left: 2.5px solid #6E1E2B;
        padding-left: 0.85rem;
        margin: 0.65rem 0;
        color: #5C4B42;
    }
    .agy-prose .katex-display {
        margin: 0.75rem 0;
        padding: 0.7rem 0.9rem;
        background: #FFFFFF;
        border: 1px solid rgba(36, 26, 21, 0.1);
        border-radius: 0.75rem;
        overflow-x: auto;
    }
    .agy-choice-row {
        display: flex;
        align-items: flex-start;
        gap: 0.65rem;
        width: 100%;
        text-align: left;
        padding: 0.6rem 0.75rem;
        border-radius: 0.75rem;
        border: 1px solid rgba(36, 26, 21, 0.12);
        background: #FFFFFF;
        transition: all 0.15s ease;
        cursor: pointer;
    }
    .agy-choice-row:hover {
        border-color: rgba(110, 30, 43, 0.45);
        background: #FDFBF7;
    }
    .agy-choice-row.is-selected {
        border-color: #6E1E2B;
        background: rgba(110, 30, 43, 0.04);
        box-shadow: 0 0 0 1px rgba(110, 30, 43, 0.18);
    }
    .agy-choice-num {
        width: 22px;
        height: 22px;
        border-radius: 6px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-family: "JetBrains Mono", monospace;
        font-size: 11px;
        font-weight: 700;
        flex-shrink: 0;
        background: #F4EFE6;
        color: #5C4B42;
        margin-top: 1px;
    }
    .agy-choice-row.is-selected .agy-choice-num {
        background: #6E1E2B;
        color: #FAF7F1;
    }
    @keyframes agyCursorBlink {
        0%, 100% { opacity: 1; }
        50% { opacity: 0; }
    }
    .agy-stream-cursor {
        display: inline-block;
        width: 7px;
        height: 15px;
        margin-left: 3px;
        vertical-align: -2px;
        border-radius: 2px;
        background: #6E1E2B;
        animation: agyCursorBlink 0.9s ease-in-out infinite;
    }
    .agy-composer-textarea {
        display: block;
        width: 100%;
        min-height: 44px;
        max-height: 168px;
        line-height: 1.5;
        padding: 10px 14px;
        overflow-y: hidden;
        resize: none;
        box-sizing: border-box;
        transition: border-color 0.15s ease;
    }
    .agy-badge-ok { background: #ECFDF5; color: #065F46; border: 1px solid #A7F3D0; }
    .agy-badge-warn { background: #FFFBEB; color: #92400E; border: 1px solid #FDE68A; }
    .agy-badge-err { background: #FFF1F2; color: #9F1239; border: 1px solid #FECDD3; }
    .agy-tag-mata { background: #E0F2FE; color: #075985; }
    .agy-tag-tangan { background: #D1FAE5; color: #065F46; }
    .agy-tag-tanya { background: #FEF3C7; color: #92400E; }
    .agy-tag-saran { background: rgba(110, 30, 43, 0.12); color: #6E1E2B; }
    .agy-tag-konteks { background: #EDE9FE; color: #5B21B6; }
</style>
@endpush

@section('content')
<div class="agy-shell"
     x-data="ownerCommandConsole({
         executeUrl: '{{ route('owner.command-center.execute') }}',
         renameUrlTemplate: '{{ route('owner.command-center.threads.rename', ['threadId' => '__THREAD__']) }}',
         deleteUrlTemplate: '{{ route('owner.command-center.threads.delete', ['threadId' => '__THREAD__']) }}',
         decideProposalUrlTemplate: '{{ route('owner.command-center.proposals.decide', ['proposal' => '__PROPOSAL__']) }}',
         csrfToken: '{{ csrf_token() }}',
         initialCommand: @js($initialCommand),
         initialThreads: @js($threads),
         initialPendingProposals: @js($pendingProposals)
     })"
     x-init="init()">

    {{-- Main Agentic Workspace Card (History Rail + Fixed-Scroll Chat Stream) --}}
    <div class="agy-console-card bg-ivory rounded-2xl border border-[#241A15]/12 shadow-sm relative">

        {{-- Left Sub-Rail: Riwayat Chat (Auto-titled, Editable, Deletable) --}}
        <aside x-show="historyOpen"
               x-transition:enter="transition ease-out duration-200"
               x-transition:enter-start="opacity-0 -translate-x-2"
               x-transition:enter-end="opacity-100 translate-x-0"
               class="agy-history-pane max-md:absolute max-md:inset-y-0 max-md:left-0 max-md:z-30 max-md:shadow-xl">
            <div class="p-3 border-b border-[#241A15]/10 flex items-center justify-between gap-2">
                <button type="button"
                        @click="startNewChat()"
                        class="flex-1 inline-flex items-center justify-center gap-1.5 h-9 px-3 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold transition-colors cursor-pointer">
                    <svg class="agy-icon" width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4"/>
                    </svg>
                    <span>Chat Baru</span>
                </button>
                <button type="button"
                        @click="historyOpen = false"
                        title="Tutup panel riwayat"
                        class="md:hidden h-9 w-9 inline-flex items-center justify-center rounded-xl border border-[#241A15]/12 text-ink hover:bg-sand/60">
                    <svg class="agy-icon" width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <div class="px-3 pt-2.5 pb-1.5 flex items-center justify-between">
                <span class="font-mono text-[10px] font-semibold uppercase tracking-wider text-muted-mono">
                    Riwayat Chat
                </span>
                <span class="font-mono text-[10px] text-muted-mono" x-text="threads.length + ' sesi'"></span>
            </div>

            <div class="agy-scroll-area px-2 pb-3 space-y-1">
                <template x-if="threads.length === 0">
                    <p class="px-2.5 py-4 text-[11px] text-muted-mono text-center">
                        Belum ada riwayat percakapan. Mulai chat baru untuk analisis AI.
                    </p>
                </template>

                <template x-for="thread in threads" :key="thread.id">
                    <div class="group rounded-xl transition-colors border"
                         :class="activeThreadId === thread.id
                             ? 'bg-ivory border-burgundy/30 shadow-xs'
                             : 'bg-transparent border-transparent hover:bg-ivory/70'">

                        {{-- Inline Rename Input --}}
                        <template x-if="editingThreadId === thread.id">
                            <form @submit.prevent="saveRename(thread)" class="p-2 space-y-1.5">
                                <input type="text"
                                       x-model="editingTitle"
                                       @keydown.escape.prevent="cancelRename()"
                                       class="w-full rounded-lg bg-white border border-burgundy/40 px-2.5 py-1.5 text-xs text-ink focus:outline-none"
                                       placeholder="Judul percakapan...">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button"
                                            @click="cancelRename()"
                                            class="px-2 py-0.5 rounded-md text-[10px] font-medium text-muted-mono hover:text-ink">
                                        Batal
                                    </button>
                                    <button type="submit"
                                            class="px-2.5 py-0.5 rounded-md bg-burgundy text-[#FAF7F1] text-[10px] font-semibold">
                                        Simpan
                                    </button>
                                </div>
                            </form>
                        </template>

                        {{-- Normal Thread Row --}}
                        <template x-if="editingThreadId !== thread.id">
                            <div class="flex items-center gap-1.5 px-2.5 py-2">
                                <button type="button"
                                        @click="selectThread(thread.id)"
                                        class="flex-1 min-w-0 text-left cursor-pointer">
                                    <p class="text-xs font-semibold text-ink truncate" x-text="thread.title"></p>
                                    <p class="mt-0.5 font-mono text-[10px] text-muted-mono truncate"
                                       x-text="(thread.messages ? thread.messages.length : 0) + ' pesan · ' + (thread.updated_at || '')"></p>
                                </button>
                                <div class="flex items-center gap-0.5 shrink-0 opacity-75 group-hover:opacity-100">
                                    <button type="button"
                                            @click.stop="beginRename(thread)"
                                            title="Ubah judul chat"
                                            aria-label="Ubah judul chat"
                                            class="p-1.5 rounded-lg text-muted-mono hover:text-ink hover:bg-sand/80 transition-colors cursor-pointer">
                                        <svg class="agy-icon-sm" width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                        </svg>
                                    </button>
                                    <button type="button"
                                            @click.stop="confirmDeleteThread(thread)"
                                            title="Hapus riwayat chat"
                                            aria-label="Hapus riwayat chat"
                                            class="p-1.5 rounded-lg text-muted-mono hover:text-[#9F1239] hover:bg-rose-50 transition-colors cursor-pointer">
                                        <svg class="agy-icon-sm" width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </aside>

        {{-- Center Chat Column (Fixed Header + Scrollable Stream + Fixed Composer) --}}
        <div class="agy-chat-main">
            {{-- Fixed Chat Header --}}
            <div class="px-4 py-3 border-b border-[#241A15]/10 bg-[#FAF7F1] flex items-center justify-between gap-3 shrink-0">
                <div class="flex items-center gap-2.5 min-w-0">
                    <button type="button"
                            @click="historyOpen = !historyOpen"
                            :title="historyOpen ? 'Sembunyikan riwayat chat' : 'Tampilkan riwayat chat'"
                            class="h-8 w-8 inline-flex items-center justify-center rounded-lg border border-[#241A15]/12 bg-ivory hover:bg-sand/70 text-ink shrink-0 transition-colors cursor-pointer">
                        <svg class="agy-icon" width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h10M4 18h16"/>
                        </svg>
                    </button>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <h2 class="font-serif text-lg font-semibold text-ink truncate" x-text="activeThreadTitle"></h2>
                            <span class="hidden sm:inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full font-mono text-[10px] font-semibold agy-badge-ok shrink-0">
                                <span style="width:6px;height:6px;border-radius:999px;background:#10B981;" class="agy-pulse-dot"></span>
                                <span>Agentic Tools</span>
                            </span>
                        </div>
                        <p class="text-[11px] text-muted-mono truncate">
                            Audit DB live (Mata), eksekusi aksi (Tangan), klarifikasi proaktif, &amp; kalkulasi LaTeX.
                        </p>
                    </div>
                </div>
                <span class="font-mono text-[10px] uppercase tracking-wider px-2.5 py-1 rounded-full bg-sand text-ink shrink-0 border border-[#241A15]/10">
                    Otoritas Pemilik
                </span>
            </div>

            {{-- ONLY THIS AREA SCROLLS --}}
            <div x-ref="cmdScroll" class="agy-scroll-area p-4 sm:p-5 space-y-5 bg-ivory">
                {{-- Empty Welcome State --}}
                <template x-if="activeMessages.length === 0 && !loading">
                    <div class="agy-enter bg-[#FAF7F1] border border-[#241A15]/10 rounded-2xl p-6 space-y-4 text-center max-w-lg mx-auto my-8">
                        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-burgundy/10 text-burgundy font-mono text-[10px] font-semibold uppercase tracking-wider">
                            <span>BRISE Executive Agent</span>
                            <span>&middot;</span>
                            <span>Mata &amp; Tangan Aktif</span>
                        </div>
                        <div class="space-y-1.5">
                            <p class="font-serif text-xl font-semibold text-ink">Apa yang ingin Anda analisis atau eksekusi?</p>
                            <p class="text-xs text-muted-mono leading-relaxed">
                                Mulai percakapan baru; judul riwayat akan dibuat otomatis oleh AI. Agen akan membaca database nyata, menanyakan klarifikasi bila ragu, dan merekomendasikan aksi 1 klik.
                            </p>
                        </div>
                    </div>
                </template>

                {{-- Conversation Messages --}}
                <template x-for="(item, idx) in activeMessages" :key="item.id || idx">
                    <div class="space-y-3 agy-enter">
                        {{-- User Command Bubble --}}
                        <div class="flex justify-end">
                            <div class="bg-burgundy text-[#FAF7F1] rounded-2xl rounded-br-sm px-4 py-2.5 max-w-[82%] text-sm leading-relaxed shadow-xs">
                                <p class="whitespace-pre-line" x-text="item.command_text"></p>
                            </div>
                        </div>

                        {{-- Agent Response (Claude-Clean Editorial Style) --}}
                        <div class="flex justify-start">
                            <div class="w-full max-w-[96%] space-y-3 py-1">

                                {{-- Subtle Collapsible Execution Trace Line (Claude/Antigravity style) --}}
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <button type="button"
                                            @click="item.traceOpen = !item.traceOpen"
                                            class="inline-flex items-center gap-1.5 text-xs text-muted-mono hover:text-ink transition-colors cursor-pointer">
                                        <svg class="agy-icon-sm text-muted-mono transition-transform duration-200"
                                             width="12" height="12"
                                             :style="item.traceOpen ? 'transform: rotate(90deg);' : ''"
                                             fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 5l7 7-7 7"/>
                                        </svg>
                                        <span class="font-medium"
                                              x-text="traceSummaryLine(item)"></span>
                                        <span class="font-mono text-[10px] opacity-70"
                                              x-text="item.execution_ms ? '· ' + (item.execution_ms / 1000).toFixed(1) + 'd' : ''"></span>
                                    </button>
                                    <div class="flex items-center gap-2 text-[10px] font-mono text-muted-mono">
                                        <span x-text="item.created_at || ''"></span>
                                        <button type="button"
                                                @click="copyReply(item.reply_text, idx)"
                                                class="px-2 py-0.5 rounded-md border border-[#241A15]/10 hover:bg-sand/60 text-[10px] text-muted-mono hover:text-ink transition-colors cursor-pointer"
                                                x-text="copiedIdx === idx ? 'Tersalin' : 'Salin'"></button>
                                    </div>
                                </div>

                                {{-- Expandable Trace & Thinking Details --}}
                                <div x-show="item.traceOpen"
                                     x-transition
                                     class="rounded-xl border border-[#241A15]/10 bg-[#FAF7F1] px-3.5 py-2.5 space-y-2">
                                    <div class="flex flex-wrap items-center gap-2 text-[10px] font-mono text-muted-mono pb-1.5 border-b border-[#241A15]/8">
                                        <span class="px-2 py-0.5 rounded-full font-semibold uppercase"
                                              :class="statusBadgeClass(item.status)"
                                              x-text="statusLabel(item.status)"></span>
                                        <span class="uppercase text-burgundy font-semibold" x-text="(item.intent || 'executive').replaceAll('_', ' ')"></span>
                                        <template x-if="item.execution_result && item.execution_result.model">
                                            <span x-text="'· ' + shortModelName(item.execution_result.model)"></span>
                                        </template>
                                        <template x-if="item.execution_result && item.execution_result.context_stats">
                                            <span class="px-1.5 py-0.5 rounded bg-sand/80 text-ink"
                                                  x-text="'Ctx ' + formatTokens(item.execution_result.context_stats.total_tokens) + ' / ' + formatTokens(item.execution_result.context_stats.context_window) + ' (' + item.execution_result.context_stats.usage_pct + '%)'"></span>
                                        </template>
                                        <template x-if="item.execution_result && item.execution_result.context_stats && item.execution_result.context_stats.compacted">
                                            <span class="px-1.5 py-0.5 rounded agy-tag-konteks font-semibold">Auto-Compact</span>
                                        </template>
                                    </div>

                                    <template x-if="item.tool_steps && item.tool_steps.length > 0">
                                        <div class="space-y-1.5">
                                            <template x-for="(st, sIdx) in item.tool_steps" :key="sIdx">
                                                <div class="flex items-start gap-2 text-[11px] font-mono">
                                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase shrink-0"
                                                          :class="stepBadgeClass(st)"
                                                          x-text="stepTag(st)"></span>
                                                    <span class="text-muted-mono leading-relaxed break-words" x-text="stripStepTag(st)"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </template>

                                    <template x-if="item.execution_result && item.execution_result.reasoning">
                                        <div class="pt-1.5 border-t border-[#241A15]/8">
                                            <button type="button"
                                                    @click="item.thinkingOpen = !item.thinkingOpen"
                                                    class="font-mono text-[10px] font-semibold text-burgundy hover:underline cursor-pointer">
                                                <span x-text="item.thinkingOpen ? 'Tutup Proses Berpikir' : 'Lihat Proses Berpikir'"></span>
                                            </button>
                                            <div x-show="item.thinkingOpen"
                                                 class="mt-1.5 p-2.5 rounded-lg bg-ivory border border-[#241A15]/10 font-mono text-[11px] text-muted-mono whitespace-pre-wrap max-h-40 overflow-y-auto"
                                                 x-text="item.execution_result.reasoning"></div>
                                        </div>
                                    </template>
                                </div>

                                {{-- Clean Claude-Style Markdown + LaTeX Reply (with smooth streaming) --}}
                                <div class="agy-prose">
                                    <div x-html="renderMarkdownLatex(item.isStreaming ? (item.displayed_reply || '') : item.reply_text)"></div>
                                    <span x-show="item.isStreaming" class="agy-stream-cursor"></span>
                                </div>

                                {{-- Claude/Antigravity Numbered Choice Widget (1, 2, 3 + 4 Manual Input + Submit) --}}
                                <template x-if="!item.isStreaming && hasInteractiveChoices(item)">
                                    <div class="agy-enter rounded-2xl border border-[#241A15]/12 bg-[#FAF7F1] p-4 space-y-3"
                                         x-data="{
                                             selectedKey: defaultChoiceKey(item),
                                             customText: '',
                                             submitted: false
                                         }">
                                        <div class="space-y-0.5">
                                            <p class="font-mono text-[10px] uppercase tracking-wider font-semibold text-burgundy"
                                               x-text="isClarificationItem(item) ? 'Klarifikasi Sebelum Eksekusi' : 'Langkah Lanjutan yang Disarankan'"></p>
                                            <p class="text-sm font-semibold text-ink"
                                               x-text="choiceHeading(item)"></p>
                                            <template x-if="choiceSubtext(item)">
                                                <p class="text-xs text-muted-mono" x-text="choiceSubtext(item)"></p>
                                            </template>
                                        </div>

                                        <div class="space-y-2">
                                            {{-- Options 1, 2, 3 --}}
                                            <template x-for="(choice, cIdx) in getItemChoices(item)" :key="cIdx">
                                                <button type="button"
                                                        :disabled="loading || submitted"
                                                        @click="selectedKey = String(cIdx)"
                                                        class="agy-choice-row disabled:opacity-60"
                                                        :class="selectedKey === String(cIdx) ? 'is-selected' : ''">
                                                    <span class="agy-choice-num" x-text="cIdx + 1"></span>
                                                    <div class="flex-1 min-w-0 space-y-0.5">
                                                        <div class="flex items-center justify-between gap-2">
                                                            <span class="text-xs font-semibold text-ink" x-text="choice.label"></span>
                                                            <template x-if="choice.recommended">
                                                                <span class="font-mono text-[9px] uppercase px-1.5 py-0.5 rounded bg-burgundy/10 text-burgundy font-semibold shrink-0">Rekomendasi</span>
                                                            </template>
                                                        </div>
                                                        <template x-if="choice.description">
                                                            <p class="text-[11px] text-muted-mono leading-snug" x-text="choice.description"></p>
                                                        </template>
                                                    </div>
                                                </button>
                                            </template>

                                            {{-- Option 4 (or N+1): Manual Free-Text Input --}}
                                            <div @click="selectedKey = 'custom'"
                                                 class="agy-choice-row"
                                                 :class="selectedKey === 'custom' ? 'is-selected' : ''">
                                                <span class="agy-choice-num" x-text="getItemChoices(item).length + 1"></span>
                                                <div class="flex-1 min-w-0">
                                                    <input type="text"
                                                           x-model="customText"
                                                           :disabled="loading || submitted"
                                                           @focus="selectedKey = 'custom'"
                                                           @keydown.enter.prevent="if (customText.trim()) { submitted = true; runQuick(customText.trim()); }"
                                                           placeholder="Lainnya: ketik jawaban atau instruksi Anda sendiri..."
                                                           class="w-full bg-transparent text-xs text-ink placeholder:text-muted-mono/75 focus:outline-none">
                                                </div>
                                            </div>
                                        </div>

                                        <div class="flex items-center justify-between gap-2 pt-1">
                                            <span class="text-[11px] text-muted-mono"
                                                  x-text="submitted ? 'Pilihan telah dikirim ke agen.' : 'Pilih nomor di atas atau ketik manual lalu kirim.'"></span>
                                            <button type="button"
                                                    :disabled="loading || submitted || (selectedKey === 'custom' ? !customText.trim() : selectedKey === null)"
                                                    @click="
                                                        const choices = getItemChoices(item);
                                                        const payload = selectedKey === 'custom'
                                                            ? customText.trim()
                                                            : (choices[Number(selectedKey)]?.command || choices[Number(selectedKey)]?.label || '');
                                                        if (payload) { submitted = true; runQuick(payload); }
                                                    "
                                                    class="px-4 py-1.5 rounded-lg bg-burgundy hover:bg-burgundy-dark disabled:opacity-45 text-[#FAF7F1] text-xs font-semibold transition-colors cursor-pointer shrink-0">
                                                <span x-text="submitted ? 'Terkirim' : 'Kirim Pilihan'"></span>
                                            </button>
                                        </div>
                                    </div>
                                </template>

                                {{-- Existing Proof Cards --}}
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
                                                                    <a :href="'/storage/' + ord.pdf_storage_path" target="_blank" rel="noopener noreferrer" class="font-semibold text-burgundy hover:underline">PDF</a>
                                                                </template>
                                                                <template x-if="ord.confirm_url">
                                                                    <a :href="ord.confirm_url" target="_blank" rel="noopener noreferrer" class="font-semibold text-[#065F46] hover:underline">Link Mitra</a>
                                                                </template>
                                                            </td>
                                                        </tr>
                                                    </template>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </template>

                                <template x-if="item.execution_result && item.execution_result.type === 'partnership_lock'">
                                    <div class="bg-[#ECFDF5] rounded-xl border border-[#A7F3D0] p-3.5 text-xs space-y-1 text-[#065F46]">
                                        <p class="font-mono text-[10px] uppercase tracking-wider font-bold">Bukti Penguncian Ruang Kerja Sama</p>
                                        <p class="font-semibold" x-text="item.execution_result.organization_name + ' · ' + item.execution_result.event_title"></p>
                                        <p class="font-mono" x-text="'Kode Booking: ' + item.execution_result.booking_code + ' · ' + item.execution_result.table + ' · ' + item.execution_result.schedule"></p>
                                    </div>
                                </template>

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

                {{-- Instant Optimistic User Bubble + Animated Working Indicator --}}
                <div x-show="loading" x-cloak class="space-y-3 agy-enter">
                    <template x-if="pendingCommand">
                        <div class="flex justify-end">
                            <div class="bg-burgundy text-[#FAF7F1] rounded-2xl rounded-br-sm px-4 py-2.5 max-w-[82%] text-sm leading-relaxed shadow-xs">
                                <p class="whitespace-pre-line" x-text="pendingCommand"></p>
                            </div>
                        </div>
                    </template>
                    <div class="flex justify-start">
                        <div class="bg-[#FAF7F1] border border-burgundy/25 rounded-2xl rounded-bl-sm px-4 py-3 max-w-[85%] space-y-1.5 shadow-xs">
                            <div class="flex items-center gap-2">
                                <span style="width:8px;height:8px;border-radius:999px;background:#6E1E2B;" class="agy-pulse-dot shrink-0"></span>
                                <span class="font-mono text-[11px] font-semibold text-burgundy" x-text="activeWorkingPhase"></span>
                            </div>
                            <p class="text-[11px] text-muted-mono font-mono">
                                Menjalankan tool agentic &amp; memvalidasi guardrail bisnis...
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Fixed Bottom Composer --}}
            <div class="p-3.5 border-t border-[#241A15]/10 bg-[#FAF7F1] space-y-2.5 shrink-0">
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($quickPrompts as $qp)
                        <button type="button"
                                :disabled="loading"
                                @click="runQuick(@js($qp))"
                                class="px-3 py-1.5 rounded-full bg-ivory hover:bg-burgundy hover:text-[#FAF7F1] border border-[#241A15]/14 text-ink text-[11px] font-medium text-left transition-colors disabled:opacity-50 cursor-pointer">
                            {{ \Illuminate\Support\Str::limit($qp, 58) }}
                        </button>
                    @endforeach
                </div>

                <form @submit.prevent="submitCommand()" class="flex items-end gap-2">
                    <label for="owner-command-input" class="sr-only">Tulis perintah bisnis ke Agentic AI</label>
                    <textarea id="owner-command-input"
                              x-ref="cmdInput"
                              rows="1"
                              x-model="commandInput"
                              :disabled="loading"
                              @input="autoResizeInput()"
                              @keydown.enter.prevent="if (!$event.shiftKey) { submitCommand(); } else { commandInput += '\n'; $nextTick(() => autoResizeInput()); }"
                              placeholder="Tulis perintah ke agen... (Enter kirim, Shift+Enter baris baru)"
                              class="agy-composer-textarea flex-1 rounded-xl bg-white border border-[#241A15]/20 text-sm text-ink placeholder:text-muted-mono/65 focus:border-burgundy focus:outline-none"></textarea>
                    <button type="submit"
                            :disabled="loading || !commandInput.trim()"
                            class="h-11 px-5 rounded-xl bg-burgundy hover:bg-burgundy-dark disabled:opacity-50 text-[#FAF7F1] text-sm font-semibold shrink-0 transition-colors cursor-pointer">
                        <span x-text="loading ? 'Memproses...' : 'Perintahkan AI'"></span>
                    </button>
                </form>
                <p x-show="errorMsg" x-cloak class="text-xs font-medium text-[#9F1239]" x-text="errorMsg"></p>
            </div>
        </div>
    </div>

    {{-- Right Rail: Live Decision Context Snapshot (Independently Scrollable) --}}
    <aside class="agy-context-rail space-y-4">
        {{-- Live AI Proposal Approvals Queue --}}
        <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs space-y-2.5">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-serif text-base font-semibold text-ink">Persetujuan Proposal AI</h2>
                <span class="font-mono text-[10px] font-semibold px-2 py-0.5 rounded-full"
                      :class="pendingProposals.length > 0 ? 'agy-badge-warn' : 'bg-sand text-muted-mono'"
                      x-text="pendingProposals.length + ' menunggu'"></span>
            </div>

            <template x-if="pendingProposals.length === 0">
                <p class="text-xs text-muted-mono">Belum ada proposal promo/aksi AI menunggu persetujuan.</p>
            </template>

            <div class="space-y-2.5">
                <template x-for="prop in pendingProposals" :key="prop.id">
                    <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/12 p-3 text-xs space-y-2 agy-enter">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono text-[10px] font-bold text-burgundy" x-text="prop.proposal_code"></span>
                            <span class="font-mono text-[10px] text-muted-mono" x-text="prop.created_at || ''"></span>
                        </div>
                        <p class="font-semibold text-ink leading-snug" x-text="prop.title"></p>
                        <template x-if="prop.payload && (prop.payload.promo_price_idr || prop.payload.estimated_margin_pct)">
                            <p class="font-mono text-[10px] text-muted-mono tabular-nums"
                               x-text="(prop.payload.promo_price_idr ? 'Rp ' + Number(prop.payload.promo_price_idr).toLocaleString('id-ID') : '') + (prop.payload.estimated_margin_pct ? ' · Margin ' + prop.payload.estimated_margin_pct + '%' : '')"></p>
                        </template>
                        <div class="flex items-center gap-1.5 pt-0.5">
                            <button type="button"
                                    :disabled="decidingProposalId === prop.id"
                                    @click="decideProposal(prop, 'approve')"
                                    class="flex-1 py-1.5 px-2.5 rounded-lg bg-burgundy hover:bg-burgundy-dark disabled:opacity-50 text-[#FAF7F1] text-[11px] font-semibold transition-colors cursor-pointer">
                                Setujui
                            </button>
                            <button type="button"
                                    :disabled="decidingProposalId === prop.id"
                                    @click="confirmProposalDecision(prop, 'reject')"
                                    class="py-1.5 px-2.5 rounded-lg border border-[#241A15]/15 bg-white hover:bg-rose-50 hover:text-[#9F1239] disabled:opacity-50 text-ink text-xs font-medium transition-colors cursor-pointer">
                                Tolak
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </section>

        <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs space-y-2.5">
            <div class="flex items-center justify-between">
                <h2 class="font-serif text-base font-semibold text-ink">Peringatan Stok Aktif</h2>
                <a href="{{ route('owner.stock-alerts.index') }}" class="text-xs font-semibold text-burgundy hover:underline">Kelola</a>
            </div>
            @forelse ($pendingAlerts as $alert)
                @php $po = $alert->supplierOrders->sortByDesc('id')->first(); @endphp
                <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/10 p-2.5 text-xs space-y-1">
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

        <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs space-y-2.5">
            <div class="flex items-center justify-between">
                <h2 class="font-serif text-base font-semibold text-ink">Proposal Kerja Sama</h2>
                <a href="{{ route('owner.decisions.index') }}" class="text-xs font-semibold text-burgundy hover:underline">Detail</a>
            </div>
            @forelse ($pendingPartnerships as $inq)
                <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/10 p-2.5 text-xs space-y-1">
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

        <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs space-y-2">
            <h2 class="font-serif text-base font-semibold text-ink">Batas Guardrail Aktif</h2>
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
<script src="https://cdn.jsdelivr.net/npm/marked@12.0.2/marked.min.js" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.js" crossorigin="anonymous"></script>
<script>
function ownerCommandConsole(config) {
    const workingPhases = [
        'Membaca konteks database BRISE...',
        'Menganalisis guardrail & parameter bisnis...',
        'Menjalankan tool agentic & menyusun rekomendasi...',
        'Memformat laporan & kalkulasi akhir...'
    ];

    return {
        loading: false,
        errorMsg: '',
        commandInput: '',
        pendingCommand: '',
        copiedIdx: null,
        phaseIdx: 0,
        phaseTimer: null,
        streamTimer: null,
        historyOpen: window.innerWidth >= 768,
        threads: Array.isArray(config.initialThreads) ? config.initialThreads : [],
        pendingProposals: Array.isArray(config.initialPendingProposals) ? config.initialPendingProposals : [],
        decidingProposalId: null,
        activeThreadId: null,
        editingThreadId: null,
        editingTitle: '',
        get activeThread() {
            return this.threads.find(t => t.id === this.activeThreadId) || null;
        },
        get activeMessages() {
            return this.activeThread ? (this.activeThread.messages || []) : [];
        },
        get activeThreadTitle() {
            return this.activeThread ? this.activeThread.title : 'Percakapan Baru';
        },
        get activeWorkingPhase() {
            return workingPhases[this.phaseIdx % workingPhases.length];
        },
        init() {
            if (window.marked) {
                window.marked.setOptions({ breaks: true, gfm: true });
            }
            this.$watch('commandInput', () => this.$nextTick(() => this.autoResizeInput()));
            if (this.threads.length > 0 && !(config.initialCommand && config.initialCommand.trim() !== '')) {
                this.activeThreadId = this.threads[0].id;
            }
            this.scrollToBottom();
            if (config.initialCommand && config.initialCommand.trim() !== '') {
                this.activeThreadId = null;
                this.commandInput = config.initialCommand.trim();
                this.submitCommand();
            }
        },
        autoResizeInput() {
            const el = this.$refs.cmdInput;
            if (!el) return;
            el.style.height = 'auto';
            const nextHeight = Math.min(Math.max(el.scrollHeight, 44), 168);
            el.style.height = nextHeight + 'px';
            el.style.overflowY = el.scrollHeight > 168 ? 'auto' : 'hidden';
        },
        confirmProposalDecision(prop, decision) {
            if (decision === 'reject') {
                window.dispatchEvent(new CustomEvent('brise-confirm', {
                    detail: {
                        title: 'Tolak Proposal AI?',
                        message: `Proposal "${prop.title}" (${prop.proposal_code}) akan ditolak dan tidak dijalankan.`,
                        confirmText: 'Ya, Tolak',
                        variant: 'danger',
                        onConfirm: () => this.decideProposal(prop, 'reject'),
                    }
                }));
                return;
            }
            this.decideProposal(prop, decision);
        },
        async decideProposal(prop, decision) {
            if (this.decidingProposalId) return;
            this.decidingProposalId = prop.id;
            this.errorMsg = '';
            const url = config.decideProposalUrlTemplate.replace('__PROPOSAL__', encodeURIComponent(prop.id));
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': config.csrfToken
                    },
                    body: JSON.stringify({ decision })
                });
                if (res.ok) {
                    this.pendingProposals = this.pendingProposals.filter(p => p.id !== prop.id);
                } else {
                    const errData = await res.json().catch(() => ({}));
                    this.errorMsg = errData.message || 'Gagal memproses keputusan proposal. Silakan coba lagi.';
                }
            } catch (_) {
                this.errorMsg = 'Gagal memproses keputusan proposal.';
            } finally {
                this.decidingProposalId = null;
            }
        },
        startStreamReveal(msg) {
            clearInterval(this.streamTimer);
            const fullText = String(msg.reply_text || '');
            if (fullText.length < 40) {
                msg.displayed_reply = fullText;
                msg.isStreaming = false;
                this.scrollToBottom();
                return;
            }
            // Tokenize keeping LaTeX blocks atomic so math renders cleanly during stream
            const chunks = fullText.match(/(\$\$[\s\S]+?\$\$|\\\[[\s\S]+?\\\]|\\\([\s\S]+?\\\)|\$[^$\n]+?\$|\S+\s*|\n+)/g) || [fullText];
            let cursor = 0;
            const wordsPerTick = chunks.length > 220 ? 5 : (chunks.length > 100 ? 3 : 2);
            msg.displayed_reply = '';
            msg.isStreaming = true;

            this.streamTimer = setInterval(() => {
                const slice = chunks.slice(cursor, cursor + wordsPerTick).join('');
                msg.displayed_reply += slice;
                cursor += wordsPerTick;
                this.scrollToBottom();
                if (cursor >= chunks.length) {
                    clearInterval(this.streamTimer);
                    this.streamTimer = null;
                    msg.displayed_reply = fullText;
                    msg.isStreaming = false;
                    this.scrollToBottom();
                }
            }, 22);
        },
        startNewChat() {
            this.activeThreadId = null;
            this.editingThreadId = null;
            this.errorMsg = '';
            if (window.innerWidth < 768) this.historyOpen = false;
            this.$nextTick(() => document.getElementById('owner-command-input')?.focus());
        },
        selectThread(threadId) {
            this.activeThreadId = threadId;
            this.editingThreadId = null;
            this.errorMsg = '';
            if (window.innerWidth < 768) this.historyOpen = false;
            this.scrollToBottom();
        },
        beginRename(thread) {
            this.editingThreadId = thread.id;
            this.editingTitle = thread.title || '';
        },
        cancelRename() {
            this.editingThreadId = null;
            this.editingTitle = '';
        },
        async saveRename(thread) {
            const newTitle = this.editingTitle.trim();
            if (newTitle.length < 2) return;
            const url = config.renameUrlTemplate.replace('__THREAD__', encodeURIComponent(thread.id));
            try {
                const res = await fetch(url, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': config.csrfToken
                    },
                    body: JSON.stringify({ title: newTitle })
                });
                if (res.ok) {
                    const data = await res.json().catch(() => ({}));
                    thread.title = data.title || newTitle;
                    this.cancelRename();
                } else {
                    const err = await res.json().catch(() => ({}));
                    this.errorMsg = err.message || 'Gagal mengubah judul riwayat chat.';
                }
            } catch (_) {
                this.errorMsg = 'Gagal mengubah judul riwayat chat.';
            }
        },
        confirmDeleteThread(thread) {
            window.dispatchEvent(new CustomEvent('brise-confirm', {
                detail: {
                    title: 'Hapus Riwayat Percakapan?',
                    message: `Riwayat chat "${thread.title || 'Tanpa judul'}" akan dihapus permanen.`,
                    confirmText: 'Ya, Hapus',
                    variant: 'danger',
                    onConfirm: () => this.deleteThread(thread),
                }
            }));
        },
        async deleteThread(thread) {
            const url = config.deleteUrlTemplate.replace('__THREAD__', encodeURIComponent(thread.id));
            try {
                const res = await fetch(url, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': config.csrfToken
                    }
                });
                if (res.ok) {
                    this.threads = this.threads.filter(t => t.id !== thread.id);
                    if (this.activeThreadId === thread.id) {
                        this.activeThreadId = this.threads.length > 0 ? this.threads[0].id : null;
                    }
                } else {
                    const err = await res.json().catch(() => ({}));
                    this.errorMsg = err.message || 'Gagal menghapus riwayat chat.';
                }
            } catch (_) {
                this.errorMsg = 'Gagal menghapus riwayat chat.';
            }
        },
        startPhaseCycle() {
            this.phaseIdx = 0;
            clearInterval(this.phaseTimer);
            this.phaseTimer = setInterval(() => {
                this.phaseIdx = (this.phaseIdx + 1) % workingPhases.length;
            }, 2200);
        },
        stopPhaseCycle() {
            clearInterval(this.phaseTimer);
            this.phaseTimer = null;
        },
        runQuick(text) {
            if (!text || this.loading) return;
            this.commandInput = text;
            this.submitCommand();
        },
        async copyReply(text, idx) {
            try {
                await navigator.clipboard.writeText(text || '');
                this.copiedIdx = idx;
                setTimeout(() => { if (this.copiedIdx === idx) this.copiedIdx = null; }, 1600);
            } catch (_) {}
        },
        shortModelName(model) {
            if (!model) return '';
            const parts = String(model).split('/');
            return parts[parts.length - 1];
        },
        statusLabel(status) {
            if (status === 'needs_clarification') return 'Klarifikasi';
            if (status === 'failed') return 'Gagal';
            return 'Selesai';
        },
        statusBadgeClass(status) {
            if (status === 'needs_clarification') return 'agy-badge-warn';
            if (status === 'failed') return 'agy-badge-err';
            return 'agy-badge-ok';
        },
        statusDotColor(status) {
            if (status === 'needs_clarification') return '#F59E0B';
            if (status === 'failed') return '#E11D48';
            return '#10B981';
        },
        stepTag(step) {
            const s = String(step || '');
            if (s.startsWith('[Mata]')) return 'MATA';
            if (s.startsWith('[Tangan]')) return 'TANGAN';
            if (s.startsWith('[Klarifikasi]')) return 'TANYA';
            if (s.startsWith('[Rekomendasi]')) return 'SARAN';
            if (s.startsWith('[Konteks]')) return 'KONTEKS';
            return 'INFO';
        },
        stepBadgeClass(step) {
            const tag = this.stepTag(step);
            if (tag === 'MATA') return 'agy-tag-mata';
            if (tag === 'TANGAN') return 'agy-tag-tangan';
            if (tag === 'TANYA') return 'agy-tag-tanya';
            if (tag === 'SARAN') return 'agy-tag-saran';
            if (tag === 'KONTEKS') return 'agy-tag-konteks';
            return 'bg-sand text-ink';
        },
        stripStepTag(step) {
            return String(step || '').replace(/^\[(Mata|Tangan|Klarifikasi|Rekomendasi|Konteks)\]\s*/i, '');
        },
        formatTokens(n) {
            const num = Number(n || 0);
            if (num >= 1000) return (num / 1000).toFixed(num >= 10000 ? 0 : 1) + 'K';
            return String(num);
        },
        priorityLabel(priority) {
            if (priority === 'high') return 'Prioritas Tinggi';
            if (priority === 'medium') return 'Disarankan';
            return 'Opsional';
        },
        priorityBadgeClass(priority) {
            if (priority === 'high') return 'agy-badge-err';
            if (priority === 'medium') return 'agy-badge-warn';
            return 'bg-sand text-muted-mono';
        },
        escapeHtml(str) {
            return String(str || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
        },
        traceSummaryLine(item) {
            const count = Array.isArray(item.tool_steps) ? item.tool_steps.length : 0;
            if (item.status === 'failed') return 'Gagal memproses permintaan';
            if (count > 0) return `Selesai memeriksa ${count} langkah agen`;
            return 'Ringkasan eksekusi agen';
        },
        isClarificationItem(item) {
            return Boolean(item?.execution_result?.clarification?.question);
        },
        getItemChoices(item) {
            if (this.isClarificationItem(item)) {
                const opts = Array.isArray(item.execution_result.clarification.options)
                    ? item.execution_result.clarification.options
                    : [];
                return opts.slice(0, 3).map(o => ({
                    label: o.label || '',
                    description: o.description || '',
                    command: o.command || o.label || '',
                    recommended: Boolean(o.recommended)
                }));
            }
            const acts = Array.isArray(item?.execution_result?.recommended_actions)
                ? item.execution_result.recommended_actions
                : [];
            return acts.slice(0, 3).map(a => ({
                label: a.title || '',
                description: a.description || '',
                command: a.command || a.title || '',
                recommended: a.priority === 'high'
            }));
        },
        hasInteractiveChoices(item) {
            return this.getItemChoices(item).length > 0;
        },
        choiceHeading(item) {
            if (this.isClarificationItem(item)) {
                return item.execution_result.clarification.question;
            }
            return 'Pilih aksi lanjutan yang ingin dijalankan:';
        },
        choiceSubtext(item) {
            if (this.isClarificationItem(item)) {
                return item.execution_result.clarification.context || '';
            }
            return '';
        },
        defaultChoiceKey(item) {
            const choices = this.getItemChoices(item);
            if (choices.length === 0) return 'custom';
            const recIdx = choices.findIndex(c => c.recommended);
            return String(recIdx >= 0 ? recIdx : 0);
        },
        sanitizeHtml(dirtyHtml) {
            const doc = new DOMParser().parseFromString(String(dirtyHtml || ''), 'text/html');
            const blockedTags = ['script', 'iframe', 'object', 'embed', 'style', 'link', 'meta', 'base', 'form', 'svg', 'math', 'template', 'textarea', 'noscript'];
            blockedTags.forEach((tag) => {
                doc.body.querySelectorAll(tag).forEach((el) => el.remove());
            });
            doc.body.querySelectorAll('*').forEach((el) => {
                for (const attr of Array.from(el.attributes)) {
                    const name = attr.name.toLowerCase();
                    const val = (attr.value || '').replace(/[\s\u0000-\u001F]+/g, '').toLowerCase();
                    if (name.startsWith('on') || name === 'srcdoc' || name === 'formaction') {
                        el.removeAttribute(attr.name);
                    } else if ((name === 'href' || name === 'src' || name === 'xlink:href') && (val.startsWith('javascript:') || val.startsWith('vbscript:') || val.startsWith('data:'))) {
                        el.removeAttribute(attr.name);
                    }
                }
                if (el.tagName === 'A' && el.hasAttribute('href')) {
                    el.setAttribute('rel', 'noopener noreferrer');
                }
            });
            return doc.body.innerHTML;
        },
        renderMarkdownLatex(rawText) {
            if (!rawText) return '';
            const mathBlocks = [];
            const storeMath = (expr, displayMode) => {
                const token = `@@KATEX_BLOCK_${mathBlocks.length}@@`;
                let rendered = this.escapeHtml(expr);
                if (window.katex) {
                    try {
                        rendered = window.katex.renderToString(expr.trim(), {
                            displayMode,
                            throwOnError: false,
                            strict: false,
                            trust: false
                        });
                    } catch (_) {}
                }
                mathBlocks.push({ token, html: rendered });
                return token;
            };

            let text = String(rawText);
            text = text.replace(/\$\$([\s\S]+?)\$\$/g, (_, m) => storeMath(m, true));
            text = text.replace(/\\\[([\s\S]+?)\\\]/g, (_, m) => storeMath(m, true));
            text = text.replace(/\\\(([\s\S]+?)\\\)/g, (_, m) => storeMath(m, false));
            text = text.replace(/(?<!\$)\$(?!\$)([^$\n]+?)(?<!\$)\$(?!\$)/g, (_, m) => storeMath(m, false));

            let html = window.marked
                ? window.marked.parse(text)
                : '<p>' + this.escapeHtml(text).replace(/\n/g, '<br>') + '</p>';

            html = this.sanitizeHtml(html);
            html = html.replace(/<table>/g, '<div class="agy-table-wrap"><table>').replace(/<\/table>/g, '</table></div>');

            for (const block of mathBlocks) {
                html = html.replaceAll(block.token, block.html);
            }
            return html;
        },
        async submitCommand() {
            const cmd = this.commandInput.trim();
            if (!cmd || this.loading) return;
            this.errorMsg = '';
            this.pendingCommand = cmd;
            this.loading = true;
            this.commandInput = '';
            this.startPhaseCycle();
            this.scrollToBottom();

            try {
                const res = await fetch(config.executeUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': config.csrfToken
                    },
                    body: JSON.stringify({
                        command: cmd,
                        thread_id: this.activeThreadId
                    })
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.errorMsg = data.message || 'Perintah tidak dapat diproses.';
                    this.commandInput = cmd;
                    return;
                }

                const msg = {
                    id: data.id,
                    command_text: cmd,
                    reply_text: data.reply_text,
                    displayed_reply: '',
                    isStreaming: true,
                    intent: data.intent,
                    status: data.status,
                    tool_steps: data.tool_steps || [],
                    execution_result: data.execution_result || null,
                    execution_ms: data.execution_ms || null,
                    created_at: data.created_at || 'Baru saja',
                    traceOpen: false,
                    thinkingOpen: false
                };

                if (Array.isArray(data.pending_proposals)) {
                    this.pendingProposals = data.pending_proposals;
                }

                const tid = data.thread_id || 'legacy';
                let thread = this.threads.find(t => t.id === tid);
                if (!thread) {
                    thread = {
                        id: tid,
                        title: data.thread_title || cmd.slice(0, 44),
                        updated_at: data.updated_at || 'Baru saja',
                        messages: []
                    };
                    this.threads.unshift(thread);
                } else {
                    thread.updated_at = data.updated_at || 'Baru saja';
                    if (data.thread_title) thread.title = data.thread_title;
                    this.threads = [thread, ...this.threads.filter(t => t.id !== tid)];
                }

                thread.messages.push(msg);
                this.activeThreadId = tid;
                this.$nextTick(() => this.startStreamReveal(thread.messages[thread.messages.length - 1]));
            } catch (e) {
                this.errorMsg = 'Koneksi ke Executive Command Agent terputus. Coba kirim ulang.';
                this.commandInput = cmd;
            } finally {
                this.loading = false;
                this.pendingCommand = '';
                this.stopPhaseCycle();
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
