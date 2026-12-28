@extends('layouts.portal')

@section('title', 'Konfirmasi Kerja Sama Bisnis')

@section('content')
<section class="max-w-2xl mx-auto px-5 sm:px-8 py-12 sm:py-16">
    @if (in_array($state, ['confirmed', 'already_confirmed'], true) && $inquiry)
        <div class="bg-ivory rounded-2xl border border-[#A7F3D0] shadow-xs overflow-hidden">
            <div class="bg-[#065F46] text-[#FAF7F1] px-6 sm:px-8 py-6 space-y-2">
                <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-[#D1FAE5]">
                    Konfirmasi Kerja Sama Berhasil
                </p>
                <h1 class="font-serif text-3xl sm:text-4xl font-semibold leading-tight text-[#FAF7F1]">
                    Pengajuan kerja sama Anda telah dikonfirmasi
                </h1>
            </div>

            <div class="p-6 sm:p-8 space-y-6">
                <p class="text-sm text-ink leading-relaxed">
                    Terima kasih, <strong>{{ $inquiry->contact_name }}</strong> ({{ $inquiry->organization_name }}). Kerja sama bisnis kategori <strong>{{ $inquiry->partnershipTypeLabel() }}</strong> Anda telah resmi terkonfirmasi pada sistem BRISE Coffee &amp; Eatery Jember. Tim manajemen akan segera menindaklanjuti tahap berikutnya.
                </p>

                <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/12 p-5 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-[#241A15]/10">
                        <div>
                            <p class="font-mono text-[10px] uppercase tracking-[0.14em] text-muted-mono">Kode Pengajuan</p>
                            <p class="font-mono text-2xl font-bold text-burgundy tracking-wider mt-0.5 tabular-nums">
                                {{ $inquiry->inquiry_code }}
                            </p>
                        </div>
                        <span class="px-3 py-1 rounded-full bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] text-xs font-semibold">
                            Terkonfirmasi Mitra
                        </span>
                    </div>

                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs">
                        <div>
                            <dt class="text-muted-mono">Kategori Kerja Sama</dt>
                            <dd class="font-semibold text-ink mt-0.5">{{ $inquiry->partnershipTypeLabel() }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-mono">Target Mulai</dt>
                            <dd class="font-mono font-semibold text-ink mt-0.5">{{ $inquiry->requested_date?->translatedFormat('d M Y') ?? 'Akan dijadwalkan' }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-muted-mono">Judul Proposal</dt>
                            <dd class="font-semibold text-ink mt-0.5">{{ $inquiry->event_title }}</dd>
                        </div>
                        @if ($inquiry->budget_idr)
                            <div>
                                <dt class="text-muted-mono">{{ $inquiry->budgetLabel() }}</dt>
                                <dd class="font-mono font-semibold text-ink mt-0.5 tabular-nums">Rp {{ number_format($inquiry->budget_idr, 0, ',', '.') }}</dd>
                            </div>
                        @endif
                        @if ($inquiry->businessParam('partnership_duration'))
                            <div>
                                <dt class="text-muted-mono">Durasi / Periode</dt>
                                <dd class="font-semibold text-ink mt-0.5">{{ $inquiry->businessParam('partnership_duration') }}</dd>
                            </div>
                        @endif
                        @if ($reservation)
                            <div>
                                <dt class="text-muted-mono">Ruang Meeting / Area Tenant</dt>
                                <dd class="font-semibold text-ink mt-0.5">
                                    {{ $reservation->table?->code }} &middot; {{ $reservation->table?->name }} ({{ $reservation->booking_code }})
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-mono">Jadwal</dt>
                                <dd class="font-mono font-semibold text-ink mt-0.5 tabular-nums">
                                    {{ $reservation->start_time->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') }} - {{ $reservation->end_time->timezone(config('app.timezone', 'Asia/Jakarta'))->format('H:i') }} WIB
                                </dd>
                            </div>
                        @endif
                    </dl>
                </div>

                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('home') }}"
                       class="min-h-11 inline-flex items-center justify-center px-5 rounded-full bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-sm font-semibold transition-colors">
                        Kembali ke Beranda
                    </a>
                    <a href="{{ route('customer.partnership') }}"
                       class="min-h-11 inline-flex items-center justify-center px-5 rounded-full border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-ink text-sm font-semibold transition-colors">
                        Halaman Kerja Sama Bisnis
                    </a>
                </div>
            </div>
        </div>
    @else
        <div class="bg-ivory rounded-2xl border border-[#FDE68A] shadow-xs overflow-hidden">
            <div class="bg-[#92400E] text-[#FAF7F1] px-6 sm:px-8 py-6 space-y-2">
                <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-[#FEF3C7]">Konfirmasi Tidak Tersedia</p>
                <h1 class="font-serif text-3xl font-semibold leading-tight text-[#FAF7F1]">
                    Tautan konfirmasi kerja sama sudah kedaluwarsa
                </h1>
            </div>
            <div class="p-6 sm:p-8 space-y-5">
                <p class="text-sm text-ink leading-relaxed">
                    Batas waktu konfirmasi selama 2x24 jam telah berakhir sehingga persetujuan kerja sama bisnis ini otomatis kedaluwarsa, atau tautan yang dibuka tidak valid.
                </p>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('customer.partnership') }}"
                       class="min-h-11 inline-flex items-center justify-center px-6 rounded-full bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-sm font-semibold transition-colors">
                        Ajukan Kerja Sama Baru
                    </a>
                    <a href="{{ route('home') }}"
                       class="min-h-11 inline-flex items-center justify-center px-5 rounded-full border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-ink text-sm font-semibold transition-colors">
                        Kembali ke Beranda
                    </a>
                </div>
            </div>
        </div>
    @endif
</section>
@endsection
