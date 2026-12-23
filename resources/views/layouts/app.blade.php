<!DOCTYPE html>
<html lang="id" class="h-full bg-parchment">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dasbor BI') — {{ config('app.name', 'BRISE-Agent BI') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;0,700;1,400;1,500&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="h-full font-sans text-ink bg-parchment antialiased selection:bg-burgundy/15 selection:text-ink" x-data="{ sidebarOpen: false }">
<div class="min-h-full flex">
    {{-- Mobile Sidebar Backdrop --}}
    <div
        x-show="sidebarOpen"
        x-cloak
        x-transition.opacity
        @click="sidebarOpen = false"
        class="fixed inset-0 z-40 bg-[#1B130F]/60 backdrop-blur-xs lg:hidden"
    ></div>

    {{-- Sidebar --}}
    <aside
        :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
        class="fixed inset-y-0 left-0 z-50 w-68 bg-[#241A15] text-[#F6F1E7]/90 border-r border-[#F6F1E7]/10 flex flex-col transition-transform duration-200 ease-in-out lg:sticky lg:top-0 lg:h-screen lg:shrink-0"
    >
        {{-- Brand --}}
        <div class="h-16 px-5 flex items-center justify-between border-b border-[#F6F1E7]/10">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 group">
                <div>
                    <p class="font-sans text-xl font-extrabold tracking-tight text-[#F6F1E7] leading-none">
                        BRISE<span class="text-khaki">.</span>
                    </p>
                    <p class="mt-1 font-mono text-[9px] uppercase tracking-[0.18em] text-[#C9B294]/80 leading-none">
                        Agent BI &middot; Jember
                    </p>
                </div>
            </a>
            <button
                type="button"
                @click="sidebarOpen = false"
                class="lg:hidden p-1.5 rounded-lg text-[#F6F1E7]/70 hover:text-[#F6F1E7] hover:bg-[#F6F1E7]/10"
                aria-label="Tutup menu"
            >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- Navigation --}}
        <nav class="flex-1 overflow-y-auto no-scrollbar px-3 py-4 space-y-6 text-sm">
            <div>
                <p class="px-3 mb-2 font-mono text-[10px] font-medium uppercase tracking-[0.16em] text-[#C9B294]/70">
                    Intelijen &amp; Peramalan
                </p>
                <div class="space-y-1">
                    <a href="{{ route('dashboard') }}"
                       class="flex items-center gap-3 px-3 py-2.5 rounded-xl transition {{ request()->routeIs('dashboard') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25 shadow-xs' : 'text-[#F6F1E7]/75 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                        </svg>
                        <span>Dasbor BI</span>
                    </a>

                    <a href="{{ route('forecasts.index') }}"
                       class="flex items-center gap-3 px-3 py-2.5 rounded-xl transition {{ request()->routeIs('forecasts.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25 shadow-xs' : 'text-[#F6F1E7]/75 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/>
                        </svg>
                        <span>Peramalan Stok &amp; Omzet</span>
                    </a>
                </div>
            </div>

            <div>
                <p class="px-3 mb-2 font-mono text-[10px] font-medium uppercase tracking-[0.16em] text-[#C9B294]/70">
                    Master Data &amp; Operasional
                </p>
                <div class="space-y-1">
                    <a href="{{ route('master.menus.index') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('master.menus.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25 shadow-xs' : 'text-[#F6F1E7]/75 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                        </svg>
                        <span>Menu &amp; Resep BOM</span>
                    </a>

                    <a href="{{ route('master.ingredients.index') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('master.ingredients.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25 shadow-xs' : 'text-[#F6F1E7]/75 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                        </svg>
                        <span>Bahan Baku &amp; Mutasi Stok</span>
                    </a>

                    <a href="{{ route('master.suppliers.index') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('master.suppliers.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25 shadow-xs' : 'text-[#F6F1E7]/75 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                        </svg>
                        <span>Pemasok</span>
                    </a>

                    <a href="{{ route('master.sales.index') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('master.sales.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25 shadow-xs' : 'text-[#F6F1E7]/75 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/>
                        </svg>
                        <span>Penjualan Harian</span>
                    </a>

                    <a href="{{ route('master.business-rules.index') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('master.business-rules.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25 shadow-xs' : 'text-[#F6F1E7]/75 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                        </svg>
                        <span>Aturan Bisnis (Guardrail)</span>
                    </a>
                </div>
            </div>

            <div>
                <p class="px-3 mb-2 font-mono text-[10px] font-medium uppercase tracking-[0.16em] text-[#C9B294]/70">
                    Antrean Agen &amp; Audit
                </p>
                <div class="space-y-1">
                    <a href="{{ route('approvals.index') }}"
                       class="flex items-center justify-between gap-2 px-3 py-2.5 rounded-xl transition {{ request()->routeIs('approvals.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25 shadow-xs' : 'text-[#F6F1E7]/75 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                        <span class="flex items-center gap-3">
                            <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span>Pusat Persetujuan</span>
                        </span>
                        <span class="inline-flex items-center justify-center min-w-6 px-2 py-0.5 rounded-full font-mono text-[11px] font-semibold tabular-nums {{ ($pendingProposalsCount ?? 0) > 0 ? 'bg-amber-400 text-[#241A15]' : 'bg-[#F6F1E7]/10 text-[#F6F1E7]/70' }}">
                            {{ $pendingProposalsCount ?? 0 }}
                        </span>
                    </a>

                    <a href="{{ route('partnerships.index') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('partnerships.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25 shadow-xs' : 'text-[#F6F1E7]/75 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        <span>Triase Kemitraan</span>
                    </a>

                    <a href="{{ route('reservations.index') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('reservations.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25 shadow-xs' : 'text-[#F6F1E7]/75 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                        <span>Reservasi &amp; Okupansi</span>
                    </a>

                    <a href="{{ route('audit-logs.index') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('audit-logs.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25 shadow-xs' : 'text-[#F6F1E7]/75 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                        <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <span>Audit Log Permanen</span>
                    </a>

                    <a href="{{ route('portal.index') }}" target="_blank"
                       class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-[#F6F1E7]/70 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7] transition">
                        <span class="flex items-center gap-3">
                            <svg class="w-4.5 h-4.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                            </svg>
                            <span>Portal Publik</span>
                        </span>
                        <span class="font-mono text-[9px] uppercase tracking-wider px-1.5 py-0.5 rounded bg-[#F6F1E7]/10 text-[#C9B294]">Tamu</span>
                    </a>
                </div>
            </div>
        </nav>

        {{-- User Footer --}}
        @auth
            <div class="p-4 border-t border-[#F6F1E7]/10 bg-[#1B130F]">
                <div class="flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-[#F6F1E7] truncate">{{ auth()->user()->name }}</p>
                        <p class="text-[11px] text-[#C9B294]/80">
                            {{ auth()->user()->isOwner() ? 'Owner (Otoritas Tingkat 3)' : 'Store Manager (Tingkat 2)' }}
                        </p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit"
                                class="px-2.5 py-1.5 rounded-lg text-xs font-medium text-[#F6F1E7]/75 hover:text-[#F6F1E7] hover:bg-[#F6F1E7]/10 transition cursor-pointer"
                                title="Keluar">
                            Keluar
                        </button>
                    </form>
                </div>
            </div>
        @endauth
    </aside>

    {{-- Main Content Column --}}
    <div class="flex-1 flex flex-col min-w-0 bg-brise-canvas-soft">
        {{-- Topbar --}}
        <header class="sticky top-0 z-30 h-16 bg-[#F6F1E7]/90 backdrop-blur-md border-b border-[#241A15]/10 px-4 sm:px-6 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <button
                    type="button"
                    @click="sidebarOpen = true"
                    class="lg:hidden p-2 rounded-lg text-ink/70 hover:bg-[#241A15]/5"
                    aria-label="Buka menu"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
                <h1 class="font-serif text-xl sm:text-2xl font-semibold tracking-tight text-ink truncate">
                    @yield('header', 'Dasbor BI')
                </h1>
            </div>

            <div class="flex items-center gap-2 sm:gap-2.5 shrink-0">
                {{-- Pending Approval Badge --}}
                <a href="{{ route('approvals.index') }}"
                   class="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border transition {{ ($pendingProposalsCount ?? 0) > 0 ? 'bg-amber-50 text-amber-800 border-amber-200 hover:bg-amber-100' : 'bg-ivory text-muted-mono border-[#241A15]/12 hover:bg-sand/50' }}"
                   title="Buka Pusat Persetujuan HITL">
                    <span class="w-1.5 h-1.5 rounded-full {{ ($pendingProposalsCount ?? 0) > 0 ? 'bg-amber-500 animate-pulse' : 'bg-stone-400' }}"></span>
                    <span>Antrean Approval:</span>
                    <span class="font-mono font-bold tabular-nums">{{ $pendingProposalsCount ?? 0 }}</span>
                </a>

                {{-- AI Status Indicator --}}
                @php
                    $aiStatus = $aiHealth['status'] ?? 'offline';
                    $aiBadgeClass = match ($aiStatus) {
                        'online' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        'mock' => 'bg-amber-50 text-amber-800 border-amber-200',
                        default => 'bg-rose-50 text-rose-700 border-rose-200',
                    };
                    $aiDotClass = match ($aiStatus) {
                        'online' => 'bg-emerald-500',
                        'mock' => 'bg-amber-500',
                        default => 'bg-rose-500',
                    };
                    $aiLabel = match ($aiStatus) {
                        'online' => 'AI Online',
                        'mock' => 'AI Mock',
                        default => 'AI Offline',
                    };
                @endphp
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border {{ $aiBadgeClass }}"
                      title="{{ $aiHealth['message'] ?? '' }}">
                    <span class="w-2 h-2 rounded-full {{ $aiDotClass }}"></span>
                    <span>{{ $aiLabel }}</span>
                </span>

                {{-- Active Role Pill --}}
                @auth
                    <span class="hidden md:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold {{ auth()->user()->isOwner() ? 'bg-[#241A15] text-[#F6F1E7]' : 'bg-sand text-ink border border-[#241A15]/15' }}">
                        <span>{{ auth()->user()->isOwner() ? 'Owner' : 'Store Manager' }}</span>
                    </span>
                @endauth

                {{-- Quick Demo Switcher (ONLY when APP_DEMO_MODE=true) --}}
                @if(($demoMode ?? false) && auth()->check())
                    <form method="POST" action="{{ route('demo.switch') }}" class="flex items-center">
                        @csrf
                        <input type="hidden" name="role" value="{{ auth()->user()->isOwner() ? 'store_manager' : 'owner' }}">
                        <button type="submit"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold bg-ivory text-ink hover:bg-sand border border-[#241A15]/20 transition cursor-pointer"
                                title="Ganti peran cepat (Mode Demo)">
                            <span>Ganti ke {{ auth()->user()->isOwner() ? 'Manager' : 'Owner' }}</span>
                        </button>
                    </form>
                @endif
            </div>
        </header>

        {{-- Soft Warning Banner when FastAPI AI is Offline --}}
        @if(($aiHealth['status'] ?? 'offline') === 'offline')
            <div class="bg-amber-50/90 border-b border-amber-200 px-4 sm:px-6 py-2.5 text-xs sm:text-sm text-amber-900 flex items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <svg class="w-4.5 h-4.5 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                    <span>
                        <strong>Layanan AI sedang tidak terhubung.</strong>
                        Aplikasi tetap berjalan normal menampilkan data historis dan hasil peramalan terakhir dari database.
                    </span>
                </div>
            </div>
        @endif

        {{-- Flash Messages --}}
        @if(session('success') || session('warning') || session('error') || $errors->any())
            <div class="px-4 sm:px-6 pt-4 space-y-2">
                @if(session('success'))
                    <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800 flex items-center justify-between">
                        <span>{{ session('success') }}</span>
                    </div>
                @endif
                @if(session('warning'))
                    <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-900">
                        {{ session('warning') }}
                    </div>
                @endif
                @if(session('error'))
                    <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">
                        {{ session('error') }}
                    </div>
                @endif
                @if($errors->any())
                    <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">
                        <p class="font-semibold mb-1">Periksa kembali input Anda:</p>
                        <ul class="list-disc list-inside space-y-0.5 text-xs">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        @endif

        {{-- Main Content --}}
        <main class="flex-1 p-4 sm:p-6">
            @yield('content')
        </main>
    </div>
</div>

@stack('scripts')
</body>
</html>
