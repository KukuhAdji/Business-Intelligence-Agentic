@extends('layouts.portal')

@section('title', 'Ajuan Kemitraan & Acara')
@section('editorial', '1')

@section('content')
<div class="max-w-4xl mx-auto px-5 sm:px-8 py-10 sm:py-12 space-y-8">
    <div class="space-y-2">
        <a href="{{ route('portal.index') }}" class="inline-flex items-center gap-1.5 text-xs font-medium text-muted-mono hover:text-burgundy transition-colors">
            &larr; Kembali ke Portal Publik
        </a>
        <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy pt-1">Kemitraan &amp; Komunitas</p>
        <h1 class="font-serif text-3xl sm:text-4xl text-ink leading-tight tracking-[-0.02em]">
            Ajuan Kemitraan &amp; <span class="italic text-burgundy">Acara Komunitas.</span>
        </h1>
        <p class="text-sm text-muted-mono leading-relaxed">
            Unggah berkas proposal (PDF/TXT) dan/atau lengkapi detail acara Anda. Sistem akan memproses ekstraksi awal dan menerbitkan nomor tiket dalam waktu kurang dari 30 detik.
        </p>
    </div>

    {{-- Ticket Confirmation Banner --}}
    @if (session('partnership_ticket'))
        @php
            $ticket = session('partnership_ticket');
            $seconds = number_format(($ticket['response_time_ms'] ?? 150) / 1000, 2);
        @endphp
        <div class="rounded-2xl bg-emerald-50 border border-emerald-200 p-6 shadow-xs space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-600 text-white text-xs font-semibold">
                        Tiket Diterima
                    </span>
                    <h2 class="font-serif text-xl sm:text-2xl text-emerald-950 mt-2">
                        Nomor Tiket Anda: <span class="font-mono text-lg sm:text-xl tracking-wide font-medium">{{ $ticket['inquiry_code'] }}</span>
                    </h2>
                    <p class="text-sm text-emerald-800 mt-0.5">
                        {{ $ticket['event_title'] }} &mdash; {{ $ticket['organization_name'] }}
                    </p>
                </div>
                <div class="text-right">
                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-ivory border border-emerald-200 font-mono text-[11px] font-medium text-emerald-800">
                        Waktu Respons: {{ $seconds }} dtk (&lt; 30 dtk)
                    </span>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs bg-ivory/90 rounded-xl p-4 border border-emerald-200/70">
                <div>
                    <p class="text-muted-mono">Tanggal Diajukan</p>
                    <p class="font-mono font-medium text-ink mt-0.5">{{ $ticket['requested_date'] ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-muted-mono">Estimasi Peserta</p>
                    <p class="font-semibold text-ink mt-0.5">{{ $ticket['guests_estimate'] ?? '-' }} orang</p>
                </div>
                <div>
                    <p class="text-muted-mono">Status Tindak Lanjut</p>
                    <p class="font-semibold text-emerald-800 mt-0.5">
                        {{ ($ticket['ai_connected'] ?? false) ? 'Dievaluasi Awal • Menunggu Klarifikasi Tim BRISE' : 'Tercatat • Menunggu Peninjauan Tim BRISE' }}
                    </p>
                </div>
            </div>

            <p class="text-xs text-emerald-900">
                Simpan nomor tiket <span class="font-mono font-semibold">{{ $ticket['inquiry_code'] }}</span> sebagai referensi saat tim BRISE Coffee Shop Jember menghubungi Anda.
            </p>
        </div>
    @endif

    {{-- Validation Errors --}}
    @if ($errors->any())
        <div class="rounded-2xl bg-rose-50 border border-rose-200 p-4 text-sm text-rose-800 space-y-1">
            <p class="font-semibold">Mohon periksa kembali isian formulir Anda:</p>
            <ul class="list-disc list-inside text-xs space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Form --}}
    <form method="POST" action="{{ route('portal.kemitraan.store') }}" enctype="multipart/form-data"
          class="bg-ivory rounded-2xl border border-[#241A15]/10 p-6 sm:p-8 shadow-xs space-y-6">
        @csrf

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
            <div>
                <label for="organization_name" class="block text-xs font-medium text-ink/85 mb-1.5">
                    Nama Organisasi / Komunitas <span class="text-rose-600">*</span>
                </label>
                <input type="text" id="organization_name" name="organization_name" value="{{ old('organization_name') }}" required
                       placeholder="Contoh: Komunitas Kopi & Buku Jember"
                       class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/60 focus:outline-none focus:ring-2 focus:ring-burgundy/20 focus:border-burgundy">
            </div>

            <div>
                <label for="contact_name" class="block text-xs font-medium text-ink/85 mb-1.5">
                    Nama Penanggung Jawab <span class="text-rose-600">*</span>
                </label>
                <input type="text" id="contact_name" name="contact_name" value="{{ old('contact_name') }}" required
                       placeholder="Contoh: Nadia Putri"
                       class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/60 focus:outline-none focus:ring-2 focus:ring-burgundy/20 focus:border-burgundy">
            </div>

            <div>
                <label for="contact_phone" class="block text-xs font-medium text-ink/85 mb-1.5">
                    Nomor WhatsApp / Telepon <span class="text-rose-600">*</span>
                </label>
                <input type="text" id="contact_phone" name="contact_phone" value="{{ old('contact_phone') }}" required
                       placeholder="0812xxxxxxxx"
                       class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/60 focus:outline-none focus:ring-2 focus:ring-burgundy/20 focus:border-burgundy">
            </div>

            <div>
                <label for="contact_email" class="block text-xs font-medium text-ink/85 mb-1.5">
                    Email Kontak (Opsional)
                </label>
                <input type="email" id="contact_email" name="contact_email" value="{{ old('contact_email') }}"
                       placeholder="komunitas@contoh.id"
                       class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/60 focus:outline-none focus:ring-2 focus:ring-burgundy/20 focus:border-burgundy">
            </div>
        </div>

        <hr class="border-[#241A15]/10">

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
            <div class="sm:col-span-2">
                <label for="event_title" class="block text-xs font-medium text-ink/85 mb-1.5">
                    Judul Acara / Program Kemitraan <span class="text-rose-600">*</span>
                </label>
                <input type="text" id="event_title" name="event_title" value="{{ old('event_title') }}" required
                       placeholder="Contoh: Workshop Desain Produk UMKM & Bincang Kopi"
                       class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/60 focus:outline-none focus:ring-2 focus:ring-burgundy/20 focus:border-burgundy">
            </div>

            <div>
                <label for="event_type" class="block text-xs font-medium text-ink/85 mb-1.5">
                    Jenis Acara <span class="text-rose-600">*</span>
                </label>
                <select id="event_type" name="event_type" required
                        class="w-full rounded-xl border border-[#241A15]/15 px-3.5 py-2.5 text-sm text-ink bg-white focus:outline-none focus:ring-2 focus:ring-burgundy/20 focus:border-burgundy">
                    <option value="workshop" @selected(old('event_type') === 'workshop')>Workshop / Kelas</option>
                    <option value="community_screening" @selected(old('event_type') === 'community_screening')>Screening Film / Diskusi</option>
                    <option value="acoustic_night" @selected(old('event_type') === 'acoustic_night')>Acoustic Night / Musik</option>
                    <option value="pop_up_booth" @selected(old('event_type') === 'pop_up_booth')>Pop-Up Booth / Bazaar</option>
                    <option value="corporate_meeting" @selected(old('event_type') === 'corporate_meeting')>Meeting / Rapat Eksternal</option>
                    <option value="other" @selected(old('event_type') === 'other')>Lainnya</option>
                </select>
            </div>

            <div>
                <label for="requested_date" class="block text-xs font-medium text-ink/85 mb-1.5">
                    Rencana Tanggal Acara <span class="text-rose-600">*</span>
                </label>
                <input type="date" id="requested_date" name="requested_date"
                       value="{{ old('requested_date', now()->addDays(7)->toDateString()) }}"
                       min="{{ now()->toDateString() }}" required
                       class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3.5 py-2.5 text-sm text-ink focus:outline-none focus:ring-2 focus:ring-burgundy/20 focus:border-burgundy">
            </div>

            <div>
                <label for="guests_estimate" class="block text-xs font-medium text-ink/85 mb-1.5">
                    Estimasi Jumlah Peserta <span class="text-rose-600">*</span>
                </label>
                <input type="number" id="guests_estimate" name="guests_estimate" value="{{ old('guests_estimate', 20) }}" min="2" max="200" required
                       class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3.5 py-2.5 text-sm text-ink focus:outline-none focus:ring-2 focus:ring-burgundy/20 focus:border-burgundy">
            </div>

            <div>
                <label for="budget_idr" class="block text-xs font-medium text-ink/85 mb-1.5">
                    Estimasi Anggaran Konsumsi / Acara (Rp, Opsional)
                </label>
                <input type="number" id="budget_idr" name="budget_idr" value="{{ old('budget_idr') }}" min="0" step="50000"
                       placeholder="Contoh: 2000000"
                       class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/60 focus:outline-none focus:ring-2 focus:ring-burgundy/20 focus:border-burgundy">
            </div>

            <div>
                <label for="space_needs" class="block text-xs font-medium text-ink/85 mb-1.5">
                    Kebutuhan Ruang &amp; Peralatan (Opsional)
                </label>
                <input type="text" id="space_needs" name="space_needs" value="{{ old('space_needs') }}"
                       placeholder="Contoh: Meeting Corner VIP, TV/Proyektor, 2 Mic"
                       class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/60 focus:outline-none focus:ring-2 focus:ring-burgundy/20 focus:border-burgundy">
            </div>

            <div>
                <label for="revenue_share_scheme" class="block text-xs font-medium text-ink/85 mb-1.5">
                    Skema Bagi Hasil / Paket Konsumsi (Opsional)
                </label>
                <input type="text" id="revenue_share_scheme" name="revenue_share_scheme" value="{{ old('revenue_share_scheme') }}"
                       placeholder="Contoh: Minimum order Rp 75rb/peserta atau bagi hasil 70:30"
                       class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/60 focus:outline-none focus:ring-2 focus:ring-burgundy/20 focus:border-burgundy">
            </div>
        </div>

        <div>
            <label for="description" class="block text-xs font-medium text-ink/85 mb-1.5">
                Deskripsi Lengkap Acara &amp; Rundown Singkat <span class="text-rose-600">*</span>
            </label>
            <textarea id="description" name="description" rows="4" required
                      placeholder="Jelaskan konsep acara, perkiraan jam mulai–selesai, serta kebutuhan khusus dari pihak BRISE Coffee Shop..."
                      class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/60 focus:outline-none focus:ring-2 focus:ring-burgundy/20 focus:border-burgundy">{{ old('description') }}</textarea>
        </div>

        <div>
            <label for="proposal_file" class="block text-xs font-medium text-ink/85 mb-1.5">
                Unggah Berkas Proposal (PDF atau TXT, Maks 2 MB &mdash; Opsional)
            </label>
            <input type="file" id="proposal_file" name="proposal_file" accept=".pdf,.txt,application/pdf,text/plain"
                   class="block w-full text-xs text-muted-mono file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border file:border-[#241A15]/15 file:text-xs file:font-medium file:bg-sand/80 file:text-ink hover:file:bg-burgundy/10 hover:file:text-burgundy file:transition-colors cursor-pointer">
            <p class="font-mono text-[11px] text-muted-mono mt-1.5">Jika berupa file .txt, isi proposal akan diekstrak otomatis bersama deskripsi acara.</p>
        </div>

        <div class="pt-2 flex items-center justify-end gap-3">
            <button type="submit"
                    class="px-6 py-3 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#F6F1E7] font-semibold text-sm transition-colors shadow-xs cursor-pointer">
                Kirim Ajuan Kemitraan
            </button>
        </div>
    </form>
</div>
@endsection
