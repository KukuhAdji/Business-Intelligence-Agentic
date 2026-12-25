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

    <header x-data="{ open: false }"
            @keydown.escape.window="if (open) { open = false; $refs.menuTrigger?.focus(); }"
            class="sticky top-0 z-30 bg-[#F6F1E7]/90 backdrop-blur-md border-b border-[#241A15]/10">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 h-16 flex items-center justify-between gap-4">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5 shrink-0">
                <span class="font-sans text-xl sm:text-2xl font-extrabold tracking-tight text-ink leading-none">
                    BRISE<span class="text-burgundy">.</span>
                </span>
                <span class="hidden sm:inline-block font-mono text-[10px] tracking-[0.16em] uppercase text-muted-mono border-l border-[#241A15]/14 pl-2.5 leading-none">
                    Coffee &amp; Eatery
                </span>
            </a>

            <nav aria-label="Navigasi utama" class="hidden md:flex items-center gap-7 text-[13px] font-medium tracking-wide text-ink/85">
                <a href="{{ route('customer.menu-ai') }}"
                   class="py-2 transition-colors {{ request()->routeIs('customer.menu-ai*') ? 'text-burgundy font-semibold' : 'hover:text-burgundy' }}">
                    Rekomendasi Menu AI
                </a>
                <a href="{{ route('home') }}#menu-pilihan" class="py-2 hover:text-burgundy transition-colors">
                    Katalog &amp; Ruang
                </a>
                <a href="{{ route('customer.booking') }}"
                   class="py-2 transition-colors {{ request()->routeIs('customer.booking*') ? 'text-burgundy font-semibold' : 'hover:text-burgundy' }}">
                    Booking Tempat
                </a>
                <a href="{{ route('customer.partnership') }}"
                   class="py-2 transition-colors {{ request()->routeIs('customer.partnership*') ? 'text-burgundy font-semibold' : 'hover:text-burgundy' }}">
                    Kerja Sama
                </a>
            </nav>

            <div class="flex items-center gap-2.5 shrink-0">
                @auth
                    @php
                        $activeUser = auth()->user();
                        $initials = collect(explode(' ', trim($activeUser->name)))
                            ->filter()
                            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
                            ->take(2)
                            ->implode('');
                    @endphp
                    @if ($activeUser->isInternalStaff())
                        <a href="{{ route($activeUser->homeRouteName()) }}"
                           class="inline-flex items-center gap-2 min-h-11 px-4 rounded-full bg-burgundy text-[#FAF7F1] hover:bg-burgundy-dark text-xs font-semibold transition-colors">
                            <span>Dasbor {{ $activeUser->roleLabel() }}</span>
                        </a>
                    @else
                        <a href="{{ route('customer.activity') }}"
                           class="inline-flex items-center gap-2 min-h-11 px-3.5 rounded-full bg-ivory border border-[#241A15]/15 hover:border-burgundy text-xs font-semibold text-ink transition-colors">
                            <span class="w-6 h-6 rounded-full bg-burgundy text-[#FAF7F1] flex items-center justify-center font-mono text-[10px]">
                                {{ $initials ?: 'U' }}
                            </span>
                            <span class="hidden sm:inline">Aktivitas Saya</span>
                        </a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}" class="hidden sm:block">
                        @csrf
                        <button type="submit"
                                class="min-h-11 px-3.5 rounded-full border border-[#241A15]/15 bg-[#FAF7F1] hover:bg-sand text-xs font-medium text-ink transition-colors">
                            Keluar
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}"
                       class="inline-flex items-center justify-center min-h-11 px-5 rounded-full bg-ink text-[#FAF7F1] hover:bg-burgundy text-xs font-semibold tracking-wide transition-colors">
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
                Rekomendasi Menu AI
            </a>
            <a href="{{ route('home') }}#menu-pilihan" @click="open = false"
               class="flex items-center min-h-11 px-3 rounded-xl hover:bg-sand/60">
                Katalog &amp; Ruang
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
                <a href="{{ route(auth()->user()->homeRouteName()) }}" @click="open = false"
                   class="flex items-center min-h-11 px-3 rounded-xl font-semibold text-burgundy hover:bg-sand/60">
                    {{ auth()->user()->isInternalStaff() ? 'Dasbor '.auth()->user()->roleLabel() : 'Aktivitas Saya' }}
                </a>
                <form method="POST" action="{{ route('logout') }}" class="pt-1">
                    @csrf
                    <button type="submit" class="w-full text-left flex items-center min-h-11 px-3 rounded-xl text-rose-800 hover:bg-rose-50 font-medium">
                        Keluar
                    </button>
                </form>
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

    <footer class="bg-burgundy-tile border-t border-[#F6F1E7]/15 text-[#F6F1E7]">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 py-5 flex flex-col sm:flex-row items-center justify-between gap-2 text-[11px] font-mono tracking-wider text-[#F6F1E7]/85">
            <p class="font-sans font-extrabold text-sm tracking-tight text-[#F6F1E7]">
                BRISE<span class="text-khaki">.</span>
            </p>
            <p class="text-center">Jl. Kalimantan, Jember &middot; Sen-Kam &amp; Min 08.00-01.00 &middot; Jum-Sab 09.00-02.00</p>
            <p>&copy; {{ now()->year }} BRISE Coffee &amp; Eatery Jember</p>
        </div>
    </footer>

    @stack('scripts')
</body>
</html>
