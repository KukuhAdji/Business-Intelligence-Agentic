@extends('layouts.portal')

@section('title', 'BRISE Coffee & Eatery Jember')

@php
    $highlightCategories = $highlights
        ->map(fn (array $item): array => [
            'slug' => $item['category_slug'] ?? 'menu',
            'label' => $item['category'] ?? 'Menu',
        ])
        ->unique('slug')
        ->values();

    $areas = [
        [
            'key' => 'indoor',
            'code' => 'IN-01–04',
            'capacity' => '2–4 Pax / Meja',
            'title' => 'Indoor AC',
            'tagline' => 'Tenang, sejuk, dekat aroma bar espresso.',
            'desc' => 'Ruang ber-AC dengan pencahayaan hangat dan meja kayu lega untuk kerja fokus, baca buku, atau diskusi santai.',
            'facilities' => ['Full AC', 'Wi-Fi Cepat', 'Stopkontak'],
            'image' => asset('images/areas/indoor-ac.jpg'),
        ],
        [
            'key' => 'outdoor',
            'code' => 'OUT-01–03',
            'capacity' => '2–6 Pax / Meja',
            'title' => 'Outdoor Teras',
            'tagline' => 'Teduh di bawah kanopi kayu untuk obrolan sore.',
            'desc' => 'Teras terbuka dikelilingi tanaman tropis yang nyaman untuk nongkrong sore hingga malam bersama teman.',
            'facilities' => ['Kanopi Teduh', 'Area Merokok', 'Suasana Terbuka'],
            'image' => asset('images/areas/outdoor-teras.jpg'),
        ],
        [
            'key' => 'meeting',
            'code' => 'MC-01',
            'capacity' => 'Hingga 10 Pax',
            'title' => 'Meeting Corner',
            'tagline' => 'Sudut rapat tim yang produktif dan rapi.',
            'desc' => 'Meja panjang ergonomis dilengkapi layar presentasi dan papan tulis untuk rapat proyek, evaluasi tim, atau kerja kelompok.',
            'facilities' => ['Layar TV', 'Papan Tulis', 'Hingga 10 Orang'],
            'image' => asset('images/areas/meeting-corner.jpg'),
        ],
        [
            'key' => 'vip',
            'code' => 'MC-02',
            'capacity' => 'Hingga 16 Pax',
            'title' => 'Meeting Corner VIP',
            'tagline' => 'Privat berpartisi kaca untuk workshop & komunitas.',
            'desc' => 'Ruang eksklusif dengan partisi kaca akustik untuk workshop, gathering organisasi, hingga presentasi klien.',
            'facilities' => ['Partisi Kaca Privat', 'Kapasitas 16 Orang', 'Bisa Pre-Order Menu'],
            'image' => asset('images/areas/meeting-corner-vip.jpg'),
        ],
    ];

    $experienceSteps = [
        [
            'num' => '01',
            'badge' => 'AI Barista',
            'title' => 'Temukan racikan sesuai suasana hati',
            'desc' => 'Ceritakan preferensi rasa, anggaran, atau pantangan susu Anda. AI Barista langsung menyaring menu yang stok bahannya tersedia hari ini.',
            'ctaLabel' => 'Coba AI Barista',
            'ctaUrl' => route('customer.menu-ai'),
            'image' => $highlights->firstWhere('slug', 'butterscotch-latte-ice-hot')['url']
                ?? $highlights->first()['url']
                ?? asset('images/areas/indoor-ac.jpg'),
            'captionTitle' => 'Kurasi Instan Berbasis Stok Aktif',
            'captionSub' => 'Bebas bingung pilih menu · Bisa langsung dibawa ke sesi booking',
        ],
        [
            'num' => '02',
            'badge' => 'Tanpa Login · 10 Menit',
            'title' => 'Kunci meja & ruang langsung lewat email',
            'desc' => 'Pilih zona favorit dan jam kedatangan tanpa repot membuat akun. Kode booking serta tautan konfirmasi 10 menit dikirim langsung ke email aktif Anda.',
            'ctaLabel' => 'Booking Tempat Sekarang',
            'ctaUrl' => route('customer.booking'),
            'image' => asset('images/areas/meeting-corner-vip.jpg'),
            'captionTitle' => 'Konfirmasi Cepat via Email Aktif',
            'captionSub' => 'Indoor AC · Outdoor Teras · Meeting Corner · VIP 16 Pax',
        ],
        [
            'num' => '03',
            'badge' => 'Respon 2×24 Jam',
            'title' => 'Ajukan kolaborasi & acara komunitas',
            'desc' => 'Buka peluang sponsorship, mitra pemasok, investor, atau open tenant. Proposal Anda ditinjau langsung oleh Pemilik dengan konfirmasi maksimal 2×24 jam.',
            'ctaLabel' => 'Ajukan Kerja Sama',
            'ctaUrl' => route('customer.partnership'),
            'image' => asset('images/areas/outdoor-teras.jpg'),
            'captionTitle' => 'Kemitraan & Acara di BRISE Jember',
            'captionSub' => 'Sponsorship · Open Tenant · Mitra Pemasok · Investor',
        ],
    ];

    $highlightsJson = $highlights->values()->all();
