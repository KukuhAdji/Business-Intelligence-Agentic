@extends('layouts.portal')

@section('title', 'Agen Reservasi Meja')
@section('editorial', '1')

@section('content')
<div class="max-w-7xl mx-auto px-5 sm:px-8 py-10 sm:py-12 space-y-6"
     x-data="reservationAgent({
         chatUrl: '{{ route('portal.reservasi.chat') }}',
         csrfToken: '{{ csrf_token() }}',
         defaultDate: '{{ now()->addDay()->toDateString() }}'
     })">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div class="space-y-1.5">
            <a href="{{ route('portal.index') }}" class="inline-flex items-center gap-1.5 text-xs font-medium text-muted-mono hover:text-burgundy transition-colors">
                &larr; Kembali ke Portal Publik
            </a>
            <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy pt-1">Asisten Reservasi</p>
            <h1 class="font-serif text-3xl sm:text-4xl text-ink leading-tight tracking-[-0.02em]">
                Agen Reservasi Meja <span class="italic text-burgundy">BRISE.</span>
            </h1>
            <p class="text-sm text-muted-mono">
                Cek ketersediaan kursi secara langsung lewat percakapan atau isi parameter di panel kanan.
            </p>
        </div>
        <div class="flex items-center gap-2 text-xs shrink-0">
            <span class="px-3 py-1.5 rounded-full bg-ivory border border-[#241A15]/10 text-muted-mono font-mono text-[11px] shadow-xs">
                Sesi: <span class="text-ink">{{ \Illuminate\Support\Str::limit($chatSessionId, 16, '') }}</span>
            </span>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {{-- Left: Conversational Chat UI --}}
        <div class="lg:col-span-7 bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs flex flex-col h-[600px]">
            <div class="px-5 py-3.5 border-b border-[#241A15]/10 flex items-center justify-between bg-[#F6F1E7]/70 rounded-t-2xl">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-full bg-burgundy text-[#F6F1E7] flex items-center justify-center font-mono text-[11px] font-medium">
                        AI
                    </div>
                    <div>
                        <p class="text-sm font-semibold text-ink">Asisten Reservasi BRISE</p>
                        <p class="text-[11px] text-emerald-700 font-medium flex items-center gap-1.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                            Aktif &bull; Pengecekan Meja Real-Time
                        </p>
                    </div>
                </div>
                <span class="font-mono text-[11px] text-muted-mono">Jam buka 08.00&ndash;22.00 WIB</span>
            </div>

            {{-- Messages List --}}
            <div x-ref="chatScroll" class="flex-1 overflow-y-auto p-5 space-y-4">
                <template x-for="(msg, idx) in messages" :key="idx">
                    <div :class="msg.sender === 'user' ? 'flex justify-end' : 'flex justify-start'">
                        <div :class="msg.sender === 'user'
                                ? 'bg-burgundy text-[#F6F1E7] rounded-2xl rounded-br-xs px-4 py-2.5 max-w-[85%] text-sm shadow-xs'
                                : 'bg-[#F6F1E7] text-ink border border-[#241A15]/10 rounded-2xl rounded-bl-xs px-4 py-3 max-w-[88%] text-sm space-y-2.5'">
                            <p class="whitespace-pre-line leading-relaxed" x-text="msg.text"></p>

                            {{-- Available Tables Pills --}}
                            <template x-if="msg.availability && msg.availability.length > 0">
                                <div class="pt-1 space-y-1.5">
                                    <p class="font-mono text-[10px] tracking-[0.12em] uppercase text-muted-mono">Meja tersedia (klik untuk pilih):</p>
                                    <div class="flex flex-wrap gap-1.5">
                                        <template x-for="tbl in msg.availability" :key="tbl.id">
                                            <button type="button"
                                                    @click="selectTable(tbl)"
                                                    :class="form.table_id === tbl.id ? 'bg-burgundy text-[#F6F1E7] border-burgundy' : 'bg-ivory text-ink border-[#241A15]/15 hover:border-burgundy/60'"
                                                    class="px-2.5 py-1 rounded-lg border text-xs font-medium transition-colors cursor-pointer">
                                                <span x-text="tbl.name + ' (' + tbl.capacity + ' org)'"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </template>

                            {{-- Alternative Slots Pills --}}
                            <template x-if="msg.alternatives && msg.alternatives.length > 0">
                                <div class="pt-1 space-y-1.5">
                                    <p class="font-mono text-[10px] tracking-[0.12em] uppercase text-amber-800">Pilih slot alternatif:</p>
                                    <div class="flex flex-wrap gap-1.5">
                                        <template x-for="(alt, aIdx) in msg.alternatives" :key="aIdx">
                                            <button type="button"
                                                    @click="applyAlternative(alt)"
                                                    class="px-2.5 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 border border-amber-300 text-amber-950 text-xs font-semibold transition-colors cursor-pointer">
                                                <span x-text="alt.label + ' • ' + alt.table_code"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <div x-show="loading" x-cloak class="flex justify-start">
                    <div class="bg-[#F6F1E7] border border-[#241A15]/10 rounded-2xl px-4 py-2.5 text-xs text-muted-mono">
                        Sedang mengecek ketersediaan meja...
                    </div>
                </div>
            </div>

            {{-- Quick Prompts & Input --}}
            <div class="p-4 border-t border-[#241A15]/10 space-y-2.5 bg-ivory rounded-b-2xl">
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" @click="quickPrompt('Cek meja 4 orang besok jam 19:00 area indoor')"
                            class="px-3 py-1 rounded-full bg-sand/70 hover:bg-burgundy/10 hover:text-burgundy border border-[#241A15]/10 text-ink text-[11px] font-medium transition-colors cursor-pointer">
                        4 org besok 19:00
                    </button>
                    <button type="button" @click="quickPrompt('Pesan meja 10 orang besok jam 14:00 meeting corner')"
                            class="px-3 py-1 rounded-full bg-sand/70 hover:bg-burgundy/10 hover:text-burgundy border border-[#241A15]/10 text-ink text-[11px] font-medium transition-colors cursor-pointer">
                        10 org Meeting Corner
                    </button>
                    <button type="button" @click="quickPrompt('Reservasi VIP 18 orang besok jam 18:30')"
                            class="px-3 py-1 rounded-full bg-sand/70 hover:bg-burgundy/10 hover:text-burgundy border border-[#241A15]/10 text-ink text-[11px] font-medium transition-colors cursor-pointer">
                        18 org / VIP
                    </button>
                </div>
                <form @submit.prevent="sendChat('chat')" class="flex items-center gap-2">
                    <input type="text" x-model="chatInput" :disabled="loading"
                           placeholder="Tulis pesan, misal: Meja 4 orang besok jam 19:00..."
                           class="flex-1 rounded-xl bg-white border border-[#241A15]/15 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/70 focus:outline-none focus:ring-2 focus:ring-burgundy/20 focus:border-burgundy">
                    <button type="submit" :disabled="loading || !chatInput.trim()"
                            class="px-4 py-2.5 rounded-xl bg-burgundy hover:bg-burgundy-dark disabled:opacity-50 text-[#F6F1E7] text-sm font-medium transition-colors cursor-pointer">
                        Kirim
                    </button>
                </form>
            </div>
        </div>

        {{-- Right: Booking Details & Confirmation Card --}}
        <div class="lg:col-span-5 space-y-5">
            {{-- Booking Result Card --}}
            <template x-if="bookingResult">
                <div class="rounded-2xl border p-5 shadow-xs space-y-3"
                     :class="bookingResult.status === 'confirmed'
                        ? 'bg-emerald-50 border-emerald-200'
                        : (bookingResult.status === 'escalated' ? 'bg-purple-50 border-purple-200' : 'bg-amber-50 border-amber-200')">
                    <div class="flex items-center justify-between gap-2">
                        <span class="px-2.5 py-1 rounded-full text-xs font-bold"
                              :class="bookingResult.status === 'confirmed'
                                ? 'bg-emerald-600 text-white'
                                : (bookingResult.status === 'escalated' ? 'bg-purple-700 text-white' : 'bg-amber-500 text-ink')"
                              x-text="bookingResult.status === 'confirmed' ? 'Terkonfirmasi Otomatis' : (bookingResult.status === 'escalated' ? 'Dieskalasi ke Store Manager' : 'Menunggu Persetujuan Manager')">
                        </span>
                        <span class="font-mono text-[11px] font-medium text-muted-mono uppercase tracking-wider" x-text="'Tier ' + bookingResult.tier"></span>
                    </div>

                    <div>
                        <p class="font-mono text-[10px] tracking-[0.14em] uppercase text-muted-mono">Kode Pemesanan Anda</p>
                        <p class="text-2xl font-medium font-mono tracking-wider text-ink mt-0.5" x-text="bookingResult.booking_code"></p>
                    </div>

                    <div class="grid grid-cols-2 gap-2 text-xs bg-ivory/90 rounded-xl p-3 border border-[#241A15]/10">
                        <div>
                            <p class="text-muted-mono">Waktu</p>
                            <p class="font-mono font-medium text-ink" x-text="bookingResult.start_time + '–' + bookingResult.end_time"></p>
                        </div>
                        <div>
                            <p class="text-muted-mono">Jumlah Tamu</p>
                            <p class="font-semibold text-ink" x-text="bookingResult.party_size + ' orang' + (bookingResult.is_vip ? ' (VIP)' : '')"></p>
                        </div>
                        <div class="col-span-2">
                            <p class="text-muted-mono">Meja / Ruang</p>
                            <p class="font-semibold text-ink" x-text="bookingResult.status === 'escalated' ? 'Menunggu alokasi khusus Store Manager (Ref: ' + bookingResult.table_code + ')' : bookingResult.table_name"></p>
                        </div>
                    </div>
                </div>
            </template>

            {{-- Structured Parameter & Confirm Panel --}}
            <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs space-y-4">
                <div>
                    <h2 class="font-serif text-xl sm:text-2xl text-ink leading-tight">Detail Pemesanan</h2>
                    <p class="text-xs text-muted-mono mt-0.5">Lengkapi data kontak di bawah untuk mengunci meja atau meneruskan permintaan.</p>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-ink/85 mb-1">Tanggal</label>
                        <input type="date" x-model="form.date" min="{{ now()->toDateString() }}"
                               class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3 py-2 text-xs text-ink focus:outline-none focus:border-burgundy focus:ring-2 focus:ring-burgundy/20">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-ink/85 mb-1">Jam Datang</label>
                        <input type="time" x-model="form.time"
                               class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3 py-2 text-xs text-ink focus:outline-none focus:border-burgundy focus:ring-2 focus:ring-burgundy/20">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-ink/85 mb-1">Jumlah Orang</label>
                        <input type="number" x-model.number="form.party_size" min="1" max="100"
                               class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3 py-2 text-xs text-ink focus:outline-none focus:border-burgundy focus:ring-2 focus:ring-burgundy/20">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-ink/85 mb-1">Durasi (Jam)</label>
                        <select x-model.number="form.duration_hours"
                                class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3 py-2 text-xs text-ink focus:outline-none focus:border-burgundy focus:ring-2 focus:ring-burgundy/20">
                            <option :value="1">1 Jam</option>
                            <option :value="2">2 Jam</option>
                            <option :value="3">3 Jam</option>
                            <option :value="4">4 Jam</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-ink/85 mb-1">Area Pilihan</label>
                        <select x-model="form.preferred_area"
                                class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3 py-2 text-xs text-ink focus:outline-none focus:border-burgundy focus:ring-2 focus:ring-burgundy/20">
                            <option value="">Bebas / Terbaik</option>
                            <option value="indoor">Indoor (AC)</option>
                            <option value="outdoor">Outdoor (Teras/Taman)</option>
                            <option value="meeting_corner">Meeting Corner</option>
                        </select>
                    </div>
                    <div class="flex items-end pb-1.5">
                        <label class="inline-flex items-center gap-2 text-xs font-medium text-ink/85 cursor-pointer">
                            <input type="checkbox" x-model="form.is_vip" class="rounded border-[#241A15]/25 text-burgundy accent-[#6B1D23] focus:ring-burgundy/20">
                            <span>Tamu VIP / Khusus</span>
                        </label>
                    </div>
                </div>

                <hr class="border-[#241A15]/10">

                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-ink/85 mb-1">Nama Pemesan <span class="text-rose-600">*</span></label>
                        <input type="text" x-model="form.customer_name" placeholder="Nama lengkap Anda"
                               class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3 py-2 text-xs text-ink placeholder:text-muted-mono/60 focus:outline-none focus:border-burgundy focus:ring-2 focus:ring-burgundy/20">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-ink/85 mb-1">No. WhatsApp / Kontak <span class="text-rose-600">*</span></label>
                        <input type="text" x-model="form.contact" placeholder="0812xxxxxxxx"
                               class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3 py-2 text-xs text-ink placeholder:text-muted-mono/60 focus:outline-none focus:border-burgundy focus:ring-2 focus:ring-burgundy/20">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-ink/85 mb-1">Catatan (Opsional)</label>
                        <input type="text" x-model="form.notes" placeholder="Misal: dekat colokan, butuh TV presentasi"
                               class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3 py-2 text-xs text-ink placeholder:text-muted-mono/60 focus:outline-none focus:border-burgundy focus:ring-2 focus:ring-burgundy/20">
                    </div>
                </div>

                <p x-show="formError" x-cloak class="text-xs text-rose-700 font-medium" x-text="formError"></p>

                <div class="grid grid-cols-2 gap-2.5 pt-1">
                    <button type="button" @click="sendChat('check_availability')" :disabled="loading"
                            class="px-3 py-2.5 rounded-xl border border-[#241A15]/20 bg-ivory hover:bg-sand text-ink text-xs font-medium transition-colors cursor-pointer">
                        Cek Ketersediaan
                    </button>
                    <button type="button" @click="confirmBooking()" :disabled="loading"
                            class="px-3 py-2.5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#F6F1E7] text-xs font-semibold transition-colors shadow-xs cursor-pointer">
                        Konfirmasi Reservasi
                    </button>
                </div>
            </div>

            {{-- Rules Info --}}
            <div class="bg-sand/60 rounded-2xl border border-[#241A15]/10 p-4 text-xs text-ink/80 space-y-1.5">
                <p class="font-mono text-[10px] tracking-[0.14em] uppercase text-burgundy font-medium">Aturan Otomatisasi Reservasi</p>
                <p>&bull; &le; 6 orang (non-VIP): Langsung terkunci otomatis &amp; mendapat kode booking.</p>
                <p>&bull; 7&ndash;15 orang: Masuk antrean persetujuan cepat Store Manager.</p>
                <p>&bull; &gt; 15 orang atau VIP: Eskalasi ke Store Manager tanpa auto-lock.</p>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
function reservationAgent(config) {
    return {
        loading: false,
        chatInput: '',
        formError: '',
        bookingResult: null,
        messages: [
            {
                sender: 'agent',
                text: 'Selamat datang di BRISE Coffee Shop Jember! Silakan sebutkan jumlah tamu, tanggal, dan jam kedatangan Anda (misal: "4 orang besok jam 19:00").',
                availability: [],
                alternatives: []
            }
        ],
        form: {
            date: config.defaultDate,
            time: '19:00',
            party_size: 4,
            duration_hours: 2,
            preferred_area: '',
            table_id: null,
            is_vip: false,
            customer_name: '',
            contact: '',
            notes: ''
        },
        quickPrompt(text) {
            this.chatInput = text;
            this.sendChat('chat');
        },
        selectTable(tbl) {
            this.form.table_id = tbl.id;
        },
        applyAlternative(alt) {
            this.form.date = alt.date;
            this.form.time = alt.time;
            this.form.table_id = alt.table_id;
            this.sendChat('check_availability');
        },
        confirmBooking() {
            this.formError = '';
            if (!this.form.customer_name.trim() || !this.form.contact.trim()) {
                this.formError = 'Mohon isi Nama Pemesan dan No. WhatsApp / Kontak terlebih dahulu.';
                return;
            }
            this.sendChat('book');
        },
        async sendChat(action) {
            this.formError = '';
            const userText = action === 'chat'
                ? this.chatInput.trim()
                : (action === 'book'
                    ? `Konfirmasi reservasi ${this.form.party_size} orang pada ${this.form.date} jam ${this.form.time} atas nama ${this.form.customer_name}`
                    : `Cek meja ${this.form.party_size} orang pada ${this.form.date} jam ${this.form.time}`);

            if (!userText) return;

            this.messages.push({ sender: 'user', text: userText });
            if (action === 'chat') this.chatInput = '';
            this.loading = true;
            this.scrollToBottom();

            const payload = {
                message: userText,
                action: action
            };
            if (action !== 'chat') {
                payload.date = this.form.date;
                payload.time = this.form.time;
                payload.party_size = this.form.party_size;
                payload.duration_hours = this.form.duration_hours;
                payload.is_vip = this.form.is_vip;
                if (this.form.preferred_area) payload.preferred_area = this.form.preferred_area;
                if (this.form.table_id) payload.table_id = this.form.table_id;
                if (this.form.customer_name) payload.customer_name = this.form.customer_name;
                if (this.form.contact) payload.contact = this.form.contact;
                if (this.form.notes) payload.notes = this.form.notes;
            }

            try {
                const res = await fetch(config.chatUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': config.csrfToken
                    },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();

                if (!res.ok) {
                    const errMsg = data.message || 'Mohon periksa kembali input Anda.';
                    this.messages.push({ sender: 'agent', text: errMsg, availability: [], alternatives: [] });
                    return;
                }

                if (data.parsed_slots) {
                    if (data.parsed_slots.party_size) this.form.party_size = data.parsed_slots.party_size;
                    if (data.parsed_slots.date) this.form.date = data.parsed_slots.date;
                    if (data.parsed_slots.time) this.form.time = data.parsed_slots.time;
                    if (typeof data.parsed_slots.is_vip === 'boolean') this.form.is_vip = data.parsed_slots.is_vip;
                    if (data.parsed_slots.preferred_area) this.form.preferred_area = data.parsed_slots.preferred_area;
                }

                if (data.booking) {
                    this.bookingResult = data.booking;
                }

                this.messages.push({
                    sender: 'agent',
                    text: data.reply_text || 'Permintaan diproses.',
                    availability: data.availability || [],
                    alternatives: data.alternatives || []
                });
            } catch (e) {
                this.messages.push({
                    sender: 'agent',
                    text: 'Terjadi gangguan koneksi. Silakan coba beberapa saat lagi.',
                    availability: [],
                    alternatives: []
                });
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
@endsection
