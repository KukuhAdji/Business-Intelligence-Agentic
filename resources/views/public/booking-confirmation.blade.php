@extends('layouts.portal')

@section('title', 'Konfirmasi Reservasi Ruangan')

@section('content')
<section class="max-w-2xl mx-auto px-5 sm:px-8 py-12 sm:py-16">
    @if (in_array($state, ['confirmed', 'already_confirmed'], true) && $reservation)
        <div class="bg-ivory rounded-2xl border border-[#A7F3D0] shadow-xs overflow-hidden">
            <div class="bg-[#065F46] text-[#FAF7F1] px-6 sm:px-8 py-6 space-y-2">
                <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-[#D1FAE5]">
                    Konfirmasi Email Berhasil
                </p>
                <h1 class="font-serif text-3xl sm:text-4xl font-semibold leading-tight text-[#FAF7F1]">
                    Reservasi anda telah dikonfirmasi
                </h1>
            </div>

            <div class="p-6 sm:p-8 space-y-6">
                <p class="text-sm text-ink leading-relaxed">
                    Terima kasih, <strong>{{ $reservation->customer_name }}</strong>. Jadwal ruangan Anda kini aktif dan tercatat pada sistem BRISE Coffee &amp; Eatery Jember. Tunjukkan kode booking berikut saat tiba di gerai.
                </p>

                <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/12 p-5 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-[#241A15]/10">
                        <div>
                            <p class="font-mono text-[10px] uppercase tracking-[0.14em] text-muted-mono">Kode Booking</p>
                            <p class="font-mono text-2xl font-bold text-burgundy tracking-wider mt-0.5 tabular-nums">
                                {{ $reservation->booking_code }}
                            </p>
                        </div>
                        <span class="px-3 py-1 rounded-full bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] text-xs font-semibold">
                            Terkonfirmasi
                        </span>
                    </div>

                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs">
                        <div>
                            <dt class="text-muted-mono">Ruang / Meja</dt>
                            <dd class="font-semibold text-ink mt-0.5">
                                {{ $reservation->table?->code }} &middot; {{ $reservation->table?->name }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-mono">Jumlah Tamu</dt>
                            <dd class="font-semibold text-ink mt-0.5 tabular-nums">
                                {{ $reservation->party_size }} orang{{ $reservation->is_vip ? ' (VIP)' : '' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-mono">Jadwal Kunjungan</dt>
                            <dd class="font-mono font-semibold text-ink mt-0.5 tabular-nums">
                                {{ $reservation->start_time->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') }} - {{ $reservation->end_time->timezone(config('app.timezone', 'Asia/Jakarta'))->format('H:i') }} WIB
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-mono">Email Tercatat</dt>
                            <dd class="font-medium text-ink mt-0.5 break-all">
                                {{ $reservation->customer_email ?? '-' }}
                            </dd>
                        </div>
                    </dl>

                    @if (! empty($reservation->preselected_menus))
                        <div class="pt-3 border-t border-[#241A15]/10 text-xs space-y-1">
                            <p class="font-mono text-[10px] uppercase tracking-[0.12em] text-muted-mono">Menu Pendamping Terlampir</p>
                            @foreach ($reservation->preselected_menus as $pm)
                                <p class="text-ink">{{ $pm['qty'] ?? 1 }}x {{ $pm['name'] ?? ($pm['sku'] ?? 'Menu') }}</p>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('home') }}"
                       class="min-h-11 inline-flex items-center justify-center px-5 rounded-full bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-sm font-semibold transition-colors">
                        Kembali ke Beranda
                    </a>
                    <a href="{{ route('customer.menu-ai') }}"
                       class="min-h-11 inline-flex items-center justify-center px-5 rounded-full border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-ink text-sm font-semibold transition-colors">
                        Lihat Rekomendasi Menu AI
                    </a>
                </div>
            </div>
        </div>
    @elseif ($state === 'cancelled' && $reservation)
        <div class="bg-ivory rounded-2xl border border-[#FECDD3] shadow-xs overflow-hidden">
            <div class="bg-[#9F1239] text-[#FAF7F1] px-6 sm:px-8 py-6 space-y-2">
                <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-[#FFE4E6]">Status Reservasi</p>
                <h1 class="font-serif text-3xl font-semibold leading-tight text-[#FAF7F1]">
                    Reservasi {{ $reservation->booking_code }} telah dibatalkan
                </h1>
            </div>
            <div class="p-6 sm:p-8 space-y-5">
                <p class="text-sm text-ink leading-relaxed">
                    Reservasi atas nama <strong>{{ $reservation->customer_name }}</strong> telah dibatalkan oleh tim operasional BRISE sehingga tidak dapat dikonfirmasi lagi.
                </p>
                @if ($reservation->notes)
                    <div class="rounded-xl bg-[#FFF1F2] border border-[#FECDD3] p-4 text-xs text-[#9F1239]">
                        {{ $reservation->notes }}
                    </div>
                @endif
                <a href="{{ route('customer.booking') }}"
                   class="min-h-11 inline-flex items-center justify-center px-6 rounded-full bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-sm font-semibold transition-colors">
                    Buat Booking Baru
                </a>
            </div>
        </div>
    @else
        <div class="bg-ivory rounded-2xl border border-[#FDE68A] shadow-xs overflow-hidden">
            <div class="bg-[#92400E] text-[#FAF7F1] px-6 sm:px-8 py-6 space-y-2">
                <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-[#FEF3C7]">Batas Waktu Berakhir</p>
                <h1 class="font-serif text-3xl font-semibold leading-tight text-[#FAF7F1]">
                    Tautan konfirmasi sudah kedaluwarsa
                </h1>
            </div>
            <div class="p-6 sm:p-8 space-y-5">
                <p class="text-sm text-ink leading-relaxed">
                    Batas waktu konfirmasi email selama 10 menit telah berakhir sehingga AI Agentic secara otomatis menghapus pemesanan tersebut dari sistem, atau tautan konfirmasi tidak ditemukan.
                </p>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('customer.booking') }}"
                       class="min-h-11 inline-flex items-center justify-center px-6 rounded-full bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-sm font-semibold transition-colors">
                        Buat Booking Baru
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
