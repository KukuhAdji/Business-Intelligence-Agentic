<!DOCTYPE html>
<html lang="id" class="h-full bg-parchment">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Ruang Kerja') : {{ config('app.name', 'BRISE-Agent BI') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;0,700;1,400;1,500&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="h-full font-sans text-ink bg-parchment antialiased selection:bg-burgundy/15 selection:text-ink overflow-x-clip"
      x-data="{ sidebarOpen: false, notifOpen: false }"
      @keydown.escape.window="if (sidebarOpen) { sidebarOpen = false; $refs.sidebarTrigger?.focus(); } if (notifOpen) { notifOpen = false; }">
<div class="min-h-full flex">
    {{-- Mobile Sidebar Backdrop --}}
    <div x-show="sidebarOpen"
         x-cloak
         x-transition.opacity
         @click="sidebarOpen = false"
         class="fixed inset-0 z-40 bg-[#1B130F]/65 backdrop-blur-xs lg:hidden"></div>

    {{-- Sidebar (#241A15, 272px desktop) --}}
    <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
           aria-label="Navigasi ruang kerja"
           class="fixed inset-y-0 left-0 z-50 w-[272px] bg-[#241A15] text-[#F6F1E7]/90 border-r border-[#F6F1E7]/10 flex flex-col transition-transform duration-200 ease-in-out lg:sticky lg:top-0 lg:h-screen lg:shrink-0">
        {{-- Brand --}}
        <div class="h-16 px-5 flex items-center justify-between border-b border-[#F6F1E7]/10">
            <a href="{{ route(auth()->user()->homeRouteName()) }}" class="flex items-center gap-2.5">
                <div>
                    <p class="font-sans text-xl font-extrabold tracking-tight text-[#F6F1E7] leading-none">
                        BRISE<span class="text-khaki">.</span>
                    </p>
                    <p class="mt-1 font-mono text-[9px] uppercase tracking-[0.18em] text-[#C9B294]/80 leading-none">
                        Agent BI &middot; Jember
                    </p>
                </div>
            </a>
            <button type="button"
                    @click="sidebarOpen = false; $refs.sidebarTrigger?.focus();"
                    class="lg:hidden min-h-11 min-w-11 inline-flex items-center justify-center rounded-xl text-[#F6F1E7]/80 hover:text-[#F6F1E7] hover:bg-[#F6F1E7]/10"
                    aria-label="Tutup navigasi samping">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- Role-Specific Navigation --}}
        <nav class="flex-1 overflow-y-auto no-scrollbar px-3 py-4 space-y-6 text-sm">
            @if (auth()->user()->isOwner())
                <div>
                    <p class="px-3 mb-2 font-mono text-[10px] font-medium uppercase tracking-[0.16em] text-[#C9B294]/75">
                        Monitoring Eksekutif
                    </p>
                    <div class="space-y-1">
                        <a href="{{ route('owner.dashboard') }}"
                           class="flex items-center gap-3 min-h-11 px-3 rounded-xl transition {{ request()->routeIs('owner.dashboard') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25' : 'text-[#F6F1E7]/80 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                            <span>Executive Monitor</span>
                        </a>
                        <a href="{{ route('owner.command-center.index') }}"
                           class="flex items-center gap-3 min-h-11 px-3 rounded-xl transition {{ request()->routeIs('owner.command-center.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25' : 'text-[#F6F1E7]/80 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                            <span>AI Command Center</span>
                        </a>
                    </div>
                </div>

                <div>
                    <p class="px-3 mb-2 font-mono text-[10px] font-medium uppercase tracking-[0.16em] text-[#C9B294]/75">
                        Notifikasi &amp; Keputusan
                    </p>
                    <div class="space-y-1">
                        <a href="{{ route('owner.stock-alerts.index') }}"
                           class="flex items-center justify-between gap-2 min-h-11 px-3 rounded-xl transition {{ request()->routeIs('owner.stock-alerts.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25' : 'text-[#F6F1E7]/80 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                            <span>Peringatan Stok &amp; Mitra</span>
                            <span class="inline-flex items-center justify-center min-w-6 px-2 py-0.5 rounded-full font-mono text-[11px] font-semibold tabular-nums {{ ($activeStockAlertCount ?? 0) > 0 ? 'bg-khaki text-[#241A15]' : 'bg-[#F6F1E7]/10 text-[#F6F1E7]/70' }}">
                                {{ $activeStockAlertCount ?? 0 }}
                            </span>
                        </a>
                        <a href="{{ route('owner.decisions.index') }}"
                           class="flex items-center gap-3 min-h-11 px-3 rounded-xl transition {{ request()->routeIs('owner.decisions.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25' : 'text-[#F6F1E7]/80 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                            <span>Keputusan &amp; Guardrail</span>
                        </a>
                        <a href="{{ route('manager.spaces.index') }}"
                           class="flex items-center gap-3 min-h-11 px-3 rounded-xl transition {{ request()->routeIs('manager.spaces.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25' : 'text-[#F6F1E7]/80 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                            <span>Operasional Ruang &amp; Booking</span>
                        </a>
                        <a href="{{ route('owner.audit-log.index') }}"
                           class="flex items-center gap-3 min-h-11 px-3 rounded-xl transition {{ request()->routeIs('owner.audit-log.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25' : 'text-[#F6F1E7]/80 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                            <span>Audit Log Permanen</span>
                        </a>
                    </div>
                </div>
            @else
                <div>
                    <p class="px-3 mb-2 font-mono text-[10px] font-medium uppercase tracking-[0.16em] text-[#C9B294]/75">
                        Input &amp; Analitik N-HiTS
                    </p>
                    <div class="space-y-1">
                        <a href="{{ route('manager.dashboard') }}"
                           class="flex items-center gap-3 min-h-11 px-3 rounded-xl transition {{ request()->routeIs('manager.dashboard') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25' : 'text-[#F6F1E7]/80 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                            <span>Ringkasan Operasional</span>
                        </a>
                        <a href="{{ route('manager.assistant.index') }}"
                           class="flex items-center gap-3 min-h-11 px-3 rounded-xl transition {{ request()->routeIs('manager.assistant.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25' : 'text-[#F6F1E7]/80 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                            <span>Asisten AI Operasional</span>
                        </a>
                        <a href="{{ route('manager.sales.index') }}"
                           class="flex items-center gap-3 min-h-11 px-3 rounded-xl transition {{ request()->routeIs('manager.sales.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25' : 'text-[#F6F1E7]/80 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                            <span>Penjualan &amp; Impor CSV</span>
                        </a>
                        <a href="{{ route('manager.forecasts.index') }}"
                           class="flex items-center gap-3 min-h-11 px-3 rounded-xl transition {{ request()->routeIs('manager.forecasts.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25' : 'text-[#F6F1E7]/80 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                            <span>Prediksi N-HiTS (30 Hari)</span>
                        </a>
                    </div>
                </div>

                <div>
                    <p class="px-3 mb-2 font-mono text-[10px] font-medium uppercase tracking-[0.16em] text-[#C9B294]/75">
                        Master &amp; Mitra Stok
                    </p>
                    <div class="space-y-1">
                        <a href="{{ route('manager.inventory.index') }}"
                           class="flex items-center gap-3 min-h-11 px-3 rounded-xl transition {{ request()->routeIs('manager.inventory.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25' : 'text-[#F6F1E7]/80 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                            <span>Menu, BOM &amp; Stok Fisik</span>
                        </a>
                        <a href="{{ route('manager.suppliers.index') }}"
                           class="flex items-center gap-3 min-h-11 px-3 rounded-xl transition {{ request()->routeIs('manager.suppliers.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25' : 'text-[#F6F1E7]/80 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                            <span>Mitra Stok &amp; Log AI</span>
                        </a>
                        <a href="{{ route('manager.spaces.index') }}"
                           class="flex items-center gap-3 min-h-11 px-3 rounded-xl transition {{ request()->routeIs('manager.spaces.*') ? 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25' : 'text-[#F6F1E7]/80 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]' }}">
                            <span>Operasional Ruang</span>
                        </a>
                    </div>
                </div>
            @endif

            <div class="pt-2 border-t border-[#F6F1E7]/10">
                <a href="{{ route('home') }}"
                   class="flex items-center justify-between gap-2 min-h-11 px-3 rounded-xl text-[#F6F1E7]/75 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7] transition">
                    <span>Halaman Pelanggan</span>
                    <span class="font-mono text-[9px] uppercase tracking-wider px-1.5 py-0.5 rounded bg-[#F6F1E7]/10 text-[#C9B294]">Publik</span>
                </a>
            </div>
        </nav>

        {{-- Verified User Footer --}}
        <div class="p-4 border-t border-[#F6F1E7]/10 bg-[#1B130F]">
            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-[#F6F1E7] truncate">{{ auth()->user()->name }}</p>
                    <p class="font-mono text-[10px] uppercase tracking-wider text-[#C9B294] mt-0.5">
                        {{ auth()->user()->roleLabel() }}
                    </p>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"
                            class="min-h-11 px-3 rounded-xl text-xs font-medium text-[#F6F1E7]/85 hover:text-[#F6F1E7] hover:bg-[#F6F1E7]/10 transition">
                        Keluar
                    </button>
                </form>
            </div>
        </div>
    </aside>

    {{-- Main Workspace Column --}}
    <div class="flex-1 flex flex-col min-w-0 bg-brise-canvas-soft">
        <header class="sticky top-0 z-30 h-16 bg-[#F6F1E7]/90 backdrop-blur-md border-b border-[#241A15]/10 px-4 sm:px-6 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <button type="button"
                        x-ref="sidebarTrigger"
                        @click="sidebarOpen = true"
                        :aria-expanded="sidebarOpen"
                        aria-label="Buka menu navigasi samping"
                        class="lg:hidden min-h-11 min-w-11 px-2.5 inline-flex items-center justify-center gap-1.5 rounded-xl border border-[#241A15]/15 bg-ivory text-ink text-xs font-medium hover:bg-sand">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                    <span>Menu</span>
                </button>
                <h1 class="font-serif text-xl sm:text-2xl font-semibold tracking-tight text-ink truncate">
                    @yield('header', 'Ruang Kerja BRISE')
                </h1>
            </div>

            <div class="flex items-center gap-2 sm:gap-2.5 shrink-0">
                {{-- Notification Bell Dropdown --}}
                <div class="relative">
                    <button type="button"
                            @click="notifOpen = !notifOpen"
                            :aria-expanded="notifOpen"
                            aria-label="Buka daftar notifikasi"
                            class="relative min-h-11 min-w-11 inline-flex items-center justify-center rounded-xl border border-[#241A15]/15 bg-ivory hover:bg-sand text-ink transition-colors">
                        <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                        @if(($unreadNotificationCount ?? 0) > 0)
                            <span class="absolute -top-1 -right-1 min-w-5 h-5 px-1 rounded-full bg-burgundy text-[#FAF7F1] font-mono text-[10px] font-bold flex items-center justify-center tabular-nums">
                                {{ $unreadNotificationCount }}
                            </span>
                        @endif
                    </button>

                    <div x-show="notifOpen"
                         x-cloak
                         @click.outside="notifOpen = false"
                         class="absolute right-0 mt-2 w-80 sm:w-96 bg-ivory rounded-2xl border border-[#241A15]/15 shadow-xl overflow-hidden z-50">
                        <div class="px-4 py-3 border-b border-[#241A15]/10 bg-[#FAF7F1] flex items-center justify-between gap-2">
                            <p class="font-mono text-[10px] uppercase tracking-wider font-semibold text-ink">
                                Notifikasi ({{ $unreadNotificationCount ?? 0 }} belum dibaca)
                            </p>
                            @if(($unreadNotificationCount ?? 0) > 0)
                                <form method="POST" action="{{ route('notifications.read-all') }}">
                                    @csrf
                                    <button type="submit" class="text-[11px] font-semibold text-burgundy hover:underline">
                                        Tandai semua dibaca
                                    </button>
                                </form>
                            @endif
                        </div>

                        <div class="max-h-80 overflow-y-auto divide-y divide-[#241A15]/8">
                            @forelse(($unreadNotifications ?? collect()) as $notif)
                                <form method="POST" action="{{ route('notifications.read', $notif) }}">
                                    @csrf
                                    <button type="submit"
                                            class="w-full text-left px-4 py-3 hover:bg-sand/50 transition-colors {{ $notif->read_at === null ? 'bg-[#FAF7F1]' : 'bg-ivory' }}">
                                        <div class="flex items-start justify-between gap-2">
                                            <p class="text-xs font-semibold text-ink leading-snug">{{ $notif->title }}</p>
                                            @if($notif->read_at === null)
                                                <span class="w-2 h-2 rounded-full bg-burgundy shrink-0 mt-1" aria-label="Belum dibaca"></span>
                                            @endif
                                        </div>
                                        <p class="text-xs text-muted-mono mt-1 line-clamp-2">{{ $notif->body }}</p>
                                        <p class="font-mono text-[10px] text-muted-mono mt-1">{{ $notif->created_at?->diffForHumans() }}</p>
                                    </button>
                                </form>
                            @empty
                                <div class="p-6 text-center text-xs text-muted-mono">
                                    Belum ada notifikasi baru. Peringatan stok N-HiTS dan respons mitra akan muncul di sini.
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>

                {{-- FastAPI Connection Indicator (Production Only: AI Aktif / Gangguan Koneksi AI) --}}
                @php
                    $isOnline = ($aiHealth['status'] ?? 'offline') === 'online';
                @endphp
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold border {{ $isOnline ? 'bg-[#ECFDF5] text-[#065F46] border-[#A7F3D0]' : 'bg-[#FFFBEB] text-[#92400E] border-[#FDE68A]' }}"
                      title="{{ ($aiHealth['model'] ?? 'N-HiTS').' · '.($aiHealth['message'] ?? '') }}">
                    <span class="w-2 h-2 rounded-full {{ $isOnline ? 'bg-[#065F46]' : 'bg-[#92400E]' }}"></span>
                    <span>{{ $isOnline ? 'AI Aktif' : 'Gangguan Koneksi AI' }}</span>
                </span>

                {{-- Verified Role Pill --}}
                <span class="hidden md:inline-flex items-center px-3 py-1.5 rounded-full text-xs font-semibold {{ auth()->user()->isOwner() ? 'bg-[#241A15] text-[#F6F1E7]' : 'bg-sand text-ink border border-[#241A15]/15' }}">
                    {{ auth()->user()->roleLabel() }}
                </span>
            </div>
        </header>

        {{-- Graceful Degradation Banner when FastAPI is Unreachable --}}
        @if(($aiHealth['status'] ?? 'offline') !== 'online')
            <div class="bg-[#FFFBEB] border-b border-[#FDE68A] px-4 sm:px-6 py-2.5 text-xs sm:text-sm text-[#92400E] flex flex-wrap items-center justify-between gap-3">
                <p>
                    <strong>Gangguan koneksi ke layanan AI FastAPI.</strong>
                    Data historis dan hasil peramalan terakhir dari Supabase PostgreSQL tetap tersedia.
                </p>
                <button type="button"
                        onclick="window.location.reload()"
                        class="min-h-11 px-3.5 rounded-lg border border-[#92400E]/30 bg-white hover:bg-amber-100 text-xs font-semibold text-[#92400E]">
                    Coba Hubungkan Ulang
                </button>
            </div>
        @endif

        {{-- Flash & Validation Alerts --}}
        @if(session('success') || session('warning') || session('error') || $errors->any())
            <div class="px-4 sm:px-6 pt-4 space-y-2">
                @if(session('success'))
                    <div class="rounded-xl bg-[#ECFDF5] border border-[#A7F3D0] px-4 py-3 text-sm text-[#065F46]">
                        {{ session('success') }}
                    </div>
                @endif
                @if(session('warning'))
                    <div class="rounded-xl bg-[#FFFBEB] border border-[#FDE68A] px-4 py-3 text-sm text-[#92400E]">
                        {{ session('warning') }}
                    </div>
                @endif
                @if(session('error'))
                    <div class="rounded-xl bg-[#FFF1F2] border border-[#FECDD3] px-4 py-3 text-sm text-[#9F1239]">
                        {{ session('error') }}
                    </div>
                @endif
                @if($errors->any())
                    <div class="rounded-xl bg-[#FFF1F2] border border-[#FECDD3] px-4 py-3 text-sm text-[#9F1239]">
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

        <main class="flex-1 p-4 sm:p-6 lg:p-8">
            @yield('content')
        </main>
    </div>
</div>

@stack('scripts')
</body>
</html>
