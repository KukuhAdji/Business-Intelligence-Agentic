@extends('layouts.portal')

@section('title', 'Booking Tempat & Ruangan')

@section('content')
@php
    $initialArea = (string) request()->query('area', '');
    if (! in_array($initialArea, ['indoor', 'outdoor', 'meeting_corner'], true)) {
        $initialArea = '';
    }
    $initialVip = filter_var(request()->query('vip', false), FILTER_VALIDATE_BOOL);
@endphp
<div class="max-w-7xl mx-auto px-5 sm:px-8 py-10 sm:py-12 space-y-6"
     x-data="bookingConcierge({
         chatUrl: '{{ route('customer.booking.chat') }}',
         csrfToken: '{{ csrf_token() }}',
         defaultDate: '{{ now()->addDay()->toDateString() }}',
         initialArea: @js($initialArea),
         initialVip: @js($initialVip),
         preselectedMenus: @js($preselectedMenus)
     })"
     x-init="init()">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div class="space-y-1.5">
            <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy">Customer Concierge Agent</p>
            <h1 class="font-serif text-3xl sm:text-4xl font-semibold text-ink leading-tight tracking-[-0.02em]">
                Booking Tempat &amp; <span class="italic text-burgundy">Ruangan BRISE.</span>
            </h1>
            <p class="text-sm text-muted-mono max-w-2xl leading-relaxed">
                Cek ketersediaan kursi secara langsung lewat percakapan AI atau atur jadwal pada panel detail pemesanan di kanan.
            </p>
        </div>
        <span class="self-start sm:self-auto px-3 py-1.5 rounded-full bg-ivory border border-[#241A15]/12 text-muted-mono font-mono text-[11px]">
            Sesi: <span class="text-ink">{{ \Illuminate\Support\Str::limit($chatSessionId, 16, '') }}</span>
        </span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {{-- Left Column (7/12): Conversational Booking Chat --}}
        <div class="lg:col-span-7 bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs flex flex-col min-h-[540px] lg:h-[650px]">
            <div class="px-5 py-3.5 border-b border-[#241A15]/10 flex items-center justify-between bg-[#FAF7F1] rounded-t-2xl">
                <div>
                    <p class="text-sm font-semibold text-ink">Asisten Booking Ruangan BRISE</p>
                    <p class="font-mono text-[11px] text-muted-mono">Verifikasi slot anti double-booking PostgreSQL</p>
                </div>
                <span class="font-mono text-[11px] text-muted-mono">08.00-22.00 WIB</span>
            </div>

            <div x-ref="chatScroll" class="flex-1 overflow-y-auto p-5 space-y-4">
                <template x-for="(msg, idx) in messages" :key="idx">
                    <div :class="msg.sender === 'user' ? 'flex justify-end' : 'flex justify-start'">
                        <div :class="msg.sender === 'user'
                                ? 'bg-burgundy text-[#FAF7F1] rounded-2xl rounded-br-xs px-4 py-2.5 max-w-[85%] text-sm'
                                : 'bg-[#F6F1E7] text-ink border border-[#241A15]/10 rounded-2xl rounded-bl-xs px-4 py-3 max-w-[88%] text-sm space-y-2.5'">
                            <p class="whitespace-pre-line leading-relaxed" x-text="msg.text"></p>

                            <template x-if="msg.availability && msg.availability.length > 0">
                                <div class="pt-1 space-y-1.5">
                                    <p class="font-mono text-[10px] tracking-[0.12em] uppercase text-muted-mono">Pilih meja tersedia:</p>
                                    <div class="flex flex-wrap gap-2">
                                        <template x-for="tbl in msg.availability" :key="tbl.id">
                                            <button type="button"
                                                    @click="selectTable(tbl)"
                                                    :class="form.table_id === tbl.id ? 'bg-burgundy text-[#FAF7F1] border-burgundy' : 'bg-ivory text-ink border-[#241A15]/18 hover:border-burgundy'"
                                                    class="min-h-11 px-3 rounded-lg border text-xs font-semibold transition-colors">
                                                <span x-text="tbl.code + ' · ' + tbl.name + ' (' + tbl.capacity + ' org)'"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </template>

                            <template x-if="msg.alternatives && msg.alternatives.length > 0">
                                <div class="pt-1 space-y-1.5">
                                    <p class="font-mono text-[10px] tracking-[0.12em] uppercase text-[#92400E]">Slot alternatif terdekat:</p>
                                    <div class="flex flex-wrap gap-2">
                                        <template x-for="(alt, aIdx) in msg.alternatives" :key="aIdx">
                                            <button type="button"
                                                    @click="applyAlternative(alt)"
                                                    class="min-h-11 px-3 rounded-lg bg-[#FFFBEB] hover:bg-amber-100 border border-[#FDE68A] text-[#92400E] text-xs font-semibold transition-colors">
                                                <span x-text="alt.label + ' · ' + alt.table_code"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <div x-show="loading" x-cloak class="flex justify-start">
                    <div class="bg-[#F6F1E7] border border-[#241A15]/10 rounded-2xl px-4 py-2.5 font-mono text-[11px] text-muted-mono">
                        Memeriksa ketersediaan ruang di database...
                    </div>
                </div>
            </div>

            <div class="p-4 border-t border-[#241A15]/10 space-y-3 bg-ivory rounded-b-2xl">
                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="quickPrompt('Cek meja 4 orang besok jam 19:00 area indoor')"
                            class="min-h-11 px-3.5 rounded-full bg-sand/75 hover:bg-burgundy hover:text-[#FAF7F1] border border-[#241A15]/12 text-ink text-xs font-medium transition-colors">
                        4 org besok 19:00 Indoor
                    </button>
                    <button type="button" @click="quickPrompt('Booking 10 orang besok jam 14:00 Meeting Corner')"
                            class="min-h-11 px-3.5 rounded-full bg-sand/75 hover:bg-burgundy hover:text-[#FAF7F1] border border-[#241A15]/12 text-ink text-xs font-medium transition-colors">
                        10 org Meeting Corner
                    </button>
                    <button type="button" @click="quickPrompt('Booking Meeting Corner VIP 16 orang besok jam 18:30')"
                            class="min-h-11 px-3.5 rounded-full bg-sand/75 hover:bg-burgundy hover:text-[#FAF7F1] border border-[#241A15]/12 text-ink text-xs font-medium transition-colors">
                        16 org Meeting Corner VIP
                    </button>
                </div>

                <form @submit.prevent="sendChat('chat')" class="flex gap-2">
                    <label for="booking-chat-input" class="sr-only">Tulis permintaan booking</label>
                    <input id="booking-chat-input"
                           type="text"
                           x-model="chatInput"
                           :disabled="loading"
                           placeholder="Contoh: Pesan meja 4 orang besok jam 19:00 area indoor..."
                           class="flex-1 min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/65 focus:border-burgundy">
                    <button type="submit" :disabled="loading || !chatInput.trim()"
                            class="min-h-11 px-5 rounded-xl bg-burgundy hover:bg-burgundy-dark disabled:opacity-50 text-[#FAF7F1] text-sm font-semibold transition-colors">
                        Kirim
                    </button>
                </form>
            </div>
        </div>

        {{-- Right Column (5/12): Booking Details & Room Preview --}}
        <div class="lg:col-span-5 space-y-5">
            {{-- Booking Ticket Result --}}
            <template x-if="bookingResult">
                <div class="rounded-2xl border p-5 space-y-3"
                     :class="bookingResult.status === 'confirmed'
                        ? 'bg-[#ECFDF5] border-[#A7F3D0]'
                        : 'bg-[#FFFBEB] border-[#FDE68A]'">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="px-2.5 py-1 rounded-full text-xs font-bold"
                              :class="bookingResult.status === 'confirmed' ? 'bg-[#065F46] text-white' : 'bg-[#92400E] text-white'"
                              x-text="bookingResult.status === 'confirmed' ? 'Terkonfirmasi' : 'Menunggu Konfirmasi Email (10 Menit)'"></span>
                        <span class="font-mono text-[11px] font-semibold text-muted-mono">Dicatat AI Agentic</span>
                    </div>

                    <div>
                        <p class="font-mono text-[10px] tracking-[0.14em] uppercase text-muted-mono">Kode Booking</p>
                        <p class="text-2xl font-bold font-mono tracking-wider text-ink mt-0.5 tabular-nums" x-text="bookingResult.booking_code"></p>
                    </div>

                    <div class="rounded-xl p-3 text-xs border"
                         :class="bookingResult.email_sent ? 'bg-[#ECFDF5] border-[#A7F3D0] text-[#065F46]' : 'bg-[#FFF1F2] border-[#FECDD3] text-[#9F1239]'">
                        <template x-if="bookingResult.email_sent">
                            <p>
                                Email kode booking dan tombol konfirmasi telah dikirim ke <strong x-text="bookingResult.customer_email"></strong>.
                                Tekan tombol konfirmasi pada email sebelum <strong class="font-mono" x-text="bookingResult.confirmation_expires_at"></strong> agar pemesanan tidak dihapus otomatis.
                            </p>
                        </template>
                        <template x-if="!bookingResult.email_sent">
                            <p>
                                Pemesanan dicatat dengan batas konfirmasi hingga <strong class="font-mono" x-text="bookingResult.confirmation_expires_at"></strong>, namun pengiriman email SMTP ke <strong x-text="bookingResult.customer_email"></strong> gagal. Periksa konfigurasi SMTP atau hubungi staf BRISE.
                            </p>
                        </template>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5 text-xs bg-ivory rounded-xl p-3.5 border border-[#241A15]/10">
                        <div>
                            <p class="text-muted-mono">Jadwal</p>
                            <p class="font-mono font-semibold text-ink tabular-nums" x-text="bookingResult.start_time + ' - ' + bookingResult.end_time"></p>
                        </div>
                        <div>
                            <p class="text-muted-mono">Jumlah Tamu</p>
                            <p class="font-semibold text-ink tabular-nums" x-text="bookingResult.party_size + ' orang' + (bookingResult.is_vip ? ' (VIP)' : '')"></p>
                        </div>
                        <div class="col-span-2">
                            <p class="text-muted-mono">Ruang / Meja</p>
                            <p class="font-semibold text-ink" x-text="bookingResult.table_code + ' · ' + bookingResult.table_name"></p>
                        </div>
                    </div>
                </div>
            </template>

            {{-- Attached Preselected Menus from /menu-ai --}}
            <template x-if="preselectedMenus.length > 0">
                <div class="bg-[#FAF7F1] rounded-2xl border border-[#241A15]/12 p-4 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <p class="font-mono text-[10px] uppercase tracking-[0.14em] text-burgundy font-semibold">Menu Terlampir dari AI Barista</p>
                        <a href="{{ route('customer.menu-ai') }}" class="text-xs font-semibold text-burgundy hover:underline">Ubah</a>
                    </div>
                    <ul class="divide-y divide-[#241A15]/8 text-xs">
                        <template x-for="(m, mIdx) in preselectedMenus" :key="m.sku">
                            <li class="py-2 flex items-center justify-between gap-2">
                                <span class="font-medium text-ink" x-text="m.qty + 'x ' + m.name"></span>
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-muted-mono tabular-nums" x-text="'Rp ' + Number(m.price_idr * m.qty).toLocaleString('id-ID')"></span>
                                    <button type="button" @click="removeMenu(mIdx)" aria-label="Hapus menu terlampir"
                                            class="text-[#9F1239] hover:underline font-medium">Hapus</button>
                                </div>
                            </li>
                        </template>
                    </ul>
                </div>
            </template>

            {{-- Structured Booking Panel --}}
            <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 space-y-4">
                <div>
                    <h2 class="font-serif text-xl sm:text-2xl font-semibold text-ink">Detail Pemesanan Ruangan</h2>
                    <p class="text-xs text-muted-mono mt-0.5">Area ruang menyesuaikan kapasitas dan fasilitas gerai Jember.</p>
                </div>

                {{-- Area Preview Summary --}}
                <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/10 p-3.5 text-xs space-y-1">
                    <p class="font-semibold text-ink" x-text="activeAreaInfo.title"></p>
                    <p class="text-muted-mono" x-text="activeAreaInfo.facilities"></p>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="bk-date" class="block text-xs font-semibold text-ink mb-1">Tanggal</label>
                        <input id="bk-date" type="date" x-model="form.date" min="{{ now()->toDateString() }}"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3 py-2 text-xs text-ink">
                    </div>
                    <div>
                        <label for="bk-time" class="block text-xs font-semibold text-ink mb-1">Jam Datang</label>
                        <input id="bk-time" type="time" x-model="form.time"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3 py-2 text-xs text-ink">
                    </div>
                    <div>
                        <label for="bk-party" class="block text-xs font-semibold text-ink mb-1">Jumlah Orang</label>
                        <input id="bk-party" type="number" x-model.number="form.party_size" min="1" max="100"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3 py-2 text-xs text-ink">
                    </div>
                    <div>
                        <label for="bk-duration" class="block text-xs font-semibold text-ink mb-1">Durasi</label>
                        <select id="bk-duration" x-model.number="form.duration_hours"
                                class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3 py-2 text-xs text-ink">
                            <option :value="1">1 Jam</option>
                            <option :value="2">2 Jam</option>
                            <option :value="3">3 Jam</option>
                            <option :value="4">4 Jam</option>
                        </select>
                    </div>
                    <div>
                        <label for="bk-area" class="block text-xs font-semibold text-ink mb-1">Zona Ruang</label>
                        <select id="bk-area" x-model="form.preferred_area"
                                class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3 py-2 text-xs text-ink">
                            <option value="">Otomatis Terbaik</option>
                            <option value="indoor">Indoor AC</option>
                            <option value="outdoor">Outdoor Teras</option>
                            <option value="meeting_corner">Meeting Corner (10-16 pax)</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <label for="bk-vip" class="inline-flex items-center gap-2 min-h-11 text-xs font-medium text-ink">
                            <input id="bk-vip" type="checkbox" x-model="form.is_vip" class="w-4 h-4 rounded accent-[#6B1D23]">
                            <span>Ruang VIP / Khusus</span>
                        </label>
                    </div>
                </div>

                <hr class="border-[#241A15]/10">

                <div class="space-y-3">
                    <div>
                        <label for="bk-name" class="block text-xs font-semibold text-ink mb-1">Nama Pemesan <span class="text-[#9F1239]">*</span></label>
                        <input id="bk-name" type="text" x-model="form.customer_name" placeholder="Nama lengkap Anda"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3 py-2 text-xs text-ink">
                    </div>
                    <div>
                        <label for="bk-email" class="block text-xs font-semibold text-ink mb-1">Email Aktif <span class="text-[#9F1239]">*</span></label>
                        <input id="bk-email" type="email" x-model="form.customer_email" placeholder="nama@email.com"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3 py-2 text-xs text-ink">
                        <p class="mt-1 text-[11px] text-muted-mono">Kode booking dan tombol konfirmasi (berlaku 10 menit) dikirim otomatis ke email ini.</p>
                    </div>
                    <div>
                        <label for="bk-contact" class="block text-xs font-semibold text-ink mb-1">No. WhatsApp (Opsional)</label>
                        <input id="bk-contact" type="text" x-model="form.contact" placeholder="08xxxxxxxxxx"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3 py-2 text-xs text-ink">
                    </div>
                    <div>
                        <label for="bk-notes" class="block text-xs font-semibold text-ink mb-1">Catatan Tambahan (Opsional)</label>
                        <input id="bk-notes" type="text" x-model="form.notes" placeholder="Contoh: butuh stopkontak atau layar presentasi"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3 py-2 text-xs text-ink">
                    </div>
                </div>

                <p x-show="formError" x-cloak class="text-xs font-medium text-[#9F1239]" x-text="formError"></p>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                    <button type="button" @click="sendChat('check_availability')" :disabled="loading"
                            class="min-h-11 px-4 rounded-xl border border-[#241A15]/20 bg-ivory hover:bg-sand text-ink text-xs font-semibold transition-colors">
                        Cek Ketersediaan
                    </button>
                    <button type="button" @click="confirmBooking()" :disabled="loading"
                            class="min-h-11 px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold transition-colors">
                        Kunci Jadwal Ruangan
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function bookingConcierge(config) {
    const areaMap = {
        '': { title: 'Semua Zona Ruang BRISE', facilities: 'Indoor AC (IN-01-04), Outdoor Teras (OUT-01-03), Meeting Corner A (10 pax), dan VIP (16 pax).' },
        'indoor': { title: 'Indoor AC (IN-01 hingga IN-04)', facilities: 'Ruang ber-AC, stopkontak di tiap sudut, Wi-Fi cepat, cocok untuk 2-4 orang.' },
        'outdoor': { title: 'Outdoor Teras (OUT-01 hingga OUT-03)', facilities: 'Area semi-terbuka teduh berkanopi, cocok untuk 4-6 orang atau penggabungan meja.' },
        'meeting_corner': { title: 'Meeting Corner & VIP (MC-01 / MC-02)', facilities: 'Kapasitas 10-16 orang, dilengkapi layar presentasi, papan tulis, dan partisi privat.' }
    };

    return {
        loading: false,
        chatInput: '',
        formError: '',
        bookingResult: null,
        preselectedMenus: Array.isArray(config.preselectedMenus) ? config.preselectedMenus : [],
        messages: [
            {
                sender: 'agent',
                text: 'Selamat datang di layanan booking BRISE Coffee & Eatery Jember. Sebutkan jumlah orang, tanggal, dan jam kedatangan Anda untuk mengecek ruang kosong secara langsung.',
                availability: [],
                alternatives: []
            }
        ],
        form: {
            date: config.defaultDate,
            time: '19:00',
            party_size: 4,
            duration_hours: 2,
            preferred_area: config.initialArea || '',
            table_id: null,
            is_vip: Boolean(config.initialVip),
            customer_name: '',
            customer_email: '',
            contact: '',
            notes: ''
        },
        init() {
            const clearSelectedTable = () => { this.form.table_id = null; };
            this.$watch('form.date', clearSelectedTable);
            this.$watch('form.time', clearSelectedTable);
            this.$watch('form.party_size', clearSelectedTable);
            this.$watch('form.duration_hours', clearSelectedTable);
            this.$watch('form.preferred_area', clearSelectedTable);
            this.$watch('form.is_vip', clearSelectedTable);
        },
        get activeAreaInfo() {
            return areaMap[this.form.preferred_area] || areaMap[''];
        },
        removeMenu(idx) {
            this.preselectedMenus.splice(idx, 1);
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
            const emailVal = this.form.customer_email.trim();
            if (!this.form.customer_name.trim() || !emailVal) {
                this.formError = 'Lengkapi Nama Pemesan dan Email Aktif sebelum mengunci jadwal.';
                return;
            }
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
                this.formError = 'Format alamat email tidak valid.';
                return;
            }
            this.sendChat('book');
        },
        async sendChat(action) {
            this.formError = '';
            const userText = action === 'chat'
                ? this.chatInput.trim()
                : (action === 'book'
                    ? `Kunci jadwal ${this.form.party_size} orang pada ${this.form.date} jam ${this.form.time} atas nama ${this.form.customer_name}`
                    : `Cek ketersediaan ${this.form.party_size} orang pada ${this.form.date} jam ${this.form.time}`);

            if (!userText) return;
            this.messages.push({ sender: 'user', text: userText });
            if (action === 'chat') this.chatInput = '';
            this.loading = true;
            this.scrollToBottom();

            const payload = { message: userText, action };
            if (action !== 'chat') {
                payload.date = this.form.date;
                payload.time = this.form.time;
                payload.party_size = this.form.party_size;
                payload.duration_hours = this.form.duration_hours;
                payload.is_vip = this.form.is_vip;
                if (this.form.preferred_area) payload.preferred_area = this.form.preferred_area;
                if (this.form.table_id) payload.table_id = this.form.table_id;
                if (this.form.customer_name) payload.customer_name = this.form.customer_name;
                if (this.form.customer_email) payload.customer_email = this.form.customer_email.trim();
                if (this.form.contact) payload.contact = this.form.contact;
                if (this.form.notes) payload.notes = this.form.notes;
                if (this.preselectedMenus.length > 0) payload.preselected_menus = this.preselectedMenus;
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
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.messages.push({ sender: 'agent', text: data.message || 'Periksa kembali parameter pemesanan Anda.', availability: [], alternatives: [] });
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
                    text: data.reply_text || 'Permintaan booking diproses.',
                    availability: data.availability || [],
                    alternatives: data.alternatives || []
                });
            } catch (e) {
                this.messages.push({ sender: 'agent', text: 'Terjadi gangguan koneksi. Coba kembali beberapa saat lagi.', availability: [], alternatives: [] });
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