@endphp

@section('content')
{{-- GLOBAL AMBIENT LAYER: Flowing Cursor-Reactive Curved Silk-Wave Canvas Behind All Light Sections --}}
<canvas id="brise-ambient-silk"
        aria-hidden="true"
        class="pointer-events-none fixed inset-0 w-full h-full z-0 opacity-95"></canvas>

{{-- 1. HERO: Clean Zero-Click Barista Love Latte + Rotating Ring + Coffee Beans --}}
@include('customer.partials.hero-showcase')

{{-- 2. RUANG & SUASANA: Interactive 4-Panel Expanding Architectural Gallery + Scroll Watermark & Beans --}}
<section id="ruang-area" class="relative z-10 scroll-mt-20 border-b border-[#241A15]/10 overflow-x-clip">
    {{-- Giant Scroll-Drifting Editorial Serif Watermark --}}
    <p aria-hidden="true"
       data-scroll-drift="-95"
       class="pointer-events-none select-none hidden md:block absolute top-6 left-1/2 -translate-x-1/2 font-serif italic font-semibold text-[9rem] lg:text-[13rem] leading-none tracking-tight text-[#241A15]/[0.042] whitespace-nowrap will-change-transform">
        SUASANA
    </p>

    {{-- Scroll-Parallax Coffee Beans in Outer Desktop Margins --}}
    <svg aria-hidden="true"
         data-scroll-bean data-bean-y="-44" data-bean-x="14" data-bean-base-rot="-24" data-bean-spin="48"
         viewBox="0 0 64 64"
         class="pointer-events-none hidden xl:block absolute top-20 right-7 w-11 h-11 opacity-75 will-change-transform">
        <g transform="translate(32, 32)">
            <ellipse cx="0" cy="0" rx="16" ry="10.5" fill="#4F2C17" stroke="#241A15" stroke-width="2"/>
            <path d="M-10 0 C-3 -5 3 5 10 0" fill="none" stroke="#C9B294" stroke-width="1.9" stroke-linecap="round"/>
        </g>
    </svg>
    <svg aria-hidden="true"
         data-scroll-bean data-bean-y="48" data-bean-x="-12" data-bean-base-rot="28" data-bean-spin="-44"
         viewBox="0 0 64 64"
         class="pointer-events-none hidden xl:block absolute bottom-14 left-6 w-9 h-9 opacity-65 will-change-transform">
        <g transform="translate(32, 32)">
            <ellipse cx="0" cy="0" rx="15" ry="10" fill="#5E341C" stroke="#241A15" stroke-width="2"/>
            <path d="M-9 0 C-3 4.5 3 -4.5 9 0" fill="none" stroke="#C9B294" stroke-width="1.8" stroke-linecap="round"/>
        </g>
    </svg>

    <div class="relative z-10 max-w-7xl mx-auto px-5 sm:px-8 py-16 sm:py-20 space-y-10"
         x-data="briseSpaceGallery({{ count($areas) }})">
        <div data-brise-reveal class="flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div class="space-y-2 max-w-2xl">
                <p class="font-mono text-xs tracking-[0.16em] uppercase text-burgundy font-semibold">Ruang &amp; Suasana</p>
                <h2 class="font-serif text-3xl sm:text-5xl text-ink leading-[1.08]">
                    Empat zona, <span data-scroll-drift="14" class="inline-block italic text-burgundy will-change-transform">satu kehangatan.</span>
                </h2>
                <p class="text-sm text-muted-mono leading-relaxed">
                    Arahkan kursor atau pilih zona di bawah untuk melihat suasana, kapasitas, dan fasilitas tiap ruangan di BRISE Jember.
                </p>
            </div>
            <a href="{{ route('customer.booking') }}"
               class="group inline-flex items-center gap-2 min-h-11 px-5 rounded-full border border-[#241A15]/20 bg-ivory/95 hover:border-burgundy hover:text-burgundy text-xs font-semibold text-ink transition-colors self-start md:self-auto shrink-0">
                <span>Cek Ketersediaan Jadwal</span>
                <span class="transition-transform group-hover:translate-x-1" aria-hidden="true">&rarr;</span>
            </a>
        </div>

        {{-- Desktop Expanding 4-Panel Accordion Gallery --}}
        <div data-brise-reveal data-reveal-delay="80" class="hidden lg:flex gap-4 h-[470px]">
            @foreach ($areas as $idx => $area)
                <article @mouseenter="select({{ $idx }})"
                         @click="select({{ $idx }})"
                         tabindex="0"
                         @keydown.enter.prevent="select({{ $idx }})"
                         @keydown.space.prevent="select({{ $idx }})"
                         :class="active === {{ $idx }} ? 'flex-[2.6] border-khaki shadow-xl' : 'flex-[0.85] border-[#241A15]/12 cursor-pointer'"
                         class="relative rounded-3xl overflow-hidden border bg-[#241A15] transition-all duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] focus-visible:outline-2 focus-visible:outline-burgundy">
                    <img src="{{ $area['image'] }}"
                         alt="{{ $area['title'] }} BRISE Jember"
                         width="800"
                         height="600"
                         loading="lazy"
                         :class="active === {{ $idx }} ? 'scale-105' : 'scale-100 brightness-80'"
                         class="absolute inset-0 w-full h-full object-cover transition-all duration-700">

                    <div :class="active === {{ $idx }} ? 'from-[#1B130F]/90 via-[#1B130F]/30 to-transparent' : 'from-[#1B130F]/85 via-[#1B130F]/40 to-[#1B130F]/20'"
                         class="absolute inset-0 bg-gradient-to-t transition-opacity duration-500"></div>

                    <div class="absolute top-5 left-5 right-5 flex items-center justify-between gap-2">
                        <span class="px-3 py-1 rounded-full bg-[#FAF7F1]/95 text-ink font-mono text-xs font-semibold">
                            {{ $area['code'] }}
                        </span>
                        <span x-show="active === {{ $idx }}"
                              x-transition.opacity.duration.300ms
                              class="px-3 py-1 rounded-full bg-[#241A15]/80 text-khaki border border-[#C9B294]/30 font-mono text-xs">
                            {{ $area['capacity'] }}
                        </span>
                    </div>

                    <div x-show="active !== {{ $idx }}"
                         x-transition.opacity.duration.200ms
                         class="absolute bottom-6 left-5 right-5 text-[#F6F1E7]">
                        <p class="font-mono text-[11px] uppercase tracking-[0.14em] text-khaki">{{ $area['capacity'] }}</p>
                        <h3 class="font-serif text-2xl font-semibold leading-tight mt-1">{{ $area['title'] }}</h3>
                    </div>

                    <div x-show="active === {{ $idx }}"
                         x-transition:enter="transition ease-out duration-300 delay-100"
                         x-transition:enter-start="opacity-0 translate-y-3"
                         x-transition:enter-end="opacity-100 translate-y-0"
                         class="absolute bottom-6 left-6 right-6 text-[#F6F1E7] space-y-3.5">
                        <div>
                            <p class="font-serif italic text-base text-khaki">{{ $area['tagline'] }}</p>
                            <h3 class="font-serif text-3xl font-semibold leading-tight">{{ $area['title'] }}</h3>
                            <p class="text-xs sm:text-sm text-[#F6F1E7]/85 mt-1.5 max-w-md leading-relaxed">
                                {{ $area['desc'] }}
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($area['facilities'] as $fac)
                                    <span class="px-2.5 py-1 rounded-full bg-[#F6F1E7]/15 backdrop-blur-xs border border-[#F6F1E7]/20 text-xs text-[#F6F1E7]">
                                        {{ $fac }}
                                    </span>
                                @endforeach
                            </div>

                            @php
                                $bookingQuery = match ($area['key']) {
                                    'indoor' => ['area' => 'indoor'],
                                    'outdoor' => ['area' => 'outdoor'],
                                    'meeting' => ['area' => 'meeting_corner'],
                                    'vip' => ['area' => 'meeting_corner', 'vip' => 1],
                                    default => [],
                                };
                            @endphp
                            <a href="{{ route('customer.booking', $bookingQuery) }}"
                               @click.stop
                               class="inline-flex items-center gap-1.5 min-h-11 px-5 rounded-full bg-[#F6F1E7] hover:bg-khaki text-[#241A15] text-xs font-bold transition-colors shrink-0">
                                <span>Booking Zona Ini</span>
                                <span aria-hidden="true">&rarr;</span>
                            </a>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>

        {{-- Mobile / Tablet Horizontal Snap Carousel --}}
        <div class="lg:hidden flex gap-4 overflow-x-auto snap-x snap-mandatory no-scrollbar pb-2 -mx-5 px-5 sm:-mx-8 sm:px-8">
            @foreach ($areas as $area)
                <article class="snap-center shrink-0 w-[85vw] sm:w-[360px] rounded-3xl overflow-hidden bg-ivory border border-[#241A15]/12 shadow-sm flex flex-col">
                    <div class="relative aspect-[4/3] overflow-hidden bg-[#241A15]">
                        <img src="{{ $area['image'] }}"
                             alt="{{ $area['title'] }}"
                             width="640"
                             height="480"
                             loading="lazy"
                             class="w-full h-full object-cover">
                        <div class="absolute inset-0 bg-gradient-to-t from-[#1B130F]/65 via-transparent to-transparent"></div>
                        <span class="absolute top-3.5 left-3.5 px-2.5 py-1 rounded-full bg-[#FAF7F1]/95 text-ink font-mono text-xs font-semibold">
                            {{ $area['code'] }}
                        </span>
                        <span class="absolute bottom-3.5 left-3.5 text-xs font-mono text-khaki">
                            {{ $area['capacity'] }}
                        </span>
                    </div>
                    <div class="p-5 flex-1 flex flex-col justify-between gap-4">
                        <div class="space-y-1.5">
                            <h3 class="font-serif text-2xl font-semibold text-ink">{{ $area['title'] }}</h3>
                            <p class="text-xs text-muted-mono leading-relaxed">{{ $area['desc'] }}</p>
                            <div class="flex flex-wrap gap-1.5 pt-2">
                                @foreach ($area['facilities'] as $fac)
                                    <span class="px-2.5 py-0.5 rounded-full bg-sand text-ink text-xs font-medium">{{ $fac }}</span>
                                @endforeach
                            </div>
                        </div>
                        @php
                            $mobileBookingQuery = match ($area['key']) {
                                'indoor' => ['area' => 'indoor'],
                                'outdoor' => ['area' => 'outdoor'],
                                'meeting' => ['area' => 'meeting_corner'],
                                'vip' => ['area' => 'meeting_corner', 'vip' => 1],
                                default => [],
                            };
                        @endphp
                        <a href="{{ route('customer.booking', $mobileBookingQuery) }}"
                           class="inline-flex items-center justify-center gap-1.5 min-h-11 px-4 rounded-xl bg-[#241A15] text-[#FAF7F1] hover:bg-burgundy text-xs font-semibold transition-colors">
                            <span>Booking Zona Ini</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</section>

