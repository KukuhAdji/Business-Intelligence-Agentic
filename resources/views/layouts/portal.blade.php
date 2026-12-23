<!DOCTYPE html>
<html lang="id" class="h-full scroll-smooth @hasSection('editorial') bg-parchment @else bg-cream-50 @endif">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Portal Publik') — BRISE Coffee Shop Jember</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400;1,500;1,600&family=JetBrains+Mono:wght@400;500&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
@hasSection('editorial')
<body class="min-h-full flex flex-col font-sans bg-brise-cream text-ink antialiased selection:bg-burgundy/15 selection:text-ink">
    {{-- BRISE. Minimal 1-Row Navbar --}}
    <header x-data="{ open: false }" class="sticky top-0 z-30 bg-[#F6F1E7]/90 backdrop-blur-md border-b border-[#241A15]/10">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 h-16 flex items-center justify-between gap-4">
            <a href="{{ route('portal.index') }}" class="flex items-center gap-2.5 shrink-0 group">
                <span class="font-sans text-xl sm:text-2xl font-extrabold tracking-tight text-ink leading-none">
                    BRISE<span class="text-burgundy">.</span>
                </span>
                <span class="hidden sm:inline-block font-mono text-[10px] tracking-[0.18em] uppercase text-muted-mono border-l border-hairline pl-2.5 leading-none">
                    Coffee &amp; Eatery
                </span>
            </a>

            {{-- Desktop Menu --}}
            <nav class="hidden md:flex items-center gap-7 text-[13px] font-medium tracking-wide text-ink/80">
                <a href="{{ route('portal.index') }}#menu-pilihan" class="hover:text-burgundy transition-colors">Menu</a>
                <a href="{{ route('portal.index') }}#ruang-area" class="hover:text-burgundy transition-colors">Ruang &amp; Area</a>
                <a href="{{ route('portal.reservasi') }}" class="{{ request()->routeIs('portal.reservasi*') ? 'text-burgundy font-semibold' : 'hover:text-burgundy' }} transition-colors">Reservasi</a>
                <a href="{{ route('portal.kemitraan') }}" class="{{ request()->routeIs('portal.kemitraan*') ? 'text-burgundy font-semibold' : 'hover:text-burgundy' }} transition-colors">Kemitraan</a>
            </nav>

            <div class="flex items-center gap-3 shrink-0">
                <a href="{{ route('login') }}"
                   class="inline-flex items-center px-4 py-1.5 rounded-full bg-ink text-brise-surface hover:bg-burgundy text-[12px] font-medium tracking-wide transition-colors">
                    Akses Pengelola
                </a>

                {{-- Mobile Menu Toggle --}}
                <button type="button"
                        @click="open = !open"
                        :aria-expanded="open"
                        aria-label="Buka navigasi"
                        class="md:hidden inline-flex items-center justify-center w-8 h-8 rounded-full border border-hairline text-ink hover:bg-ink/5 transition-colors cursor-pointer">
                    <svg x-show="!open" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" d="M4 7h16M4 17h16"/>
                    </svg>
                    <svg x-show="open" x-cloak class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/>
                    </svg>
                </button>
            </div>
        </div>

        {{-- Mobile Dropdown --}}
        <nav x-show="open"
             x-cloak
             @click.outside="open = false"
             class="md:hidden border-t border-hairline bg-brise-surface px-5 py-4 space-y-3 text-sm text-ink">
            <a href="{{ route('portal.index') }}#menu-pilihan" @click="open = false" class="block py-1 hover:text-burgundy transition-colors">Menu</a>
            <a href="{{ route('portal.index') }}#ruang-area" @click="open = false" class="block py-1 hover:text-burgundy transition-colors">Ruang &amp; Area</a>
            <a href="{{ route('portal.reservasi') }}" class="block py-1 {{ request()->routeIs('portal.reservasi*') ? 'text-burgundy font-semibold' : 'hover:text-burgundy' }} transition-colors">Reservasi</a>
            <a href="{{ route('portal.kemitraan') }}" class="block py-1 {{ request()->routeIs('portal.kemitraan*') ? 'text-burgundy font-semibold' : 'hover:text-burgundy' }} transition-colors">Kemitraan</a>
        </nav>
    </header>

    {{-- Main Content --}}
    <main class="flex-1 bg-brise-canvas">
        @yield('content')
    </main>

    {{-- Minimal 1-Row Footer --}}
    <footer class="bg-burgundy-tile border-t border-[#F6F1E7]/15 text-[#F6F1E7]">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 py-5 flex flex-col sm:flex-row items-center justify-between gap-2 text-[11px] font-mono tracking-wider text-[#F6F1E7]/80">
            <p class="font-sans font-extrabold text-sm tracking-tight text-[#F6F1E7]">BRISE<span class="text-khaki">.</span></p>
            <p class="text-center">Sen&ndash;Kam &amp; Min 08.00&ndash;01.00 &middot; Jum&ndash;Sab 09.00&ndash;02.00</p>
            <p>&copy; {{ now()->year }} BRISE Coffee &amp; Eatery Jember</p>
        </div>
    </footer>

    @stack('scripts')
</body>
@else
<body class="min-h-full flex flex-col font-sans text-stone-800 antialiased">
    {{-- Public Topbar --}}
    <header class="sticky top-0 z-30 bg-white/90 backdrop-blur-md border-b border-stone-200">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
            <a href="{{ route('portal.index') }}" class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-espresso-900 flex items-center justify-center text-amber-300 font-bold text-lg shadow-xs">
                    B
                </div>
                <div>
                    <p class="text-sm font-bold tracking-tight text-espresso-900">BRISE Coffee Shop</p>
                    <p class="text-[11px] text-stone-500">Jl. Kalimantan, Jember • Buka 08.00–22.00 WIB</p>
                </div>
            </a>

            <nav class="flex items-center gap-2 sm:gap-3 text-sm">
                <a href="{{ route('portal.reservasi') }}"
                   class="px-3 py-1.5 rounded-xl font-medium transition {{ request()->routeIs('portal.reservasi*') ? 'bg-espresso-900 text-white' : 'text-stone-700 hover:bg-cream-100' }}">
                    Reservasi Meja
                </a>
                <a href="{{ route('portal.kemitraan') }}"
                   class="px-3 py-1.5 rounded-xl font-medium transition {{ request()->routeIs('portal.kemitraan*') ? 'bg-espresso-900 text-white' : 'text-stone-700 hover:bg-cream-100' }}">
                    Ajuan Kemitraan
                </a>
                <a href="{{ route('login') }}"
                   class="hidden sm:inline-flex px-3 py-1.5 rounded-xl text-xs font-medium text-stone-500 hover:text-espresso-900 hover:bg-stone-100 transition">
                    Masuk Staf
                </a>
            </nav>
        </div>
    </header>

    {{-- Main Content --}}
    <main class="flex-1">
        @yield('content')
    </main>

    {{-- Public Footer --}}
    <footer class="border-t border-stone-200 bg-white py-6 mt-12">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-stone-500">
            <p>© {{ now()->year }} BRISE Coffee Shop Jember — Layanan Reservasi & Kemitraan Komunitas.</p>
            <p>Portal Publik (Akses Tamu & Mitra)</p>
        </div>
    </footer>

    @stack('scripts')
</body>
@endif
</html>
