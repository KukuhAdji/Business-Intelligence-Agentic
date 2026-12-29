@php
    $nowWib = now()->timezone(config('app.timezone', 'Asia/Jakarta'));
    $hour = (int) $nowWib->format('G');
    // Post-midnight hours (00:00-02:59) belong to the previous evening's operating shift.
    $effectiveDay = $hour < 3
        ? (int) $nowWib->copy()->subDay()->dayOfWeekIso
        : (int) $nowWib->dayOfWeekIso;
    $isWeekendShift = in_array($effectiveDay, [5, 6], true); // Fri/Sat nights stay open until 02:00
    $openHour = in_array((int) $nowWib->dayOfWeekIso, [5, 6], true) ? 9 : 8;
    $closeHour = $isWeekendShift ? 2 : 1;
    $isOpenNow = ($hour >= $openHour) || ($hour < $closeHour);
    $closeLabel = $isWeekendShift ? '02.00' : '01.00';
@endphp
<!DOCTYPE html>
<html lang="id" class="h-full scroll-smooth bg-parchment">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'BRISE Coffee & Eatery') : BRISE Jember</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;0,700;1,400;1,500;1,600&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="min-h-full flex flex-col font-sans bg-parchment text-ink antialiased selection:bg-burgundy/15 selection:text-ink overflow-x-clip">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:px-4 focus:py-2 focus:rounded-xl focus:bg-burgundy focus:text-[#FAF7F1] focus:text-sm focus:font-semibold">
        Langsung ke konten utama
    </a>

    <header x-data="{ open: false, scrolled: false }"
            x-init="scrolled = window.scrollY > 20; window.addEventListener('scroll', () => { scrolled = window.scrollY > 20; }, { passive: true })"
            @keydown.escape.window="if (open) { open = false; $refs.menuTrigger?.focus(); }"
            :class="scrolled ? 'bg-[#F6F1E7]/94 backdrop-blur-md border-b border-[#241A15]/12 shadow-xs' : 'bg-[#F6F1E7]/78 backdrop-blur-sm border-b border-[#241A15]/8'"
            class="sticky top-0 z-40 transition-all duration-300">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 h-16 flex items-center justify-between gap-4">
            <div class="flex items-center gap-3 shrink-0">
                <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                    <span class="font-sans text-xl sm:text-2xl font-extrabold tracking-tight text-ink leading-none">
                        BRISE<span class="text-burgundy">.</span>
                    </span>
                    <span class="hidden sm:inline-block font-mono text-[11px] tracking-[0.14em] uppercase text-muted-mono border-l border-[#241A15]/15 pl-2.5 leading-none">
                        Coffee &amp; Eatery
                    </span>
                </a>
                <span class="hidden xl:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border border-[#241A15]/10 bg-ivory/80 font-mono text-[11px] text-ink/85">
                    <span class="w-1.5 h-1.5 rounded-full {{ $isOpenNow ? 'bg-[#065F46]' : 'bg-[#92400E]' }}"></span>
                    <span>{{ $isOpenNow ? 'Buka s/d '.$closeLabel : 'Buka '.$openHour.'.00 WIB' }}</span>
                </span>
            </div>

            <nav aria-label="Navigasi utama" class="hidden md:flex items-center gap-7 text-[13px] font-medium tracking-wide text-ink/85">
                <a href="{{ route('customer.menu-ai') }}"
                   class="py-2 transition-colors {{ request()->routeIs('customer.menu-ai*') ? 'text-burgundy font-semibold' : 'hover:text-burgundy' }}">
                    AI Barista
                </a>
                <a href="{{ route('home') }}#ruang-area" class="py-2 hover:text-burgundy transition-colors">
                    Ruang &amp; Suasana
                </a>
                <a href="{{ route('home') }}#menu-pilihan" class="py-2 hover:text-burgundy transition-colors">
                    Katalog Menu
                </a>
                <a href="{{ route('customer.partnership') }}"
                   class="py-2 transition-colors {{ request()->routeIs('customer.partnership*') ? 'text-burgundy font-semibold' : 'hover:text-burgundy' }}">
                    Kerja Sama
                </a>
            </nav>

            <div class="flex items-center gap-2 shrink-0">
                @auth
                    @if (auth()->user()->isInternalStaff())
                        <a href="{{ route(auth()->user()->homeRouteName()) }}"
                           class="inline-flex items-center gap-2 min-h-11 px-4 rounded-full bg-burgundy text-[#FAF7F1] hover:bg-burgundy-dark text-xs font-semibold transition-colors">
                            <span>Dasbor {{ auth()->user()->roleLabel() }}</span>
                        </a>
                        <form method="POST" action="{{ route('logout') }}" class="hidden sm:block">
                            @csrf
                            <button type="submit"
                                    class="min-h-11 px-3.5 rounded-full border border-[#241A15]/15 bg-[#FAF7F1] hover:bg-sand text-xs font-medium text-ink transition-colors">
                                Keluar
                            </button>
                        </form>
                    @else
                        <a href="{{ route('customer.booking') }}"
                           class="hidden sm:inline-flex items-center justify-center min-h-11 px-5 rounded-full bg-burgundy text-[#FAF7F1] hover:bg-burgundy-dark text-xs font-semibold tracking-wide transition-colors shadow-xs">
                            Booking Tempat
                        </a>
                        <a href="{{ route('login') }}"
                           class="inline-flex items-center justify-center min-h-11 px-3.5 rounded-full text-xs font-medium text-muted-mono hover:text-ink hover:bg-sand/70 transition-colors">
                            Masuk
                        </a>
                    @endif
                @else
                    <a href="{{ route('customer.booking') }}"
                       class="hidden sm:inline-flex items-center justify-center min-h-11 px-5 rounded-full bg-burgundy text-[#FAF7F1] hover:bg-burgundy-dark text-xs font-semibold tracking-wide transition-colors shadow-xs">
                        Booking Tempat
                    </a>
                    <a href="{{ route('login') }}"
                       class="inline-flex items-center justify-center min-h-11 px-3.5 rounded-full text-xs font-medium text-muted-mono hover:text-ink hover:bg-sand/70 transition-colors">
                        Masuk
                    </a>
                @endauth

                <button type="button"
                        x-ref="menuTrigger"
                        @click="open = !open"
                        :aria-expanded="open"
                        aria-controls="mobile-portal-nav"
                        aria-label="Buka menu navigasi"
                        class="md:hidden inline-flex items-center justify-center gap-1.5 min-h-11 min-w-11 px-3 rounded-full border border-[#241A15]/20 bg-ivory text-ink text-xs font-medium hover:bg-sand transition-colors">
                    <svg x-show="!open" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" d="M4 7h16M4 17h16"/>
                    </svg>
                    <svg x-show="open" x-cloak class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/>
                    </svg>
                    <span>Menu</span>
                </button>
            </div>
        </div>

        <nav id="mobile-portal-nav"
             aria-label="Navigasi mobile"
             x-show="open"
             x-cloak
             @click.outside="open = false"
             class="md:hidden border-t border-[#241A15]/12 bg-[#FAF7F1] px-5 py-4 space-y-1.5 text-sm text-ink shadow-md">
            <a href="{{ route('customer.menu-ai') }}" @click="open = false"
               class="flex items-center min-h-11 px-3 rounded-xl {{ request()->routeIs('customer.menu-ai*') ? 'bg-sand text-burgundy font-semibold' : 'hover:bg-sand/60' }}">
                Rekomendasi AI Barista
            </a>
            <a href="{{ route('home') }}#ruang-area" @click="open = false"
               class="flex items-center min-h-11 px-3 rounded-xl hover:bg-sand/60">
                Ruang &amp; Suasana
            </a>
            <a href="{{ route('home') }}#menu-pilihan" @click="open = false"
               class="flex items-center min-h-11 px-3 rounded-xl hover:bg-sand/60">
                Katalog Menu
            </a>
            <a href="{{ route('customer.booking') }}" @click="open = false"
               class="flex items-center min-h-11 px-3 rounded-xl {{ request()->routeIs('customer.booking*') ? 'bg-sand text-burgundy font-semibold' : 'hover:bg-sand/60' }}">
                Booking Tempat
            </a>
            <a href="{{ route('customer.partnership') }}" @click="open = false"
               class="flex items-center min-h-11 px-3 rounded-xl {{ request()->routeIs('customer.partnership*') ? 'bg-sand text-burgundy font-semibold' : 'hover:bg-sand/60' }}">
                Kerja Sama
            </a>
            @auth
                @if (auth()->user()->isInternalStaff())
                    <a href="{{ route(auth()->user()->homeRouteName()) }}" @click="open = false"
                       class="flex items-center min-h-11 px-3 rounded-xl font-semibold text-burgundy hover:bg-sand/60">
                        Dasbor {{ auth()->user()->roleLabel() }}
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="pt-1">
                        @csrf
                        <button type="submit" class="w-full text-left flex items-center min-h-11 px-3 rounded-xl text-rose-800 hover:bg-rose-50 font-medium">
                            Keluar
                        </button>
                    </form>
                @endif
            @endauth
        </nav>
    </header>

    <main id="main-content" class="flex-1 bg-brise-canvas">
        @if(session('success'))
            <div class="max-w-7xl mx-auto px-5 sm:px-8 pt-5">
                <div class="rounded-xl bg-[#ECFDF5] border border-[#A7F3D0] px-4 py-3 text-sm text-[#065F46]">
                    {{ session('success') }}
                </div>
            </div>
        @endif
        @if(session('error'))
            <div class="max-w-7xl mx-auto px-5 sm:px-8 pt-5">
                <div class="rounded-xl bg-[#FFF1F2] border border-[#FECDD3] px-4 py-3 text-sm text-[#9F1239]">
                    {{ session('error') }}
                </div>
            </div>
        @endif

        @yield('content')
    </main>

    {{-- Rich Editorial Footer --}}
    <footer class="relative z-10 bg-[#1B130F] text-[#F6F1E7] border-t border-[#C9B294]/20">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 py-12 sm:py-14 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-8 lg:gap-10">
            {{-- Brand Story --}}
            <div class="lg:col-span-4 space-y-3">
                <a href="{{ route('home') }}" class="inline-block font-sans text-2xl font-extrabold tracking-tight text-[#F6F1E7]">
                    BRISE<span class="text-khaki">.</span>
                </a>
                <p class="font-serif italic text-lg text-khaki">Breathe, Relax, Enjoy.</p>
                <p class="text-xs text-[#F6F1E7]/75 leading-relaxed max-w-xs">
                    Ruang kopi spesialti, artisan pastry, dan area kolaborasi hangat di jantung Jember, dirancang untuk jeda, fokus, dan cerita baru.
                </p>
            </div>

            {{-- Lokasi & Jam Operasional --}}
            <div class="lg:col-span-3 space-y-3">
                <p class="font-mono text-xs uppercase tracking-[0.14em] text-khaki">Lokasi &amp; Jam Buka</p>
                <div class="text-xs text-[#F6F1E7]/85 space-y-2 leading-relaxed">
                    <p class="font-semibold text-[#F6F1E7]">BRISE Coffee &amp; Eatery</p>
                    <p>Jl. Kalimantan, Sumbersari, Jember, Jawa Timur</p>
                    <div class="pt-1 font-mono text-xs text-[#F6F1E7]/80 space-y-1">
                        <p>Sen–Kam &amp; Min &middot; 08.00–01.00 WIB</p>
                        <p>Jum–Sab &middot; 09.00–02.00 WIB</p>
                    </div>
                </div>
            </div>

            {{-- Navigasi Cepat --}}
            <div class="lg:col-span-2 space-y-3">
                <p class="font-mono text-xs uppercase tracking-[0.14em] text-khaki">Eksplorasi</p>
                <ul class="space-y-2 text-xs text-[#F6F1E7]/80">
                    <li><a href="{{ route('customer.menu-ai') }}" class="hover:text-khaki transition-colors">AI Barista</a></li>
                    <li><a href="{{ route('home') }}#ruang-area" class="hover:text-khaki transition-colors">Ruang &amp; Suasana</a></li>
                    <li><a href="{{ route('home') }}#menu-pilihan" class="hover:text-khaki transition-colors">Katalog Menu</a></li>
                    <li><a href="{{ route('customer.booking') }}" class="hover:text-khaki transition-colors">Booking Tempat</a></li>
                    <li><a href="{{ route('customer.partnership') }}" class="hover:text-khaki transition-colors">Kerja Sama Bisnis</a></li>
                </ul>
            </div>

            {{-- Media Sosial & Akses Staf --}}
            <div class="lg:col-span-3 space-y-3">
                <p class="font-mono text-xs uppercase tracking-[0.14em] text-khaki">Terhubung dengan Kami</p>
                <div class="space-y-2 text-xs text-[#F6F1E7]/85">
                    <p>Instagram: <span class="font-mono text-khaki">@thisisbrise</span></p>
                    <p>TikTok / Social: <span class="font-mono text-khaki">@brise.</span></p>
                </div>
                <div class="pt-3 border-t border-[#F6F1E7]/10">
                    <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 text-xs text-[#F6F1E7]/65 hover:text-khaki transition-colors">
                        <span>Portal Staf Internal (Masuk)</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>
            </div>
        </div>

        <div class="bg-burgundy-tile border-t border-[#F6F1E7]/10">
            <div class="max-w-7xl mx-auto px-5 sm:px-8 py-4 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs font-mono text-[#F6F1E7]/85">
                <p>&copy; {{ now()->year }} BRISE Coffee &amp; Eatery Jember</p>
                <p class="tracking-wider uppercase text-khaki">Breathe &middot; Relax &middot; Enjoy</p>
            </div>
        </div>
    </footer>

    @stack('scripts')
</body>
</html>
