<!DOCTYPE html>
<html lang="id" class="h-full scroll-smooth bg-parchment">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk — {{ config('app.name', 'BRISE-Agent BI') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400;1,500;1,600&family=JetBrains+Mono:wght@400;500&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full flex flex-col font-sans bg-brise-cream text-ink antialiased selection:bg-burgundy/15 selection:text-ink">
    {{-- BRISE. Minimal 1-Row Navbar --}}
    <header class="sticky top-0 z-30 bg-[#F6F1E7]/90 backdrop-blur-md border-b border-[#241A15]/10">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 h-16 flex items-center justify-between gap-4">
            <a href="{{ route('portal.index') }}" class="flex items-center gap-2.5 shrink-0 group">
                <span class="font-sans text-xl sm:text-2xl font-extrabold tracking-tight text-ink leading-none">
                    BRISE<span class="text-burgundy">.</span>
                </span>
                <span class="hidden sm:inline-block font-mono text-[10px] tracking-[0.18em] uppercase text-muted-mono border-l border-hairline pl-2.5 leading-none">
                    Coffee &amp; Eatery
                </span>
            </a>

            <nav class="hidden md:flex items-center gap-7 text-[13px] font-medium tracking-wide text-ink/80">
                <a href="{{ route('portal.index') }}#menu-pilihan" class="hover:text-burgundy transition-colors">Menu</a>
                <a href="{{ route('portal.index') }}#ruang-area" class="hover:text-burgundy transition-colors">Ruang &amp; Area</a>
                <a href="{{ route('portal.reservasi') }}" class="hover:text-burgundy transition-colors">Reservasi</a>
                <a href="{{ route('portal.kemitraan') }}" class="hover:text-burgundy transition-colors">Kemitraan</a>
            </nav>

            <a href="{{ route('portal.index') }}"
               class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full border border-[#241A15]/20 bg-ivory text-ink hover:border-burgundy hover:text-burgundy text-[12px] font-medium tracking-wide transition-colors">
                &larr; Portal Publik
            </a>
        </div>
    </header>

    {{-- Main Content --}}
    <main class="flex-1 bg-brise-canvas flex items-center justify-center px-5 py-12 sm:py-16">
        <div class="w-full max-w-md space-y-6">
            {{-- Brand Header --}}
            <div class="text-center space-y-2">
                <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy">Akses Pengelola</p>
                <h1 class="font-serif text-3xl sm:text-4xl tracking-[-0.02em] text-ink leading-tight">
                    BRISE-Agent <span class="italic text-burgundy">BI.</span>
                </h1>
                <p class="text-sm text-muted-mono">
                    Sistem Intelijen Bisnis &amp; Operasional &mdash; BRISE Coffee Shop Jember
                </p>
            </div>

            {{-- Flash & Error --}}
            @if(session('success'))
                <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">
                    {{ session('success') }}
                </div>
            @endif
            @if(session('error'))
                <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">
                    {{ session('error') }}
                </div>
            @endif

            {{-- Login Card --}}
            <div class="bg-ivory rounded-2xl shadow-xs border border-[#241A15]/10 p-6 sm:p-7 space-y-5">
                <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4">
                    @csrf
                    <div>
                        <label for="email" class="block text-xs font-medium text-ink/85 mb-1.5">Email</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                               placeholder="owner@brise.id"
                               class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/60 focus:border-burgundy focus:ring-2 focus:ring-burgundy/20 outline-none">
                        @error('email')
                            <p class="mt-1 text-xs text-rose-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password" class="block text-xs font-medium text-ink/85 mb-1.5">Kata Sandi</label>
                        <input id="password" name="password" type="password" required
                               placeholder="••••••••"
                               class="w-full rounded-xl bg-white border border-[#241A15]/15 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/60 focus:border-burgundy focus:ring-2 focus:ring-burgundy/20 outline-none">
                        @error('password')
                            <p class="mt-1 text-xs text-rose-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex items-center justify-between text-xs text-muted-mono">
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="remember" class="rounded border-[#241A15]/25 text-burgundy accent-[#6B1D23] focus:ring-burgundy/20">
                            <span>Ingat sesi saya</span>
                        </label>
                    </div>

                    <button type="submit"
                            class="w-full rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#F6F1E7] font-semibold py-2.5 px-4 text-sm transition-colors shadow-xs cursor-pointer">
                        Masuk ke Dasbor
                    </button>
                </form>

                {{-- Quick Demo Switcher (HANYA aktif bila APP_DEMO_MODE=true) --}}
                @if($demoMode)
                    <div class="pt-5 border-t border-[#241A15]/10 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono text-[10px] font-medium uppercase tracking-[0.14em] text-burgundy">Quick Demo Switcher</span>
                            <span class="px-2.5 py-0.5 rounded-full font-mono text-[10px] bg-sand border border-[#241A15]/10 text-ink">Mode Demo Aktif</span>
                        </div>
                        <p class="text-xs text-muted-mono leading-relaxed">
                            Pilih peran di bawah untuk masuk langsung melewati sesi autentikasi &amp; Policy backend:
                        </p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <form method="POST" action="{{ route('demo.switch') }}">
                                @csrf
                                <input type="hidden" name="role" value="owner">
                                <button type="submit"
                                        class="w-full h-full text-left p-3.5 rounded-xl border border-burgundy/25 bg-sand/80 hover:bg-sand hover:border-burgundy/50 transition-colors cursor-pointer">
                                    <p class="text-xs font-bold text-burgundy">Masuk sebagai Owner</p>
                                    <p class="text-[11px] text-ink/75 mt-0.5">Otoritas penuh (Tingkat 1&ndash;3)</p>
                                </button>
                            </form>

                            <form method="POST" action="{{ route('demo.switch') }}">
                                @csrf
                                <input type="hidden" name="role" value="store_manager">
                                <button type="submit"
                                        class="w-full h-full text-left p-3.5 rounded-xl border border-[#241A15]/20 bg-white hover:bg-[#F6F1E7] hover:border-[#241A15]/35 transition-colors cursor-pointer">
                                    <p class="text-xs font-bold text-ink">Masuk sebagai Manager</p>
                                    <p class="text-[11px] text-muted-mono mt-0.5">Operasional &amp; Approval Tingkat 2</p>
                                </button>
                            </form>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </main>

    {{-- Minimal 1-Row Footer --}}
    <footer class="bg-burgundy-tile border-t border-[#F6F1E7]/15 text-[#F6F1E7]">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 py-5 flex flex-col sm:flex-row items-center justify-between gap-2 text-[11px] font-mono tracking-wider text-[#F6F1E7]/80">
            <p class="font-sans font-extrabold text-sm tracking-tight text-[#F6F1E7]">BRISE<span class="text-khaki">.</span></p>
            <p class="text-center">Sen&ndash;Kam &amp; Min 08.00&ndash;01.00 &middot; Jum&ndash;Sab 09.00&ndash;02.00</p>
            <p>&copy; {{ now()->year }} BRISE Coffee &amp; Eatery Jember</p>
        </div>
    </footer>
</body>
</html>
