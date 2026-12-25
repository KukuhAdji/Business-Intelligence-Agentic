@extends('layouts.portal')

@section('title', 'Rekomendasi Menu AI')

@section('content')
<div class="max-w-7xl mx-auto px-5 sm:px-8 py-10 sm:py-12 space-y-6"
     x-data="menuAiConcierge({
         recommendUrl: '{{ route('customer.menu-ai.recommend') }}',
         bookingBaseUrl: '{{ route('customer.booking') }}',
         csrfToken: '{{ csrf_token() }}',
         initialQuery: @js($initialQuery)
     })"
     x-init="init()">

    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div class="space-y-1.5">
            <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy">Customer Concierge Agent</p>
            <h1 class="font-serif text-3xl sm:text-4xl font-semibold text-ink leading-tight tracking-[-0.02em]">
                Rekomendasi Menu <span class="italic text-burgundy">Sesuai Referensi Anda.</span>
            </h1>
            <p class="text-sm text-muted-mono max-w-2xl leading-relaxed">
                Sebutkan profil rasa, pantangan susu sapi, suasana aktivitas, atau batas anggaran. Agentic AI mencocokkannya langsung dengan stok menu aktif hari ini.
            </p>
        </div>
        <span class="self-start sm:self-auto px-3 py-1.5 rounded-full bg-ivory border border-[#241A15]/12 text-muted-mono font-mono text-[11px]">
            Sesi: <span class="text-ink">{{ \Illuminate\Support\Str::limit($sessionId, 16, '') }}</span>
        </span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {{-- Left Column (7/12): Conversational Reference Input --}}
        <div class="lg:col-span-7 bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs flex flex-col min-h-[540px] lg:h-[640px]">
            <div class="px-5 py-3.5 border-b border-[#241A15]/10 flex items-center justify-between gap-3 bg-[#FAF7F1] rounded-t-2xl">
                <div>
                    <p class="text-sm font-semibold text-ink">AI Barista BRISE Jember</p>
                    <p class="font-mono text-[11px] text-muted-mono">Kurasi berdasarkan resep BOM &amp; stok bahan aktif</p>
                </div>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold border"
                      :class="aiConnected === false ? 'bg-[#FFFBEB] text-[#92400E] border-[#FDE68A]' : 'bg-[#ECFDF5] text-[#065F46] border-[#A7F3D0]'">
                    <span class="w-2 h-2 rounded-full" :class="aiConnected === false ? 'bg-amber-600' : 'bg-[#065F46]'"></span>
                    <span x-text="aiConnected === false ? 'Mode Katalog DB' : 'AI Aktif'"></span>
                </span>
            </div>

            <div x-ref="chatScroll" class="flex-1 overflow-y-auto p-5 space-y-4">
                <template x-for="(msg, idx) in messages" :key="idx">
                    <div :class="msg.sender === 'user' ? 'flex justify-end' : 'flex justify-start'">
                        <div :class="msg.sender === 'user'
                                ? 'bg-burgundy text-[#FAF7F1] rounded-2xl rounded-br-xs px-4 py-3 max-w-[85%] text-sm leading-relaxed'
                                : 'bg-[#F6F1E7] text-ink border border-[#241A15]/10 rounded-2xl rounded-bl-xs px-4 py-3 max-w-[90%] text-sm leading-relaxed space-y-2'">
                            <template x-if="msg.toolSteps && msg.toolSteps.length > 0">
                                <div class="space-y-1 pb-2 border-b border-[#241A15]/10">
                                    <template x-for="(step, sIdx) in msg.toolSteps" :key="sIdx">
                                        <p class="font-mono text-[11px] text-muted-mono" x-text="'· ' + step"></p>
                                    </template>
                                </div>
                            </template>
                            <p class="whitespace-pre-line" x-text="msg.text"></p>
                        </div>
                    </div>
                </template>

                <div x-show="loading" x-cloak class="flex justify-start">
                    <div class="bg-[#F6F1E7] border border-[#241A15]/10 rounded-2xl px-4 py-3 space-y-1">
                        <p class="font-mono text-[11px] text-muted-mono">Mencocokkan referensi menu dengan stok aktif hari ini...</p>
                    </div>
                </div>
            </div>

            <div class="p-4 border-t border-[#241A15]/10 space-y-3 bg-ivory rounded-b-2xl">
                <div class="flex flex-wrap gap-2">
                    <button type="button"
                            @click="applyChip('Kopi creamy ramah lambung oat milk di bawah 30rb')"
                            class="min-h-11 px-3.5 rounded-full bg-sand/75 hover:bg-burgundy hover:text-[#FAF7F1] border border-[#241A15]/12 text-ink text-xs font-medium transition-colors">
                        Kopi creamy ramah lambung &lt; 30rb
                    </button>
                    <button type="button"
                            @click="applyChip('Minuman segar non-kopi buat siang panas di Jember')"
                            class="min-h-11 px-3.5 rounded-full bg-sand/75 hover:bg-burgundy hover:text-[#FAF7F1] border border-[#241A15]/12 text-ink text-xs font-medium transition-colors">
                        Minuman segar non-kopi siang panas
                    </button>
                    <button type="button"
                            @click="applyChip('Paket hemat nugas malam kopi bold sama pastry manis budget 45rb')"
                            class="min-h-11 px-3.5 rounded-full bg-sand/75 hover:bg-burgundy hover:text-[#FAF7F1] border border-[#241A15]/12 text-ink text-xs font-medium transition-colors">
                        Paket hemat nugas malam + pastry
                    </button>
                </div>

                <form @submit.prevent="sendPrompt()" class="flex flex-col sm:flex-row gap-2">
                    <label for="menu-ai-prompt" class="sr-only">Tulis referensi rasa atau anggaran menu</label>
                    <input id="menu-ai-prompt"
                           type="text"
                           x-model="promptInput"
                           :disabled="loading"
                           placeholder="Misal: Saya mau nugas 3 jam, suka kopi creamy bebas susu sapi, budget 45rb plus camilan..."
                           class="flex-1 min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/65 focus:border-burgundy">
                    <button type="submit"
                            :disabled="loading || !promptInput.trim()"
                            class="min-h-11 px-5 rounded-xl bg-burgundy hover:bg-burgundy-dark disabled:opacity-50 text-[#FAF7F1] text-sm font-semibold transition-colors shrink-0">
                        Minta Rekomendasi Menu
                    </button>
                </form>

                <p x-show="errorMsg" x-cloak class="text-xs font-medium text-[#9F1239]" x-text="errorMsg"></p>
            </div>
        </div>

        {{-- Right Column (5/12): Live Curated Menu Match Cards --}}
        <div class="lg:col-span-5 space-y-4">
            <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 class="font-serif text-xl font-semibold text-ink">Hasil Kurasi Personal</h2>
                        <p class="text-xs text-muted-mono">Diperbarui otomatis sesuai referensi dan stok aktif.</p>
                    </div>
                    <span class="font-mono text-xs font-semibold text-burgundy tabular-nums"
                          x-text="recommendations.length + ' pilihan'"></span>
                </div>

                {{-- Loading Skeleton --}}
                <div x-show="loading" x-cloak class="space-y-3">
                    <div class="h-28 rounded-xl bg-sand/70"></div>
                    <div class="h-28 rounded-xl bg-sand/70"></div>
                </div>

                {{-- Empty State --}}
                <div x-show="!loading && recommendations.length === 0"
                     class="bg-[#FAF7F1] border border-[#241A15]/10 rounded-xl p-6 text-center space-y-2">
                    <p class="text-sm font-semibold text-ink">Belum ada kurasi menu di sesi ini.</p>
                    <p class="text-xs text-muted-mono leading-relaxed">
                        Ketik preferensi rasa atau klik salah satu chip cepat di kiri untuk melihat kurasi menu yang tersedia hari ini.
                    </p>
                </div>

                {{-- Curated Cards --}}
                <div x-show="!loading && recommendations.length > 0" x-cloak class="space-y-3">
                    <template x-for="item in recommendations" :key="item.sku">
                        <article class="rounded-xl border border-[#241A15]/12 bg-[#FAF7F1] overflow-hidden flex flex-col sm:flex-row">
                            <div class="sm:w-28 aspect-[4/3] sm:aspect-auto bg-sand/60 shrink-0 overflow-hidden">
                                <template x-if="item.image_url">
                                    <img :src="item.image_url" :alt="item.name" width="240" height="180" class="w-full h-full object-cover">
                                </template>
                                <template x-if="!item.image_url">
                                    <div class="w-full h-full min-h-24 flex items-center justify-center font-mono text-[10px] text-muted-mono p-2 text-center"
                                         x-text="item.category"></div>
                                </template>
                            </div>
                            <div class="p-3.5 flex-1 flex flex-col justify-between gap-2">
                                <div class="space-y-1">
                                    <div class="flex items-start justify-between gap-2">
                                        <h3 class="font-semibold text-sm text-ink leading-snug" x-text="item.name"></h3>
                                        <span class="font-mono text-xs font-bold text-burgundy shrink-0 tabular-nums"
                                              x-text="'Rp ' + Number(item.price_idr).toLocaleString('id-ID')"></span>
                                    </div>
                                    <p class="text-xs text-[#065F46] font-medium" x-text="'Cocok: ' + item.match_reason"></p>
                                    <div class="flex flex-wrap gap-1 pt-0.5">
                                        <template x-for="tag in (item.taste_tags || []).slice(0, 3)" :key="tag">
                                            <span class="px-2 py-0.5 rounded-full bg-sand text-ink font-mono text-[10px]" x-text="tag"></span>
                                        </template>
                                    </div>
                                </div>

                                <button type="button"
                                        @click="toggleSelection(item)"
                                        :class="isSelected(item.sku) ? 'bg-burgundy text-[#FAF7F1] border-burgundy' : 'bg-ivory text-ink border-[#241A15]/20 hover:border-burgundy'"
                                        class="min-h-11 w-full px-3 rounded-lg border text-xs font-semibold transition-colors">
                                    <span x-text="isSelected(item.sku) ? 'Terpilih untuk Booking (Klik batal)' : 'Sertakan ke Booking Tempat'"></span>
                                </button>
                            </div>
                        </article>
                    </template>
                </div>

                {{-- Sticky Booking Carry-Over Summary --}}
                <div class="pt-3 border-t border-[#241A15]/10 space-y-3">
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-muted-mono">Estimasi Total Pilihan (<span class="font-mono tabular-nums" x-text="selectedItems.length"></span> menu)</span>
                        <span class="font-mono text-sm font-bold text-ink tabular-nums"
                              x-text="'Rp ' + Number(selectedTotal).toLocaleString('id-ID')"></span>
                    </div>

                    <a :href="bookingUrl()"
                       class="min-h-11 w-full inline-flex items-center justify-center px-5 rounded-full bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-sm font-semibold transition-colors">
                        Booking Tempat dengan Pilihan Menu Ini
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function menuAiConcierge(config) {
    return {
        loading: false,
        aiConnected: null,
        promptInput: '',
        errorMsg: '',
        recommendations: [],
        selectedItems: [],
        messages: [
            {
                sender: 'agent',
                text: 'Halo, ceritakan minuman atau camilan yang sedang Anda cari hari ini (rasa, pantangan susu sapi, suasana, atau batas anggaran). Saya akan memilihkan menu yang stoknya aktif hari ini.',
                toolSteps: []
            }
        ],
        init() {
            if (config.initialQuery && config.initialQuery.trim() !== '') {
                this.promptInput = config.initialQuery.trim();
                this.sendPrompt();
            }
        },
        applyChip(text) {
            this.promptInput = text;
            this.sendPrompt();
        },
        isSelected(sku) {
            return this.selectedItems.some(i => i.sku === sku);
        },
        toggleSelection(item) {
            if (this.isSelected(item.sku)) {
                this.selectedItems = this.selectedItems.filter(i => i.sku !== item.sku);
            } else {
                this.selectedItems.push(item);
            }
        },
        get selectedTotal() {
            return this.selectedItems.reduce((sum, i) => sum + Number(i.price_idr || 0), 0);
        },
        bookingUrl() {
            if (this.selectedItems.length === 0) {
                return config.bookingBaseUrl;
            }
            const skus = this.selectedItems.map(i => i.sku).join(',');
            return config.bookingBaseUrl + '?menus=' + encodeURIComponent(skus);
        },
        async sendPrompt() {
            const text = this.promptInput.trim();
            if (!text || this.loading) return;
            this.errorMsg = '';
            this.messages.push({ sender: 'user', text, toolSteps: [] });
            this.promptInput = '';
            this.loading = true;
            this.scrollToBottom();

            try {
                const res = await fetch(config.recommendUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': config.csrfToken
                    },
                    body: JSON.stringify({ prompt: text })
                });
                const data = await res.json();
                if (!res.ok) {
                    this.errorMsg = data.message || 'Gagal memproses preferensi menu Anda.';
                    return;
                }
                this.aiConnected = Boolean(data.ai_connected);
                this.recommendations = Array.isArray(data.recommendations) ? data.recommendations : [];
                this.messages.push({
                    sender: 'agent',
                    text: data.reply_text || 'Berikut hasil kurasi menu untuk Anda.',
                    toolSteps: Array.isArray(data.tool_steps) ? data.tool_steps : []
                });
            } catch (e) {
                this.errorMsg = 'Koneksi terputus saat menghubungi AI Barista. Coba kirim ulang.';
            } finally {
                this.loading = false;
                this.scrollToBottom();
            }
        },
        scrollToBottom() {
            this.$nextTick(() => {
                if (this.$refs.chatScroll) {
                    this.$refs.chatScroll.scrollTop = this.$refs.chatScroll.scrollHeight;
                }
            });
        }
    };
}
</script>
@endpush