{{-- 4. KURASI MENU PILIHAN: Unified Editorial Catalog + Scroll Watermark & Coffee Beans --}}
<section id="menu-pilihan"
         class="relative z-10 scroll-mt-20 border-b border-[#241A15]/10 overflow-x-clip"
         x-data="{
             items: @js($highlightsJson),
             activeCategory: 'all',
             expanded: false,
             showCatalog: false,
             priceQuery: '',
             lightbox: null,
             get filtered() {
                 if (this.activeCategory === 'all') return this.items;
                 return this.items.filter(item => item.category_slug === this.activeCategory);
             },
             get visible() {
                 return this.expanded ? this.filtered : this.filtered.slice(0, 7);
             },
             selectCategory(slug) {
                 this.activeCategory = slug;
                 this.expanded = false;
             }
         }"
         @keydown.escape.window="lightbox = null">

    {{-- Giant Scroll-Drifting Editorial Serif Watermark (Opposite Direction) --}}
    <p aria-hidden="true"
       data-scroll-drift="95"
       class="pointer-events-none select-none hidden md:block absolute top-8 left-1/2 -translate-x-1/2 font-serif italic font-semibold text-[9rem] lg:text-[13rem] leading-none tracking-tight text-[#6B1D23]/[0.042] whitespace-nowrap will-change-transform">
        KURASI
    </p>

    {{-- Scroll-Parallax Coffee Beans in Outer Desktop Margins --}}
    <svg aria-hidden="true"
         data-scroll-bean data-bean-y="52" data-bean-x="16" data-bean-base-rot="18" data-bean-spin="-50"
         viewBox="0 0 64 64"
         class="pointer-events-none hidden xl:block absolute top-32 left-6 w-11 h-11 opacity-70 will-change-transform">
        <g transform="translate(32, 32)">
            <ellipse cx="0" cy="0" rx="16" ry="11" fill="#3B2112" stroke="#241A15" stroke-width="2"/>
            <path d="M-10 0 C-3 -5 3 5 10 0" fill="none" stroke="#C9B294" stroke-width="1.9" stroke-linecap="round"/>
        </g>
    </svg>
    <svg aria-hidden="true"
         data-scroll-bean data-bean-y="-42" data-bean-x="-14" data-bean-base-rot="-32" data-bean-spin="56"
         viewBox="0 0 76 76"
         class="pointer-events-none hidden xl:block absolute bottom-24 right-6 w-13 h-13 opacity-70 will-change-transform">
        <g transform="translate(26, 28) rotate(-18)">
            <ellipse cx="0" cy="0" rx="12.5" ry="8.5" fill="#5E341C" stroke="#241A15" stroke-width="1.8"/>
            <path d="M-8 0 C-2 -4 2 4 8 0" fill="none" stroke="#C9B294" stroke-width="1.5" stroke-linecap="round"/>
        </g>
        <g transform="translate(50, 50) rotate(26)">
            <ellipse cx="0" cy="0" rx="10" ry="7" fill="#4F2C17" stroke="#241A15" stroke-width="1.8"/>
            <path d="M-6 0 C-2 3 2 -3 6 0" fill="none" stroke="#C9B294" stroke-width="1.4" stroke-linecap="round"/>
        </g>
    </svg>

    <div class="relative z-10 max-w-7xl mx-auto px-5 sm:px-8 py-16 sm:py-20 space-y-8">
        <div data-brise-reveal class="flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div class="space-y-2 max-w-2xl">
                <p class="font-mono text-xs tracking-[0.16em] uppercase text-burgundy font-semibold">Kurasi Menu BRISE</p>
                <h2 class="font-serif text-3xl sm:text-5xl text-ink leading-[1.08]">
                    Favorit <span data-scroll-drift="-14" class="inline-block italic text-burgundy will-change-transform">meja hari ini.</span>
                </h2>
                <p class="text-sm text-muted-mono leading-relaxed">
                    Klik kartu menu untuk melihat detail rasa, atau langsung tanyakan pasangan terbaiknya ke AI Barista.
                </p>
            </div>
            <a href="{{ route('customer.menu-ai') }}"
               class="inline-flex items-center justify-center gap-2 min-h-11 px-5 rounded-full bg-burgundy text-[#FAF7F1] hover:bg-burgundy-dark text-xs font-semibold transition-colors self-start md:self-auto shrink-0">
                <span>Minta Rekomendasi AI Barista</span>
                <span aria-hidden="true">&rarr;</span>
            </a>
        </div>

        @if ($highlights->isEmpty())
            <div class="bg-[#FAF7F1] border border-[#241A15]/10 rounded-2xl p-8 text-center space-y-2">
                <p class="text-sm font-semibold text-ink">Foto katalog menu sedang diperbarui.</p>
                <p class="text-xs text-muted-mono">Buka daftar harga lengkap di bawah atau tanya langsung kepada AI Barista BRISE.</p>
            </div>
        @else
            <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-1" role="tablist" aria-label="Filter kategori menu">
                <button type="button"
                        role="tab"
                        :aria-selected="activeCategory === 'all'"
                        @click="selectCategory('all')"
                        :class="activeCategory === 'all' ? 'bg-burgundy text-[#FAF7F1] border-burgundy shadow-xs' : 'bg-ivory/95 text-ink border-[#241A15]/14 hover:border-burgundy/50'"
                        class="shrink-0 min-h-11 px-4 rounded-full border text-xs font-semibold tracking-wide transition-colors">
                    Semua ({{ $highlights->count() }})
                </button>
                @foreach ($highlightCategories as $cat)
                    <button type="button"
                            role="tab"
                            :aria-selected="activeCategory === @js($cat['slug'])"
                            @click="selectCategory(@js($cat['slug']))"
                            :class="activeCategory === @js($cat['slug']) ? 'bg-burgundy text-[#FAF7F1] border-burgundy shadow-xs' : 'bg-ivory/95 text-ink border-[#241A15]/14 hover:border-burgundy/50'"
                            class="shrink-0 min-h-11 px-4 rounded-full border text-xs font-semibold tracking-wide transition-colors">
                        {{ $cat['label'] }}
                    </button>
                @endforeach
            </div>

            <div data-brise-reveal class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
                <template x-for="(item, idx) in visible" :key="item.slug">
                    <article :class="(idx === 0 && activeCategory === 'all') ? 'col-span-2 lg:row-span-1' : ''"
                             class="group rounded-2xl overflow-hidden bg-ivory/95 border border-[#241A15]/10 shadow-xs hover:shadow-md hover:border-khaki transition-all duration-300 flex flex-col">
                        <button type="button"
                                @click="lightbox = item"
                                :aria-label="'Lihat detail menu ' + item.name"
                                :class="(idx === 0 && activeCategory === 'all') ? 'aspect-[16/10] sm:aspect-[16/9]' : 'aspect-square'"
                                class="relative w-full overflow-hidden bg-sand/50 block text-left">
                            <img :src="item.url"
                                 :alt="item.name"
                                 width="480"
                                 height="480"
                                 loading="lazy"
                                 class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                            <div class="absolute inset-0 bg-gradient-to-t from-[#1B130F]/45 via-transparent to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
                            <span class="absolute top-3 left-3 px-2.5 py-0.5 rounded-full bg-[#FAF7F1]/95 text-xs font-mono text-ink shadow-2xs"
                                  x-text="item.category"></span>
                            <template x-if="idx === 0 && activeCategory === 'all'">
                                <span class="absolute top-3 right-3 px-2.5 py-0.5 rounded-full bg-burgundy text-[#FAF7F1] text-xs font-semibold">
                                    Signature Pilihan
                                </span>
                            </template>
                        </button>
                        <div class="p-4 flex flex-col justify-between flex-1 gap-2">
                            <div class="space-y-1">
                                <div class="flex items-start justify-between gap-2">
                                    <h3 class="font-serif text-lg sm:text-xl font-semibold text-ink leading-snug line-clamp-2" x-text="item.name"></h3>
                                    <p class="font-mono text-xs sm:text-sm font-bold text-burgundy tabular-nums shrink-0 pt-0.5" x-text="item.price"></p>
                                </div>
                                <p x-show="item.description && (idx === 0 && activeCategory === 'all')"
                                   class="text-xs text-muted-mono line-clamp-2 leading-relaxed"
                                   x-text="item.description"></p>
                            </div>

                            <div class="flex items-center justify-between gap-2 pt-1">
                                <div class="flex flex-wrap gap-1">
                                    <template x-for="tag in (item.taste_tags || []).slice(0, 2)" :key="tag">
                                        <span class="px-2 py-0.5 rounded-md bg-[#FAF7F1] border border-[#241A15]/10 text-[11px] text-muted-mono capitalize"
                                              x-text="String(tag).replaceAll('_', ' ')"></span>
                                    </template>
                                </div>
                                <button type="button"
                                        @click="lightbox = item"
                                        class="text-xs font-semibold text-burgundy hover:underline shrink-0">
                                    Detail
                                </button>
                            </div>
                        </div>
                    </article>
                </template>
            </div>
        @endif

        <div class="flex flex-wrap items-center justify-center gap-3 pt-2">
            <template x-if="filtered.length > 7">
                <button type="button"
                        @click="expanded = !expanded"
                        class="min-h-11 inline-flex items-center gap-2 px-5 rounded-full border border-[#241A15]/25 bg-ivory/95 text-ink hover:border-burgundy hover:text-burgundy text-xs font-semibold tracking-wide transition-colors">
                    <span x-text="expanded ? 'Tampilkan Lebih Ringkas' : 'Lihat Semua Foto (' + filtered.length + ')'"></span>
                </button>
            </template>

            <button type="button"
                    @click="showCatalog = !showCatalog"
                    :aria-expanded="showCatalog"
                    class="min-h-11 inline-flex items-center gap-2 px-5 rounded-full border border-[#241A15]/18 bg-ivory/95 text-ink hover:border-burgundy text-xs font-semibold tracking-wide transition-colors">
                <span x-text="showCatalog ? 'Tutup Daftar Harga' : 'Lihat Daftar Harga Lengkap'"></span>
            </button>
        </div>

        <div x-show="showCatalog" x-cloak x-transition class="pt-6 border-t border-[#241A15]/10 space-y-5">
            <div class="max-w-md mx-auto">
                <label for="catalog-search" class="sr-only">Cari nama menu di daftar harga</label>
                <input id="catalog-search"
                       type="search"
                       x-model="priceQuery"
                       placeholder="Cari nama kopi, teh, atau camilan..."
                       class="w-full min-h-11 rounded-full border border-[#241A15]/18 bg-ivory px-4 text-sm text-ink placeholder:text-muted-mono/70">
            </div>

            @php
                $allCatalogNames = collect($catalog)
                    ->flatMap(fn (array $g) => collect($g['items'])->map(fn (array $e): string => mb_strtolower($e['name'])))
                    ->values()
                    ->all();
            @endphp
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5">
                @foreach ($catalog as $group)
                    @php
                        $groupNames = collect($group['items'])
                            ->map(fn (array $e): string => mb_strtolower($e['name']))
                            ->values()
                            ->all();
                    @endphp
                    <div x-show="!priceQuery.trim() || @js($groupNames).some(n => n.includes(priceQuery.trim().toLowerCase()))"
                         class="bg-ivory/95 rounded-2xl p-5 border border-[#241A15]/10 space-y-3">
                        <h3 class="font-serif text-lg font-semibold text-ink border-b border-[#241A15]/10 pb-2">
                            {{ $group['category'] }}
                        </h3>
                        <ul class="space-y-1.5">
                            @foreach ($group['items'] as $entry)
                                <li x-show="!priceQuery.trim() || @js(mb_strtolower($entry['name'])).includes(priceQuery.trim().toLowerCase())"
                                    class="flex items-baseline justify-between gap-2 text-xs">
                                    <span class="text-ink/85 leading-snug">{{ $entry['name'] }}</span>
                                    <span class="font-mono text-burgundy font-medium shrink-0 tabular-nums">{{ $entry['price'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
            <p x-show="priceQuery.trim() && !@js($allCatalogNames).some(n => n.includes(priceQuery.trim().toLowerCase()))"
               x-cloak
               class="text-center text-xs text-muted-mono py-4">
                Menu dengan kata kunci "<span class="font-semibold text-ink" x-text="priceQuery.trim()"></span>" tidak ditemukan pada daftar harga.
            </p>
        </div>
    </div>

    {{-- Upgraded Lightbox Modal --}}
    <div x-show="lightbox !== null"
         x-cloak
         x-transition.opacity
         @click.self="lightbox = null"
         role="dialog"
         aria-modal="true"
         aria-label="Detail menu pilihan"
         class="fixed inset-0 z-50 bg-[#1B130F]/75 backdrop-blur-xs p-4 sm:p-8 flex items-center justify-center">
        <div x-show="lightbox !== null"
             x-transition
             class="relative max-w-lg w-full bg-ivory rounded-3xl overflow-hidden shadow-2xl border border-[#241A15]/15">
            <button type="button"
                    @click="lightbox = null"
                    aria-label="Tutup detail menu"
                    class="absolute top-3.5 right-3.5 z-10 min-h-11 min-w-11 rounded-full bg-[#1B130F]/80 text-[#FAF7F1] hover:bg-burgundy flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/>
                </svg>
            </button>
            <div class="aspect-[4/3] bg-sand/50 overflow-hidden">
                <template x-if="lightbox && lightbox.url">
                    <img :src="lightbox.url" :alt="lightbox.name" class="w-full h-full object-cover">
                </template>
            </div>
            <div class="p-6 space-y-4">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="font-mono text-xs tracking-[0.12em] uppercase text-burgundy font-semibold" x-text="lightbox?.category"></p>
                        <h3 class="font-serif text-2xl sm:text-3xl font-semibold text-ink leading-tight mt-0.5" x-text="lightbox?.name"></h3>
                    </div>
                    <p class="font-mono text-base font-bold text-burgundy shrink-0 tabular-nums" x-text="lightbox?.price"></p>
                </div>

                <p x-show="lightbox?.description" class="text-sm text-muted-mono leading-relaxed" x-text="lightbox?.description"></p>

                <div class="flex flex-wrap gap-1.5" x-show="(lightbox?.taste_tags || []).length > 0">
                    <template x-for="tag in (lightbox?.taste_tags || [])" :key="tag">
                        <span class="px-2.5 py-1 rounded-full bg-sand text-ink text-xs font-medium capitalize"
                              x-text="String(tag).replaceAll('_', ' ')"></span>
                    </template>
                </div>

                <div class="flex flex-col sm:flex-row gap-2.5 pt-2 border-t border-[#241A15]/10">
                    <a :href="'{{ route('customer.menu-ai') }}?q=' + encodeURIComponent('Ceritakan tentang ' + (lightbox?.name || '') + ' dan pasangan camilannya')"
                       class="flex-1 min-h-11 inline-flex items-center justify-center px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold transition-colors">
                        Tanya AI Barista
                    </a>
                    <a :href="'{{ route('customer.booking') }}?menus=' + encodeURIComponent(lightbox?.sku || '')"
                       class="flex-1 min-h-11 inline-flex items-center justify-center px-4 rounded-xl border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-ink text-xs font-semibold transition-colors">
                        Sertakan di Booking
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- 5. CARA NIKMATI BRISE: Editorial 3-Step Interactive Experience + Scroll Watermark & Beans --}}
<section class="relative z-10 border-b border-[#241A15]/10 overflow-x-clip">
    <p aria-hidden="true"
       data-scroll-drift="-85"
       class="pointer-events-none select-none hidden md:block absolute top-4 left-1/2 -translate-x-1/2 font-serif italic font-semibold text-[9rem] lg:text-[12.5rem] leading-none tracking-tight text-[#241A15]/[0.04] whitespace-nowrap will-change-transform">
        RITUAL
    </p>

    <svg aria-hidden="true"
         data-scroll-bean data-bean-y="-40" data-bean-x="-12" data-bean-base-rot="22" data-bean-spin="46"
         viewBox="0 0 64 64"
         class="pointer-events-none hidden xl:block absolute top-24 right-7 w-10 h-10 opacity-70 will-change-transform">
        <g transform="translate(32, 32)">
            <ellipse cx="0" cy="0" rx="15" ry="10" fill="#4F2C17" stroke="#241A15" stroke-width="2"/>
            <path d="M-9 0 C-3 -4.5 3 4.5 9 0" fill="none" stroke="#C9B294" stroke-width="1.8" stroke-linecap="round"/>
        </g>
    </svg>
    <svg aria-hidden="true"
         data-scroll-bean data-bean-y="44" data-bean-x="14" data-bean-base-rot="-28" data-bean-spin="-48"
         viewBox="0 0 64 64"
         class="pointer-events-none hidden xl:block absolute bottom-16 left-6 w-11 h-11 opacity-65 will-change-transform">
        <g transform="translate(32, 32)">
            <ellipse cx="0" cy="0" rx="16" ry="11" fill="#5E341C" stroke="#241A15" stroke-width="2"/>
            <path d="M-10 0 C-3 5 3 -5 10 0" fill="none" stroke="#C9B294" stroke-width="1.8" stroke-linecap="round"/>
        </g>
    </svg>

    <div class="relative z-10 max-w-7xl mx-auto px-5 sm:px-8 py-16 sm:py-20"
         x-data="{ activeStep: 0 }">
        <div data-brise-reveal class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-stretch">
            <div class="lg:col-span-7 bg-burgundy-tile text-[#F6F1E7] rounded-3xl p-6 sm:p-9 border border-[#241A15]/12 flex flex-col justify-between gap-6">
                <div class="space-y-2">
                    <p class="font-mono text-xs tracking-[0.16em] uppercase text-khaki">Pengalaman Tanpa Repot</p>
                    <h2 class="font-serif text-3xl sm:text-4xl leading-tight">
                        Dari pilihan kopi hingga <span class="italic text-khaki">meja siap pakai.</span>
                    </h2>
                </div>

                <div class="divide-y divide-[#F6F1E7]/15">
                    @foreach ($experienceSteps as $sIdx => $step)
                        <div @click="activeStep = {{ $sIdx }}"
                             @mouseenter="activeStep = {{ $sIdx }}"
                             role="button"
                             tabindex="0"
                             @keydown.enter.prevent="activeStep = {{ $sIdx }}"
                             :class="activeStep === {{ $sIdx }} ? 'bg-[#1B130F]/35 -mx-3 px-3 rounded-2xl border-transparent' : 'opacity-80 hover:opacity-100'"
                             class="py-4 transition-all duration-200 cursor-pointer">
                            <div class="flex items-start gap-4">
                                <span class="font-serif text-3xl font-semibold leading-none shrink-0 transition-colors"
                                      :class="activeStep === {{ $sIdx }} ? 'text-khaki' : 'text-[#F6F1E7]/45'">
                                    {{ $step['num'] }}
                                </span>
                                <div class="space-y-1.5 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="font-semibold text-base text-[#F6F1E7]">{{ $step['title'] }}</h3>
                                        <span class="px-2.5 py-0.5 rounded-full bg-[#F6F1E7]/15 font-mono text-[11px] text-khaki">
                                            {{ $step['badge'] }}
                                        </span>
                                    </div>
                                    <p class="text-xs sm:text-sm text-[#F6F1E7]/85 leading-relaxed">
                                        {{ $step['desc'] }}
                                    </p>
                                    <div x-show="activeStep === {{ $sIdx }}" class="pt-1.5">
                                        <a href="{{ $step['ctaUrl'] }}"
                                           @click.stop
                                           class="inline-flex items-center gap-1.5 text-xs font-bold text-khaki hover:text-[#F6F1E7] transition-colors">
                                            <span>{{ $step['ctaLabel'] }}</span>
                                            <span aria-hidden="true">&rarr;</span>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="lg:col-span-5 relative min-h-[320px] sm:min-h-[420px] rounded-3xl overflow-hidden bg-[#241A15] border border-[#241A15]/12 shadow-lg">
                @foreach ($experienceSteps as $sIdx => $step)
                    <div x-show="activeStep === {{ $sIdx }}"
                         x-transition:enter="transition ease-out duration-400"
                         x-transition:enter-start="opacity-0 scale-105"
                         x-transition:enter-end="opacity-100 scale-100"
                         x-transition:leave="transition ease-in duration-200"
                         x-transition:leave-start="opacity-100"
                         x-transition:leave-end="opacity-0"
                         class="absolute inset-0">
                        <img src="{{ $step['image'] }}"
                             alt="{{ $step['captionTitle'] }}"
                             width="640"
                             height="720"
                             loading="lazy"
                             class="w-full h-full object-cover">
                        <div class="absolute inset-0 bg-gradient-to-t from-[#1B130F]/90 via-[#1B130F]/25 to-transparent"></div>
                        <div class="absolute bottom-6 left-6 right-6 text-[#F6F1E7] space-y-1.5">
                            <span class="inline-block px-3 py-1 rounded-full bg-burgundy text-[#FAF7F1] font-mono text-xs font-semibold">
                                Langkah {{ $step['num'] }}
                            </span>
                            <p class="font-serif text-2xl font-semibold leading-tight">{{ $step['captionTitle'] }}</p>
                            <p class="text-xs text-[#F6F1E7]/80">{{ $step['captionSub'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</section>

{{-- 6. DUAL EDITORIAL SPLIT 50/50 CTA BANNER (Solid Dark Layer Above Ambient Canvas) --}}
<section class="relative z-10 grid grid-cols-1 md:grid-cols-2 bg-[#1B130F]">
    <a href="{{ route('customer.booking') }}"
       class="group relative min-h-[290px] sm:min-h-[340px] overflow-hidden flex items-center justify-center p-8 sm:p-12 text-center">
        <img src="{{ asset('images/areas/meeting-corner.jpg') }}"
             alt="Booking Ruangan BRISE Coffee & Eatery"
             width="800"
             height="520"
             loading="lazy"
             class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-700">
        <div class="absolute inset-0 bg-[#1B130F]/72 group-hover:bg-burgundy/82 transition-colors duration-300"></div>
        <div class="relative z-10 space-y-3 text-[#F6F1E7] max-w-md">
            <p class="font-mono text-xs tracking-[0.18em] uppercase text-khaki">Booking Ruangan</p>
            <h2 class="font-serif text-3xl sm:text-4xl leading-tight">Kunci Meja &amp; Ruangan Favorit</h2>
            <p class="text-xs sm:text-sm text-[#F6F1E7]/85">Pilih area, jam kedatangan, dan menu pendamping dalam hitungan menit.</p>
            <div class="pt-2">
                <span class="inline-flex items-center gap-2 min-h-11 px-6 rounded-full bg-[#F6F1E7] text-[#241A15] group-hover:bg-khaki text-xs font-bold transition-colors">
                    <span>Booking Sekarang</span>
                    <span class="transition-transform duration-200 group-hover:translate-x-1" aria-hidden="true">&rarr;</span>
                </span>
            </div>
        </div>
    </a>

    <a href="{{ route('customer.partnership') }}"
       class="group relative min-h-[290px] sm:min-h-[340px] overflow-hidden flex items-center justify-center p-8 sm:p-12 text-center border-t md:border-t-0 md:border-l border-[#F6F1E7]/15">
        <img src="{{ asset('images/areas/outdoor-teras.jpg') }}"
             alt="Kerja Sama Bisnis BRISE Coffee & Eatery"
             width="800"
             height="520"
             loading="lazy"
             class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-700">
        <div class="absolute inset-0 bg-[#1B130F]/75 group-hover:bg-burgundy-dark/85 transition-colors duration-300"></div>
        <div class="relative z-10 space-y-3 text-[#F6F1E7] max-w-md">
            <p class="font-mono text-xs tracking-[0.18em] uppercase text-khaki">Kemitraan Bisnis</p>
            <h2 class="font-serif text-3xl sm:text-4xl leading-tight">Pengajuan Kerja Sama Bisnis</h2>
            <p class="text-xs sm:text-sm text-[#F6F1E7]/85">Sponsorship, Mitra Pemasok, Investor, dan Open Tenant di BRISE Jember.</p>
            <div class="pt-2">
                <span class="inline-flex items-center gap-2 min-h-11 px-6 rounded-full border border-[#F6F1E7]/45 bg-[#1B130F]/35 text-[#F6F1E7] group-hover:bg-[#F6F1E7] group-hover:text-[#241A15] text-xs font-bold transition-colors">
                    <span>Ajukan Proposal</span>
                    <span class="transition-transform duration-200 group-hover:translate-x-1" aria-hidden="true">&rarr;</span>
                </span>
            </div>
        </div>
    </a>
</section>
@endsection
