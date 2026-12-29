@extends('layouts.portal')

@section('title', 'Pengajuan & Diskusi Kerja Sama Bisnis')

@section('content')
@php
    $types = $partnershipTypes ?? \App\Models\PartnershipInquiry::PARTNERSHIP_TYPES;
    $initialType = old('event_type', \App\Models\PartnershipInquiry::TYPE_SPONSORSHIP);
    if (! array_key_exists($initialType, $types)) {
        $initialType = \App\Models\PartnershipInquiry::TYPE_SPONSORSHIP;
    }
@endphp

<div class="max-w-7xl mx-auto px-5 sm:px-8 py-10 sm:py-12 space-y-6"
     x-data="{ selectedType: '{{ $initialType }}' }">
    <div class="space-y-1.5">
        <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy">Business Partnership Portal</p>
        <h1 class="font-serif text-3xl sm:text-4xl font-semibold text-ink leading-tight tracking-[-0.02em]">
            Pengajuan <span class="italic text-burgundy">Kerja Sama Bisnis.</span>
        </h1>
        <p class="text-sm text-muted-mono max-w-2xl leading-relaxed">
            Ajukan proposal kemitraan strategis bersama BRISE Coffee &amp; Eatery Jember, mulai dari <strong>Sponsorship</strong>, <strong>Mitra Supplier</strong>, <strong>Investor</strong>, hingga <strong>Open Tenant</strong>. Untuk reservasi meja atau ruang acara pribadi, silakan gunakan halaman <a href="{{ route('customer.booking') }}" class="text-burgundy font-semibold underline hover:text-burgundy-dark">Booking Tempat</a>.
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
                Proposal kerja sama bisnis Anda telah dicatat oleh BRISE Agentic AI dengan status <strong>Menunggu Konfirmasi Pemilik</strong>. Setelah ditinjau dan disetujui Pemilik BRISE, email resmi beserta tombol konfirmasi (berlaku <strong>2x24 jam</strong>) akan otomatis dikirim ke <strong class="font-mono">{{ $ticket['contact_email'] ?? '-' }}</strong>.
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs bg-ivory rounded-xl p-4 border border-[#A7F3D0]">
                <div>
                    <p class="text-muted-mono">Kategori Kerja Sama</p>
                    <p class="font-semibold text-ink mt-0.5">{{ $ticket['partnership_type_label'] ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-muted-mono">{{ $ticket['budget_label'] ?? 'Nilai Proposal' }}</p>
                    <p class="font-mono font-semibold text-ink mt-0.5 tabular-nums">
                        {{ ! empty($ticket['budget_idr']) ? 'Rp '.number_format((int) $ticket['budget_idr'], 0, ',', '.') : 'Akan didiskusikan' }}
                    </p>
                </div>
                <div>
                    <p class="text-muted-mono">Target Mulai / Durasi</p>
                    <p class="font-mono font-semibold text-ink mt-0.5">
                        {{ $ticket['requested_date'] ?? 'Fleksibel' }}@if(! empty($ticket['partnership_duration'])) &middot; {{ $ticket['partnership_duration'] }}@endif
                    </p>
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
        {{-- Left Column (5/12): AI Business Partnership Concierge Chat --}}
        <div class="lg:col-span-5 bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs flex flex-col min-h-[480px] lg:h-[720px]"
             x-data="partnershipChat({
                 chatUrl: '{{ route('customer.partnership.chat') }}',
                 csrfToken: '{{ csrf_token() }}',
                 getEventType: () => selectedType
             })">
            <div class="px-5 py-3.5 border-b border-[#241A15]/10 bg-[#FAF7F1] rounded-t-2xl">
                <p class="text-sm font-semibold text-ink">AI Business Partnership Concierge</p>
                <p class="font-mono text-[11px] text-muted-mono">Tanya skema sponsorship, supplier, investasi &amp; open tenant</p>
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
                    Menyiapkan jawaban untuk peluang kerja sama bisnis...
                </div>
            </div>

            <div class="p-4 border-t border-[#241A15]/10 space-y-2.5 bg-ivory rounded-b-2xl">
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" @click="selectedType = 'sponsorship'; ask('Bagaimana skema sponsorship dan benefit branding di BRISE?')"
                            class="min-h-11 px-3.5 rounded-full bg-sand/75 hover:bg-burgundy hover:text-[#FAF7F1] border border-[#241A15]/12 text-ink text-xs font-medium transition-colors">
                        Skema Sponsorship
                    </button>
                    <button type="button" @click="selectedType = 'supplier'; ask('Apa saja kebutuhan bahan baku dan syarat menjadi mitra supplier BRISE?')"
                            class="min-h-11 px-3.5 rounded-full bg-sand/75 hover:bg-burgundy hover:text-[#FAF7F1] border border-[#241A15]/12 text-ink text-xs font-medium transition-colors">
                        Syarat Supplier
                    </button>
                    <button type="button" @click="selectedType = 'investor'; ask('Apakah BRISE membuka peluang kerja sama investor atau ekspansi cabang?')"
                            class="min-h-11 px-3.5 rounded-full bg-sand/75 hover:bg-burgundy hover:text-[#FAF7F1] border border-[#241A15]/12 text-ink text-xs font-medium transition-colors">
                        Peluang Investor
                    </button>
                    <button type="button" @click="selectedType = 'open_tenant'; ask('Bagaimana ketentuan dan sistem sewa booth Open Tenant di BRISE?')"
                            class="min-h-11 px-3.5 rounded-full bg-sand/75 hover:bg-burgundy hover:text-[#FAF7F1] border border-[#241A15]/12 text-ink text-xs font-medium transition-colors">
                        Ketentuan Open Tenant
                    </button>
                </div>
                <form @submit.prevent="send()" class="flex gap-2">
                    <label for="partner-chat-input" class="sr-only">Tanya AI Business Partnership</label>
                    <input id="partner-chat-input" type="text" x-model="input" :disabled="loading"
                           placeholder="Tanya skema bisnis, MOQ, ROI, atau slot tenant..."
                           class="flex-1 min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    <button type="submit" :disabled="loading || !input.trim()"
                            class="min-h-11 px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark disabled:opacity-50 text-[#FAF7F1] text-xs font-semibold">
                        Tanya
                    </button>
                </form>
            </div>
        </div>

        {{-- Right Column (7/12): Official Business Partnership Proposal Form --}}
        <div class="lg:col-span-7">
            @if ($errors->any())
                <div class="mb-4 rounded-2xl bg-[#FFF1F2] border border-[#FECDD3] p-4 text-sm text-[#9F1239] space-y-1">
                    <p class="font-semibold">Periksa kembali isian proposal kerja sama Anda:</p>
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
                    <h2 class="font-serif text-2xl font-semibold text-ink">Formulir Proposal Kerja Sama Bisnis</h2>
                    <p class="text-xs text-muted-mono mt-0.5">Pilih kategori kemitraan untuk menampilkan rincian yang relevan. Semua proposal langsung ditinjau Pemilik BRISE.</p>
                </div>

                {{-- Category Selector Cards --}}
                <div class="space-y-2">
                    <label class="block text-xs font-semibold text-ink">Pilih Kategori Kerja Sama <span class="text-[#9F1239]">*</span></label>
                    <input type="hidden" name="event_type" :value="selectedType">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        @foreach ($types as $key => $meta)
                            <button type="button"
                                    @click="selectedType = '{{ $key }}'"
                                    :class="selectedType === '{{ $key }}'
                                        ? 'border-burgundy bg-burgundy/8 ring-1 ring-burgundy'
                                        : 'border-[#241A15]/14 bg-white hover:bg-[#FAF7F1]'"
                                    class="text-left rounded-xl border p-3.5 transition-all {{ $key === 'other' ? 'sm:col-span-2' : '' }}">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-sm font-semibold text-ink">{{ $meta['label'] }}</span>
                                    <span class="w-4 h-4 rounded-full border flex items-center justify-center shrink-0"
                                          :class="selectedType === '{{ $key }}' ? 'border-burgundy bg-burgundy' : 'border-[#241A15]/25'">
                                        <span x-show="selectedType === '{{ $key }}'" class="w-1.5 h-1.5 rounded-full bg-white"></span>
                                    </span>
                                </div>
                                <p class="text-[11px] text-muted-mono mt-1 leading-snug">{{ $meta['description'] }}</p>
                            </button>
                        @endforeach
                    </div>
                </div>

                <hr class="border-[#241A15]/10">

                {{-- Organization & PIC Info --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="organization_name" class="block text-xs font-semibold text-ink mb-1">Nama Perusahaan / Brand / Instansi <span class="text-[#9F1239]">*</span></label>
                        <input type="text" id="organization_name" name="organization_name" value="{{ old('organization_name') }}" required
                               placeholder="PT / CV / Brand / Nama Investor"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>

                    <div>
                        <label for="contact_name" class="block text-xs font-semibold text-ink mb-1">Nama Penanggung Jawab (PIC) <span class="text-[#9F1239]">*</span></label>
                        <input type="text" id="contact_name" name="contact_name" value="{{ old('contact_name') }}" required
                               placeholder="Nama lengkap PIC"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>

                    <div>
                        <label for="contact_phone" class="block text-xs font-semibold text-ink mb-1">No. WhatsApp / Telepon <span class="text-[#9F1239]">*</span></label>
                        <input type="text" id="contact_phone" name="contact_phone" value="{{ old('contact_phone') }}" required
                               placeholder="08xxxxxxxxxx"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>

                    <div>
                        <label for="contact_email" class="block text-xs font-semibold text-ink mb-1">Email Bisnis Aktif <span class="text-[#9F1239]">*</span></label>
                        <input type="email" id="contact_email" name="contact_email" value="{{ old('contact_email') }}" required
                               placeholder="nama@perusahaan.co.id"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                        <p class="mt-1 text-[11px] text-muted-mono">Email konfirmasi (batas 2x24 jam) dikirim setelah disetujui Pemilik.</p>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="company_profile_url" class="block text-xs font-semibold text-ink mb-1">Website / Instagram / Company Profile (Opsional)</label>
                        <input type="url" id="company_profile_url" name="company_profile_url" value="{{ old('company_profile_url') }}"
                               placeholder="https://perusahaan.co.id atau https://instagram.com/brand"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>
                </div>

                <hr class="border-[#241A15]/10">

                {{-- General Proposal Terms --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <label for="event_title" class="block text-xs font-semibold text-ink mb-1">Judul Proposal Kerja Sama <span class="text-[#9F1239]">*</span></label>
                        <input type="text" id="event_title" name="event_title" value="{{ old('event_title') }}" required
                               :placeholder="({
                                   sponsorship: 'Contoh: Sponsorship Program Musik & Aktivasi Brand 2027',
                                   supplier: 'Contoh: Penawaran Pasokan Biji Kopi Arabika Ijen Bulanan',
                                   investor: 'Contoh: Proposal Kemitraan Modal Ekspansi Cabang Kedua',
                                   open_tenant: 'Contoh: Pengajuan Booth Dessert Artisanal di Area Outdoor',
                                   other: 'Judul kolaborasi bisnis yang diajukan'
                               })[selectedType] || 'Judul proposal kerja sama bisnis'"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>

                    <div>
                        <label for="budget_idr" class="block text-xs font-semibold text-ink mb-1"
                               x-text="({
                                   sponsorship: 'Nilai Sponsorship (Rp)',
                                   supplier: 'Estimasi Nilai Kontrak / Pasok (Rp)',
                                   investor: 'Estimasi Nilai Investasi (Rp)',
                                   open_tenant: 'Estimasi Biaya / Budget Sewa Tenant (Rp)',
                                   other: 'Estimasi Nilai Kerja Sama (Rp)'
                               })[selectedType] || 'Estimasi Nilai Kerja Sama (Rp)'">
                            Estimasi Nilai Kerja Sama (Rp)
                        </label>
                        <input type="number" id="budget_idr" name="budget_idr" value="{{ old('budget_idr') }}" min="0" step="100000"
                               placeholder="Contoh: 15000000"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>

                    <div>
                        <label for="partnership_duration" class="block text-xs font-semibold text-ink mb-1">Durasi / Periode Kerja Sama</label>
                        <input type="text" id="partnership_duration" name="partnership_duration" value="{{ old('partnership_duration') }}"
                               placeholder="Contoh: 6 bulan, 1 tahun, atau 1 periode"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>

                    <div>
                        <label for="requested_date" class="block text-xs font-semibold text-ink mb-1">Target Tanggal Mulai (Opsional)</label>
                        <input type="date" id="requested_date" name="requested_date"
                               value="{{ old('requested_date') }}"
                               min="{{ now()->toDateString() }}"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>

                    <div>
                        <label for="revenue_share_scheme" class="block text-xs font-semibold text-ink mb-1">Skema Kerja Sama / Bagi Hasil / Termin</label>
                        <input type="text" id="revenue_share_scheme" name="revenue_share_scheme" value="{{ old('revenue_share_scheme') }}"
                               placeholder="Contoh: Revenue share 70:30, NET 30, atau barter produk"
                               class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                    </div>
                </div>

                {{-- Category-Specific Fields: SPONSORSHIP --}}
                <div x-show="selectedType === 'sponsorship'" x-cloak class="rounded-xl bg-[#FDF2F8]/60 border border-[#FBCFE8] p-4 space-y-3">
                    <p class="font-mono text-[10px] uppercase tracking-[0.12em] font-bold text-[#9D174D]">Detail Sponsorship</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="sponsorship_tier" class="block text-xs font-semibold text-ink mb-1">Paket / Bentuk Sponsorship</label>
                            <input type="text" id="sponsorship_tier" name="sponsorship_tier" value="{{ old('sponsorship_tier') }}"
                                   placeholder="Dana tunai, produk, atau media partner"
                                   class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                        </div>
                        <div>
                            <label for="target_audience" class="block text-xs font-semibold text-ink mb-1">Target Audiens / Segmentasi</label>
                            <input type="text" id="target_audience" name="target_audience" value="{{ old('target_audience') }}"
                                   placeholder="Mahasiswa, komunitas kreatif, profesional"
                                   class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                        </div>
                        <div class="sm:col-span-2">
                            <label for="brand_benefit" class="block text-xs font-semibold text-ink mb-1">Benefit &amp; Eksposur yang Diharapkan</label>
                            <input type="text" id="brand_benefit" name="brand_benefit" value="{{ old('brand_benefit') }}"
                                   placeholder="Penempatan logo, aktivasi booth, konten media sosial, sampling produk"
                                   class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                        </div>
                    </div>
                </div>

                {{-- Category-Specific Fields: SUPPLIER --}}
                <div x-show="selectedType === 'supplier'" x-cloak class="rounded-xl bg-[#EFF6FF]/70 border border-[#BFDBFE] p-4 space-y-3">
                    <p class="font-mono text-[10px] uppercase tracking-[0.12em] font-bold text-[#1D4ED8]">Detail Mitra Kerja Sama / Supplier</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="supply_category" class="block text-xs font-semibold text-ink mb-1">Kategori Barang / Jasa <span class="text-[#9F1239]">*</span></label>
                            <input type="text" id="supply_category" name="supply_category" value="{{ old('supply_category') }}"
                                   :required="selectedType === 'supplier'"
                                   placeholder="Biji kopi, susu, sirup, kemasan cup, mesin"
                                   class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                        </div>
                        <div>
                            <label for="unit_price_range" class="block text-xs font-semibold text-ink mb-1">Kisaran Harga Satuan / Grosir</label>
                            <input type="text" id="unit_price_range" name="unit_price_range" value="{{ old('unit_price_range') }}"
                                   placeholder="Contoh: Rp 145.000 / kg"
                                   class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                        </div>
                        <div>
                            <label for="moq_and_capacity" class="block text-xs font-semibold text-ink mb-1">MOQ &amp; Kapasitas Pasok</label>
                            <input type="text" id="moq_and_capacity" name="moq_and_capacity" value="{{ old('moq_and_capacity') }}"
                                   placeholder="Contoh: MOQ 20 kg, sanggup 200 kg/bulan"
                                   class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                        </div>
                        <div>
                            <label for="lead_time_days" class="block text-xs font-semibold text-ink mb-1">Lead Time Pengiriman (Hari)</label>
                            <input type="number" id="lead_time_days" name="lead_time_days" value="{{ old('lead_time_days') }}" min="0" max="180"
                                   placeholder="Contoh: 2"
                                   class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                        </div>
                    </div>
                </div>

                {{-- Category-Specific Fields: INVESTOR --}}
                <div x-show="selectedType === 'investor'" x-cloak class="rounded-xl bg-[#ECFDF5]/70 border border-[#A7F3D0] p-4 space-y-3">
                    <p class="font-mono text-[10px] uppercase tracking-[0.12em] font-bold text-[#065F46]">Detail Pengajuan Investor</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="investment_scheme" class="block text-xs font-semibold text-ink mb-1">Skema Investasi <span class="text-[#9F1239]">*</span></label>
                            <input type="text" id="investment_scheme" name="investment_scheme" value="{{ old('investment_scheme') }}"
                                   :required="selectedType === 'investor'"
                                   placeholder="Bagi hasil, ekuitas, atau pendanaan ekspansi"
                                   class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                        </div>
                        <div>
                            <label for="expected_roi" class="block text-xs font-semibold text-ink mb-1">Ekspektasi Return / ROI</label>
                            <input type="text" id="expected_roi" name="expected_roi" value="{{ old('expected_roi') }}"
                                   placeholder="Contoh: 15% per tahun / BEP 18 bulan"
                                   class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                        </div>
                        <div class="sm:col-span-2">
                            <label for="investor_background" class="block text-xs font-semibold text-ink mb-1">Profil / Portofolio Singkat Investor</label>
                            <input type="text" id="investor_background" name="investor_background" value="{{ old('investor_background') }}"
                                   placeholder="Angel investor / institusi / pengalaman industri F&B"
                                   class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                        </div>
                    </div>
                </div>

                {{-- Category-Specific Fields: OPEN TENANT --}}
                <div x-show="selectedType === 'open_tenant'" x-cloak class="rounded-xl bg-[#FFFBEB]/80 border border-[#FDE68A] p-4 space-y-3">
                    <p class="font-mono text-[10px] uppercase tracking-[0.12em] font-bold text-[#92400E]">Detail Pengajuan Open Tenant</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="tenant_product_type" class="block text-xs font-semibold text-ink mb-1">Jenis Produk / Brand Tenant <span class="text-[#9F1239]">*</span></label>
                            <input type="text" id="tenant_product_type" name="tenant_product_type" value="{{ old('tenant_product_type') }}"
                                   :required="selectedType === 'open_tenant'"
                                   placeholder="Dessert, pastry, dimsum, merchandise, dll."
                                   class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                        </div>
                        <div>
                            <label for="booth_size_needs" class="block text-xs font-semibold text-ink mb-1">Kebutuhan Ukuran Booth / Listrik</label>
                            <input type="text" id="booth_size_needs" name="booth_size_needs" value="{{ old('booth_size_needs') }}"
                                   placeholder="Contoh: 2x2 m outdoor + listrik 900W"
                                   class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                        </div>
                        <div class="sm:col-span-2">
                            <label for="operational_hours" class="block text-xs font-semibold text-ink mb-1">Rencana Jam Operasional Tenant</label>
                            <input type="text" id="operational_hours" name="operational_hours" value="{{ old('operational_hours') }}"
                                   placeholder="Contoh: Setiap hari 15.00 - 22.00 WIB"
                                   class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2 text-sm text-ink">
                        </div>
                    </div>
                </div>

                <div>
                    <label for="description" class="block text-xs font-semibold text-ink mb-1">Ringkasan Proposal &amp; Nilai Tambah <span class="text-[#9F1239]">*</span></label>
                    <textarea id="description" name="description" rows="4" required
                              placeholder="Jelaskan latar belakang bisnis Anda, penawaran utama, manfaat bagi kedua pihak, serta tindak lanjut yang diharapkan dari BRISE."
                              class="w-full rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2.5 text-sm text-ink">{{ old('description') }}</textarea>
                </div>

                <div>
                    <label for="proposal_file" class="block text-xs font-semibold text-ink mb-1">Unggah Proposal / Pitch Deck / Katalog Harga (PDF atau TXT, Maks 2 MB)</label>
                    <input type="file" id="proposal_file" name="proposal_file" accept=".pdf,.txt,application/pdf,text/plain"
                           class="block w-full text-xs text-muted-mono file:mr-4 file:min-h-11 file:px-4 file:rounded-xl file:border file:border-[#241A15]/18 file:text-xs file:font-semibold file:bg-sand file:text-ink hover:file:bg-burgundy hover:file:text-[#FAF7F1] file:transition-colors">
                </div>

                <div class="pt-1 flex justify-end">
                    <button type="submit"
                            class="min-h-11 px-6 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] font-semibold text-sm transition-colors">
                        Kirim Proposal Kerja Sama Bisnis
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
                text: 'Halo, saya AI Business Partnership Concierge BRISE Jember. Silakan tanyakan skema Sponsorship, syarat menjadi Mitra Supplier, peluang Investor, atau ketentuan Open Tenant sebelum mengirimkan proposal resmi di panel kanan.'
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
                const eventType = typeof config.getEventType === 'function' ? config.getEventType() : null;
                const res = await fetch(config.chatUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': config.csrfToken
                    },
                    body: JSON.stringify({
                        message: text,
                        event_type: eventType
                    })
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.messages.push({
                        sender: 'agent',
                        text: data.message || 'Pertanyaan terlalu singkat atau melewati batas permintaan. Coba ulangi beberapa saat lagi.'
                    });
                    return;
                }
                this.messages.push({
                    sender: 'agent',
                    text: data.reply_text || 'Silakan lengkapi formulir proposal kerja sama bisnis di panel kanan.'
                });
            } catch (e) {
                this.messages.push({
                    sender: 'agent',
                    text: 'Koneksi ke AI Concierge sedang terganggu. Anda tetap bisa langsung mengirimkan formulir proposal kerja sama bisnis di panel kanan.'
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
