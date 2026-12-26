@extends('layouts.portal')

@section('title', 'Pengajuan & Diskusi Kerja Sama')

@section('content')
<div class="max-w-7xl mx-auto px-5 sm:px-8 py-10 sm:py-12 space-y-6">
    <div class="space-y-1.5">
        <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy">AI Partnership Concierge</p>
        <h1 class="font-serif text-3xl sm:text-4xl font-semibold text-ink leading-tight tracking-[-0.02em]">
            Diskusi &amp; Pengajuan <span class="italic text-burgundy">Kerja Sama Acara.</span>
        </h1>
        <p class="text-sm text-muted-mono max-w-2xl leading-relaxed">
            Konsultasikan ketersediaan ruang, kapasitas peserta, dan skema paket konsumsi langsung dengan asisten AI, lalu kirimkan proposal PDF resmi Anda.
        </p>
    </div>

    {{-- Ticket Confirmation Banner --}}
    @if (session('partnership_ticket'))
        @php
            $ticket = session('partnership_ticket');
            $seconds = number_format(($ticket['response_time_ms'] ?? 150) / 1000, 2);
        @endphp
        <div class="rounded-2xl bg-[#ECFDF5] border border-[#A7F3D0] p-6 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-[#92400E] text-white text-xs font-semibold">
                        Menunggu Konfirmasi Pemilik
                    </span>
                    <h2 class="font-serif text-xl sm:text-2xl text-[#065F46] font-semibold mt-2">
                        Nomor Tiket: <span class="font-mono text-lg sm:text-xl tracking-wide">{{ $ticket['inquiry_code'] }}</span>
                    </h2>
                    <p class="text-sm text-emerald-900 mt-0.5">
                        {{ $ticket['event_title'] }} &middot; {{ $ticket['organization_name'] }}
                    </p>
                </div>
                <span class="px-3 py-1 rounded-full bg-ivory border border-[#A7F3D0] font-mono text-[11px] font-medium text-[#065F46] tabular-nums">
                    Diproses dalam {{ $seconds }} detik
                </span>
            </div>

            <div class="rounded-xl bg-ivory border border-[#A7F3D0] p-3.5 text-xs text-ink leading-relaxed">
                Pengajuan kerja sama Anda telah dicatat oleh BRISE Agentic AI dengan status <strong>Menunggu Konfirmasi Pemilik</strong>. Setelah disetujui oleh Pemilik BRISE, email resmi beserta tombol konfirmasi (berlaku <strong>2x24 jam</strong>) akan otomatis dikirim ke <strong class="font-mono">{{ $ticket['contact_email'] ?? '-' }}</strong>.
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs bg-ivory rounded-xl p-4 border border-[#A7F3D0]">
                <div>
                    <p class="text-muted-mono">Tanggal Diajukan</p>
                    <p class="font-mono font-semibold text-ink mt-0.5">{{ $ticket['requested_date'] ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-muted-mono">Estimasi Peserta</p>
                    <p class="font-semibold text-ink mt-0.5 tabular-nums">{{ $ticket['guests_estimate'] ?? '-' }} orang</p>
                </div>
                <div>
                    <p class="text-muted-mono">Skor Evaluasi Awal</p>
                    <p class="font-mono font-semibold text-[#065F46] mt-0.5 tabular-nums">
                        {{ $ticket['fit_score'] !== null ? number_format((float) $ticket['fit_score'], 1).' / 100' : 'Menunggu Tinjauan Pemilik' }}
                    </p>
                </div>
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {{-- Left Column (5/12): AI Partnership Concierge Chat --}}
        <div class="lg:col-span-5 bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs flex flex-col min-h-[480px] lg:h-[680px]"
             x-data="partnershipChat({
                 chatUrl: '{{ route('customer.partnership.chat') }}',
                 csrfToken: '{{ csrf_token() }}'
             })">
            <div class="px-5 py-3.5 border-b border-[#241A15]/10 bg-[#FAF7F1] rounded-t-2xl">
                <p class="text-sm font-semibold text-ink">AI Partnership Concierge</p>
                <p class="font-mono text-[11px] text-muted-mono">Cek kapasitas ruang &amp; kepadatan tanggal N-HiTS</p>
            </div>

            <div x-ref="scrollBox" class="flex-1 overflow-y-auto p-5 space-y-3.5">
                <template x-for="(m, idx) in messages" :key="idx">
                    <div :class="m.sender === 'user' ? 'flex justify-end' : 'flex justify-start'">
                        <div :class="m.sender === 'user'
                                ? 'bg-burgundy text-[#FAF7F1] rounded-2xl rounded-br-xs px-4 py-2.5 max-w-[88%] text-sm'
                                : 'bg-[#F6F1E7] text-ink border border-[#241A15]/10 rounded-2xl rounded-bl-xs px-4 py-3 max-w-[92%] text-sm leading-relaxed'">
                            <p class="whitespace-pre-line" x-text="m.text"></p>
                        </div>
                    </div>
                </template>
                <div x-show="loading" x-cloak class="font-mono text-[11px] text-muted-mono">
                    Memeriksa proyeksi kepadatan ruang N-HiTS...
                </div>
            </div>

            <div class="p-4 border-t border-[#241A15]/10 space-y-2.5 bg-ivory rounded-b-2xl">
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" @click="ask('Kapasitas ruang untuk workshop 20 orang dan skema minimum order')"
                            class="min-h-11 px-3 rounded-full bg-sand/75 hover:bg-burgundy hover:text-[#FAF7F1] border border-[#241A15]/12 text-ink text-xs font-medium transition-colors">
                        Workshop 20 org
                    </button>
                    <button type="button" @click="ask('Apakah hari Kamis malam cocok untuk diskusi komunitas film 25 peserta?')"
                            class="min-h-11 px-3 rounded-full bg-sand/75 hover:bg-burgundy hover:text-[#FAF7F1] border border-[#241A15]/12 text-ink text-xs font-medium transition-colors">
                        Cek jadwal Kamis malam
                    </button>
                </div>
                <form @submit.prevent="send()" class="flex gap-2">
                    <label for="partner-chat-input" class="sr-only">Tanya AI Partnership</label>
                    <input id="partner-chat-input" type="text" x-model="input" :disabled="loading"
                           placeholder="Tanya kapasitas ruang, tanggal, atau paket konsumsi..."
                           class="flex-1 min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    <button type="submit" :disabled="loading || !input.trim()"
                            class="min-h-11 px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark disabled:opacity-50 text-[#FAF7F1] text-xs font-semibold">
                        Tanya
                    </button>
                </form>
            </div>
        </div>

        {{-- Right Column (7/12): Official Proposal Form + PDF Upload --}}
        <div class="lg:col-span-7">
            @if ($errors->any())
                <div class="mb-4 rounded-2xl bg-[#FFF1F2] border border-[#FECDD3] p-4 text-sm text-[#9F1239] space-y-1">
                    <p class="font-semibold">Periksa kembali isian pengajuan Anda:</p>
                    <ul class="list-disc list-inside text-xs space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('customer.partnership.store') }}" enctype="multipart/form-data"
                  class="bg-ivory rounded-2xl border border-[#241A15]/10 p-6 sm:p-7 shadow-xs space-y-5">
                @csrf

                <div>
                    <h2 class="font-serif text-2xl font-semibold text-ink">Formulir Proposal Kerja Sama</h2>
                    <p class="text-xs text-muted-mono mt-0.5">Setelah dikirim, AI mengevaluasi kesesuaian jadwal dan meneruskan ringkasan ke Pemilik BRISE.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="organization_name" class="block text-xs font-semibold text-ink mb-1">Nama Organisasi / Komunitas <span class="text-[#9F1239]">*</span></label>
                        <input type="text" id="organization_name" name="organization_name" value="{{ old('organization_name') }}" required
                               placeholder="Nama komunitas atau instansi"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>

                    <div>
                        <label for="contact_name" class="block text-xs font-semibold text-ink mb-1">Penanggung Jawab <span class="text-[#9F1239]">*</span></label>
                        <input type="text" id="contact_name" name="contact_name" value="{{ old('contact_name') }}" required
                               placeholder="Nama lengkap PIC"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>

                    <div>
                        <label for="contact_phone" class="block text-xs font-semibold text-ink mb-1">No. WhatsApp <span class="text-[#9F1239]">*</span></label>
                        <input type="text" id="contact_phone" name="contact_phone" value="{{ old('contact_phone') }}" required
                               placeholder="08xxxxxxxxxx"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>

                    <div>
                        <label for="contact_email" class="block text-xs font-semibold text-ink mb-1">Email Aktif <span class="text-[#9F1239]">*</span></label>
                        <input type="email" id="contact_email" name="contact_email" value="{{ old('contact_email') }}" required
                               placeholder="email@organisasi.id"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                        <p class="mt-1 text-[11px] text-muted-mono">Email konfirmasi (batas 2x24 jam) dikirim ke sini setelah disetujui Pemilik.</p>
                    </div>
                </div>

                <hr class="border-[#241A15]/10">

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <label for="event_title" class="block text-xs font-semibold text-ink mb-1">Judul Acara / Program <span class="text-[#9F1239]">*</span></label>
                        <input type="text" id="event_title" name="event_title" value="{{ old('event_title') }}" required
                               placeholder="Judul kegiatan yang diajukan"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>

                    <div>
                        <label for="event_type" class="block text-xs font-semibold text-ink mb-1">Jenis Acara <span class="text-[#9F1239]">*</span></label>
                        <select id="event_type" name="event_type" required
                                class="w-full min-h-11 rounded-xl border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink bg-white">
                            <option value="workshop" @selected(old('event_type') === 'workshop')>Workshop / Kelas</option>
                            <option value="community_screening" @selected(old('event_type') === 'community_screening')>Screening / Diskusi Komunitas</option>
                            <option value="acoustic_night" @selected(old('event_type') === 'acoustic_night')>Acoustic Night / Musik</option>
                            <option value="pop_up_booth" @selected(old('event_type') === 'pop_up_booth')>Pop-Up Booth / Kolaborasi Brand</option>
                            <option value="corporate_meeting" @selected(old('event_type') === 'corporate_meeting')>Meeting / Rapat Eksternal</option>
                            <option value="other" @selected(old('event_type') === 'other')>Lainnya</option>
                        </select>
                    </div>

                    <div>
                        <label for="requested_date" class="block text-xs font-semibold text-ink mb-1">Rencana Tanggal <span class="text-[#9F1239]">*</span></label>
                        <input type="date" id="requested_date" name="requested_date"
                               value="{{ old('requested_date', now()->addDays(7)->toDateString()) }}"
                               min="{{ now()->toDateString() }}" required
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>

                    <div>
                        <label for="guests_estimate" class="block text-xs font-semibold text-ink mb-1">Estimasi Peserta <span class="text-[#9F1239]">*</span></label>
                        <input type="number" id="guests_estimate" name="guests_estimate" value="{{ old('guests_estimate', 20) }}" min="2" max="200" required
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>

                    <div>
                        <label for="budget_idr" class="block text-xs font-semibold text-ink mb-1">Estimasi Anggaran Konsumsi (Rp)</label>
                        <input type="number" id="budget_idr" name="budget_idr" value="{{ old('budget_idr') }}" min="0" step="50000"
                               placeholder="Contoh: 2500000"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>

                    <div>
                        <label for="space_needs" class="block text-xs font-semibold text-ink mb-1">Kebutuhan Ruang &amp; Peralatan</label>
                        <input type="text" id="space_needs" name="space_needs" value="{{ old('space_needs') }}"
                               placeholder="Meeting Corner VIP, layar presentasi"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>

                    <div>
                        <label for="revenue_share_scheme" class="block text-xs font-semibold text-ink mb-1">Skema Paket / Bagi Hasil</label>
                        <input type="text" id="revenue_share_scheme" name="revenue_share_scheme" value="{{ old('revenue_share_scheme') }}"
                               placeholder="Minimum order atau paket coffee break"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>
                </div>

                <div>
                    <label for="description" class="block text-xs font-semibold text-ink mb-1">Deskripsi Acara &amp; Rundown Singkat <span class="text-[#9F1239]">*</span></label>
                    <textarea id="description" name="description" rows="4" required
                              placeholder="Jelaskan konsep acara, perkiraan jam mulai dan selesai, serta kebutuhan khusus dari BRISE."
                              class="w-full rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2.5 text-sm text-ink">{{ old('description') }}</textarea>
                </div>

                <div>
                    <label for="proposal_file" class="block text-xs font-semibold text-ink mb-1">Unggah Proposal (PDF atau TXT, Maks 2 MB)</label>
                    <input type="file" id="proposal_file" name="proposal_file" accept=".pdf,.txt,application/pdf,text/plain"
                           class="block w-full text-xs text-muted-mono file:mr-4 file:min-h-11 file:px-4 file:rounded-xl file:border file:border-[#241A15]/18 file:text-xs file:font-semibold file:bg-sand file:text-ink hover:file:bg-burgundy hover:file:text-[#FAF7F1] file:transition-colors">
                </div>

                <div class="pt-1 flex justify-end">
                    <button type="submit"
                            class="min-h-11 px-6 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] font-semibold text-sm transition-colors">
                        Kirim Proposal Kerja Sama
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function partnershipChat(config) {
    return {
        loading: false,
        input: '',
        messages: [
            {
                sender: 'agent',
                text: 'Halo, saya AI Partnership Concierge BRISE Jember. Anda bisa menanyakan kapasitas ruang (Meeting Corner A 10 pax, VIP 16 pax, Outdoor Patio hingga 30 pax), kepadatan tanggal tertentu, atau skema konsumsi sebelum mengirim proposal.'
            }
        ],
        ask(text) {
            this.input = text;
            this.send();
        },
        async send() {
            const text = this.input.trim();
            if (!text || this.loading) return;
            this.messages.push({ sender: 'user', text });
            this.input = '';
            this.loading = true;
            this.scroll();

            try {
                const res = await fetch(config.chatUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': config.csrfToken
                    },
                    body: JSON.stringify({ message: text })
                });
                const data = await res.json();
                this.messages.push({
                    sender: 'agent',
                    text: data.reply_text || 'Silakan lanjutkan pengisian formulir di sebelah kanan.'
                });
            } catch (e) {
                this.messages.push({
                    sender: 'agent',
                    text: 'Koneksi ke AI Concierge sedang terganggu. Anda tetap bisa langsung mengirimkan formulir proposal di panel kanan.'
                });
            } finally {
                this.loading = false;
                this.scroll();
            }
        },
        scroll() {
            this.$nextTick(() => {
                if (this.$refs.scrollBox) {
                    this.$refs.scrollBox.scrollTop = this.$refs.scrollBox.scrollHeight;
                }
            });
        }
    };
}
</script>
@endpush
