@extends('layouts.portal')

@section('title', 'Aktivitas Saya')

@section('content')
<div class="max-w-7xl mx-auto px-5 sm:px-8 py-10 sm:py-12 space-y-6" x-data="{ tab: 'booking' }">
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="space-y-1">
            <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy">Profil Pelanggan</p>
            <h1 class="font-serif text-3xl font-semibold text-ink">{{ auth()->user()->name }}</h1>
            <p class="text-xs text-muted-mono">
                {{ auth()->user()->email }}@if(auth()->user()->phone) &middot; {{ auth()->user()->phone }} @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2.5">
            <a href="{{ route('customer.menu-ai') }}"
               class="min-h-11 inline-flex items-center px-4 rounded-full border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-xs font-semibold text-ink">
                Tanya AI Barista
            </a>
            <a href="{{ route('customer.booking') }}"
               class="min-h-11 inline-flex items-center px-5 rounded-full bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold">
                Booking Tempat Baru
            </a>
        </div>
    </div>

    <div class="flex flex-wrap gap-2" role="tablist" aria-label="Kategori aktivitas saya">
        <button type="button" role="tab" :aria-selected="tab === 'booking'" @click="tab = 'booking'"
                :class="tab === 'booking' ? 'bg-burgundy text-[#FAF7F1] border-burgundy' : 'bg-ivory text-ink border-[#241A15]/15 hover:bg-sand/60'"
                class="min-h-11 px-4 rounded-full border text-xs font-semibold transition-colors">
            Booking Ruangan ({{ $reservations->count() }})
        </button>
        <button type="button" role="tab" :aria-selected="tab === 'partnership'" @click="tab = 'partnership'"
                :class="tab === 'partnership' ? 'bg-burgundy text-[#FAF7F1] border-burgundy' : 'bg-ivory text-ink border-[#241A15]/15 hover:bg-sand/60'"
                class="min-h-11 px-4 rounded-full border text-xs font-semibold transition-colors">
            Pengajuan Kerja Sama ({{ $inquiries->count() }})
        </button>
        <button type="button" role="tab" :aria-selected="tab === 'menu'" @click="tab = 'menu'"
                :class="tab === 'menu' ? 'bg-burgundy text-[#FAF7F1] border-burgundy' : 'bg-ivory text-ink border-[#241A15]/15 hover:bg-sand/60'"
                class="min-h-11 px-4 rounded-full border text-xs font-semibold transition-colors">
            Referensi Menu Favorit ({{ $preferences->count() }})
        </button>
    </div>

    {{-- Tab 1: Booking Ruangan --}}
    <div x-show="tab === 'booking'" class="space-y-4">
        @forelse ($reservations as $res)
            @php
                $badge = match ($res->status) {
                    'confirmed', 'completed' => ['Terkonfirmasi', 'bg-[#ECFDF5] text-[#065F46] border-[#A7F3D0]'],
                    'pending_approval', 'escalated' => ['Menunggu Tinjauan Manager', 'bg-[#FFFBEB] text-[#92400E] border-[#FDE68A]'],
                    default => ['Dibatalkan', 'bg-[#FFF1F2] text-[#9F1239] border-[#FECDD3]'],
                };
            @endphp
            <article class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-xs font-bold px-2.5 py-0.5 rounded-lg bg-sand text-ink tabular-nums">{{ $res->booking_code }}</span>
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $badge[1] }}">{{ $badge[0] }}</span>
                    </div>
                    <p class="font-serif text-xl font-semibold text-ink">{{ $res->table?->name ?? 'Ruang BRISE' }} ({{ $res->party_size }} orang)</p>
                    <p class="font-mono text-xs text-muted-mono tabular-nums">
                        {{ $res->start_time->translatedFormat('d M Y, H:i') }} - {{ $res->end_time->format('H:i') }} WIB
                    </p>
                </div>
                @if (! empty($res->preselected_menus))
                    <div class="text-xs bg-[#FAF7F1] rounded-xl p-3 border border-[#241A15]/10 sm:max-w-xs">
                        <p class="font-mono text-[10px] uppercase text-muted-mono mb-1">Menu Terlampir</p>
                        @foreach ($res->preselected_menus as $pm)
                            <p class="text-ink">{{ $pm['qty'] ?? 1 }}x {{ $pm['name'] ?? $pm['sku'] }}</p>
                        @endforeach
                    </div>
                @endif
            </article>
        @empty
            <div class="bg-[#FAF7F1] border border-[#241A15]/10 rounded-2xl p-8 text-center space-y-3">
                <p class="text-sm font-semibold text-ink">Belum ada riwayat booking ruangan.</p>
                <p class="text-xs text-muted-mono">Anda dapat memesan area Indoor AC, Outdoor Teras, atau Meeting Corner secara langsung.</p>
                <a href="{{ route('customer.booking') }}"
                   class="min-h-11 inline-flex items-center px-5 rounded-full bg-burgundy text-[#FAF7F1] text-xs font-semibold">
                    Mulai Booking Ruangan
                </a>
            </div>
        @endforelse
    </div>

    {{-- Tab 2: Pengajuan Kerja Sama --}}
    <div x-show="tab === 'partnership'" x-cloak class="space-y-4">
        @forelse ($inquiries as $inq)
            @php
                $pBadge = match ($inq->status) {
                    'approved' => ['Disetujui Pemilik', 'bg-[#ECFDF5] text-[#065F46] border-[#A7F3D0]'],
                    'rejected' => ['Ditolak', 'bg-[#FFF1F2] text-[#9F1239] border-[#FECDD3]'],
                    default => ['Dalam Evaluasi', 'bg-[#FFFBEB] text-[#92400E] border-[#FDE68A]'],
                };
            @endphp
            <article class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="font-mono text-xs font-bold px-2.5 py-0.5 rounded-lg bg-sand text-ink">{{ $inq->inquiry_code }}</span>
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $pBadge[1] }}">{{ $pBadge[0] }}</span>
                    </div>
                    <span class="font-mono text-xs text-muted-mono">{{ $inq->requested_date?->translatedFormat('d M Y') }}</span>
                </div>
                <h2 class="font-serif text-xl font-semibold text-ink">{{ $inq->event_title }}</h2>
                <p class="text-xs text-muted-mono">{{ $inq->organization_name }} &middot; {{ $inq->guests_estimate }} peserta</p>
                @if (! empty($inq->extracted_params['locked_booking_code']))
                    <p class="text-xs font-semibold text-[#065F46]">
                        Kode Kunci Ruang Acara: <span class="font-mono">{{ $inq->extracted_params['locked_booking_code'] }}</span>
                    </p>
                @endif
            </article>
        @empty
            <div class="bg-[#FAF7F1] border border-[#241A15]/10 rounded-2xl p-8 text-center space-y-3">
                <p class="text-sm font-semibold text-ink">Belum ada pengajuan kerja sama tercatat.</p>
                <p class="text-xs text-muted-mono">Konsultasikan ide acara komunitas atau workshop Anda bersama AI Partnership Concierge.</p>
                <a href="{{ route('customer.partnership') }}"
                   class="min-h-11 inline-flex items-center px-5 rounded-full bg-burgundy text-[#FAF7F1] text-xs font-semibold">
                    Ajukan Kerja Sama Acara
                </a>
            </div>
        @endforelse
    </div>

    {{-- Tab 3: Referensi Menu Favorit --}}
    <div x-show="tab === 'menu'" x-cloak class="space-y-4">
        @forelse ($preferences as $pref)
            <article class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 space-y-3">
                <div class="flex items-center justify-between gap-2 text-xs text-muted-mono">
                    <span class="font-mono uppercase text-[10px] text-burgundy">Kurasi AI Barista</span>
                    <span class="font-mono tabular-nums">{{ $pref->created_at?->translatedFormat('d M Y H:i') }}</span>
                </div>
                <p class="text-sm font-semibold text-ink">"{{ $pref->prompt_text }}"</p>
                <p class="text-xs text-muted-mono leading-relaxed">{{ $pref->ai_summary }}</p>
                <div class="flex flex-wrap gap-2 pt-1">
                    @foreach (($pref->recommended_menu_ids ?? []) as $mid)
                        @if ($m = $menusById->get($mid))
                            <a href="{{ route('customer.booking', ['menus' => $m->sku]) }}"
                               class="min-h-11 inline-flex items-center gap-2 px-3.5 rounded-full bg-[#FAF7F1] border border-[#241A15]/15 hover:border-burgundy text-xs font-medium text-ink">
                                <span>{{ $m->name }}</span>
                                <span class="font-mono text-burgundy">Rp {{ number_format($m->price_idr, 0, ',', '.') }}</span>
                            </a>
                        @endif
                    @endforeach
                </div>
            </article>
        @empty
            <div class="bg-[#FAF7F1] border border-[#241A15]/10 rounded-2xl p-8 text-center space-y-3">
                <p class="text-sm font-semibold text-ink">Belum ada riwayat kurasi menu AI tersimpan.</p>
                <p class="text-xs text-muted-mono">Tanyakan referensi kopi atau camilan yang Anda inginkan di halaman Rekomendasi Menu AI.</p>
                <a href="{{ route('customer.menu-ai') }}"
                   class="min-h-11 inline-flex items-center px-5 rounded-full bg-burgundy text-[#FAF7F1] text-xs font-semibold">
                    Buka Rekomendasi Menu AI
                </a>
            </div>
        @endforelse
    </div>
</div>
@endsection
