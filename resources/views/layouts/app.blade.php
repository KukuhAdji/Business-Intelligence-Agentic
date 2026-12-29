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
      x-data="{
          sidebarOpen: false,
          sidebarCollapsed: localStorage.getItem('brise_sidebar_collapsed') === '1',
          notifOpen: false,
          toggleSidebar() {
              if (window.innerWidth >= 1024) {
                  this.sidebarCollapsed = !this.sidebarCollapsed;
                  localStorage.setItem('brise_sidebar_collapsed', this.sidebarCollapsed ? '1' : '0');
              } else {
                  this.sidebarOpen = !this.sidebarOpen;
              }
          }
      }"
      @keydown.escape.window="if (sidebarOpen) { sidebarOpen = false; $refs.sidebarTrigger?.focus(); } if (notifOpen) { notifOpen = false; }">
<div class="min-h-full flex">
    {{-- Mobile Sidebar Backdrop --}}
    <div x-show="sidebarOpen"
         x-cloak
         x-transition.opacity
         @click="sidebarOpen = false"
         class="fixed inset-0 z-40 bg-[#1B130F]/65 backdrop-blur-xs lg:hidden"></div>

    {{-- Sidebar (#241A15, collapsible 272px <-> 72px desktop rail, off-canvas drawer on mobile) --}}
    <aside :class="[
               sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
               sidebarCollapsed ? 'w-[272px] lg:w-[72px]' : 'w-[272px]'
           ]"
           aria-label="Navigasi ruang kerja"
           class="fixed inset-y-0 left-0 z-50 bg-[#241A15] text-[#F6F1E7]/90 border-r border-[#F6F1E7]/10 flex flex-col transition-all duration-200 ease-in-out lg:sticky lg:top-0 lg:h-screen lg:shrink-0">
        {{-- Brand --}}
        <div class="h-16 px-4 flex items-center justify-between border-b border-[#F6F1E7]/10"
             :class="sidebarCollapsed ? 'lg:justify-center lg:px-2' : 'px-5'">
            <a href="{{ route(auth()->user()->homeRouteName()) }}"
               class="flex items-center gap-2.5 min-w-0"
               title="BRISE · Ruang Kerja">
                <span :class="sidebarCollapsed ? 'hidden lg:inline-flex' : 'hidden'"
                      class="w-9 h-9 rounded-xl bg-burgundy text-[#F6F1E7] font-sans text-lg font-extrabold items-center justify-center tracking-tight shrink-0">
                    B<span class="text-khaki">.</span>
                </span>
                <div :class="sidebarCollapsed ? 'lg:hidden' : ''" class="min-w-0">
                    <p class="font-sans text-xl font-extrabold tracking-tight text-[#F6F1E7] leading-none">
                        BRISE<span class="text-khaki">.</span>
                    </p>
                    <p class="mt-1 font-mono text-[11px] uppercase tracking-[0.14em] text-[#C9B294]/85 leading-none">
                        BI &middot; Jember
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
        <nav class="flex-1 overflow-y-auto no-scrollbar px-2.5 py-4 space-y-5 text-sm">
            @php
                $navBase = 'group relative flex items-center gap-3 min-h-11 px-3 rounded-xl transition-colors';
                $navActive = 'bg-burgundy text-[#F6F1E7] font-semibold border border-khaki/25';
                $navIdle = 'text-[#F6F1E7]/80 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7]';
            @endphp

            @if (auth()->user()->isOwner())
                <div>
                    <p :class="sidebarCollapsed ? 'lg:hidden' : ''"
                       class="px-3 mb-2 text-xs font-semibold uppercase tracking-[0.12em] text-[#C9B294]/80">
                        Ringkasan &amp; AI
                    </p>
                    <div class="space-y-1">
                        <a href="{{ route('owner.dashboard') }}"
                           title="Monitor Eksekutif"
                           :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''"
                           class="{{ $navBase }} {{ request()->routeIs('owner.dashboard') ? $navActive : $navIdle }}">
                            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/>
                            </svg>
                            <span :class="sidebarCollapsed ? 'lg:hidden' : ''" class="truncate">Monitor Eksekutif</span>
                        </a>
                        <a href="{{ route('owner.command-center.index') }}"
                           title="AI Command Center"
                           :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''"
                           class="{{ $navBase }} {{ request()->routeIs('owner.command-center.*') ? $navActive : $navIdle }}">
                            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-4l-4 4v-4z"/>
                            </svg>
                            <span :class="sidebarCollapsed ? 'lg:hidden' : ''" class="truncate">AI Command Center</span>
                        </a>
                    </div>
                </div>

                <div :class="sidebarCollapsed ? 'lg:pt-2 lg:border-t lg:border-[#F6F1E7]/10' : ''">
                    <p :class="sidebarCollapsed ? 'lg:hidden' : ''"
                       class="px-3 mb-2 text-xs font-semibold uppercase tracking-[0.12em] text-[#C9B294]/80">
                        Keputusan &amp; Operasional
                    </p>
                    <div class="space-y-1">
                        <a href="{{ route('owner.stock-alerts.index') }}"
                           title="Peringatan Stok & Pemasok ({{ $activeStockAlertCount ?? 0 }})"
                           :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : 'justify-between'"
                           class="{{ $navBase }} {{ request()->routeIs('owner.stock-alerts.*') ? $navActive : $navIdle }}">
                            <span class="flex items-center gap-3 min-w-0">
                                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>
                                </svg>
                                <span :class="sidebarCollapsed ? 'lg:hidden' : ''" class="truncate">Peringatan Stok</span>
                            </span>
                            <span :class="sidebarCollapsed ? 'lg:hidden' : ''"
                                  class="inline-flex items-center justify-center min-w-6 px-2 py-0.5 rounded-full font-mono text-xs font-semibold tabular-nums {{ ($activeStockAlertCount ?? 0) > 0 ? 'bg-khaki text-[#241A15]' : 'bg-[#F6F1E7]/10 text-[#F6F1E7]/75' }}">
                                {{ $activeStockAlertCount ?? 0 }}
                            </span>
                            @if (($activeStockAlertCount ?? 0) > 0)
                                <span :class="sidebarCollapsed ? 'hidden lg:block' : 'hidden'"
                                      class="absolute top-2 right-2 w-2 h-2 rounded-full bg-khaki"
                                      aria-hidden="true"></span>
                            @endif
                        </a>
                        <a href="{{ route('owner.decisions.index') }}"
                           title="Keputusan & Kebijakan"
                           :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''"
                           class="{{ $navBase }} {{ request()->routeIs('owner.decisions.*') ? $navActive : $navIdle }}">
                            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span :class="sidebarCollapsed ? 'lg:hidden' : ''" class="truncate">Keputusan &amp; Kebijakan</span>
                        </a>
                        <a href="{{ route('manager.spaces.index') }}"
                           title="Ruang & Booking"
                           :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''"
                           class="{{ $navBase }} {{ request()->routeIs('manager.spaces.*') ? $navActive : $navIdle }}">
                            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <span :class="sidebarCollapsed ? 'lg:hidden' : ''" class="truncate">Ruang &amp; Booking</span>
                        </a>
                        <a href="{{ route('owner.audit-log.index') }}"
                           title="Riwayat Aktivitas"
                           :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''"
                           class="{{ $navBase }} {{ request()->routeIs('owner.audit-log.*') ? $navActive : $navIdle }}">
                            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                            </svg>
                            <span :class="sidebarCollapsed ? 'lg:hidden' : ''" class="truncate">Riwayat Aktivitas</span>
                        </a>
                    </div>
                </div>
            @else
                <div>
                    <p :class="sidebarCollapsed ? 'lg:hidden' : ''"
                       class="px-3 mb-2 text-xs font-semibold uppercase tracking-[0.12em] text-[#C9B294]/80">
                        Operasional &amp; Prediksi
                    </p>
                    <div class="space-y-1">
                        <a href="{{ route('manager.dashboard') }}"
                           title="Ringkasan Harian"
                           :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''"
                           class="{{ $navBase }} {{ request()->routeIs('manager.dashboard') ? $navActive : $navIdle }}">
                            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/>
                            </svg>
                            <span :class="sidebarCollapsed ? 'lg:hidden' : ''" class="truncate">Ringkasan Harian</span>
                        </a>
                        <a href="{{ route('manager.assistant.index') }}"
                           title="Asisten AI Operasional"
                           :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''"
                           class="{{ $navBase }} {{ request()->routeIs('manager.assistant.*') ? $navActive : $navIdle }}">
                            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-4l-4 4v-4z"/>
                            </svg>
                            <span :class="sidebarCollapsed ? 'lg:hidden' : ''" class="truncate">Asisten AI Operasional</span>
                        </a>
                        <a href="{{ route('manager.sales.index') }}"
                           title="Impor Penjualan (CSV/XLSX)"
                           :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''"
                           class="{{ $navBase }} {{ request()->routeIs('manager.sales.*') ? $navActive : $navIdle }}">
                            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 14l2 2 4-4m-9 8h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <span :class="sidebarCollapsed ? 'lg:hidden' : ''" class="truncate">Impor Penjualan (CSV/XLSX)</span>
                        </a>
                        <a href="{{ route('manager.forecasts.index') }}"
                           title="Prediksi Penjualan & Stok"
                           :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''"
                           class="{{ $navBase }} {{ request()->routeIs('manager.forecasts.*') ? $navActive : $navIdle }}">
                            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 17l6-6 4 4 8-8m0 0h-6m6 0v6"/>
                            </svg>
                            <span :class="sidebarCollapsed ? 'lg:hidden' : ''" class="truncate">Prediksi Penjualan &amp; Stok</span>
                        </a>
                    </div>
                </div>

                <div :class="sidebarCollapsed ? 'lg:pt-2 lg:border-t lg:border-[#F6F1E7]/10' : ''">
                    <p :class="sidebarCollapsed ? 'lg:hidden' : ''"
                       class="px-3 mb-2 text-xs font-semibold uppercase tracking-[0.12em] text-[#C9B294]/80">
                        Master &amp; Pemasok
                    </p>
                    <div class="space-y-1">
                        <a href="{{ route('manager.inventory.index') }}"
                           title="Menu, Resep & Stok"
                           :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''"
                           class="{{ $navBase }} {{ request()->routeIs('manager.inventory.*') ? $navActive : $navIdle }}">
                            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                            </svg>
                            <span :class="sidebarCollapsed ? 'lg:hidden' : ''" class="truncate">Menu, Resep &amp; Stok</span>
                        </a>
                        <a href="{{ route('manager.suppliers.index') }}"
                           title="Pemasok & Log Pesan"
                           :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''"
                           class="{{ $navBase }} {{ request()->routeIs('manager.suppliers.*') ? $navActive : $navIdle }}">
                            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 17h8m-8 0a2 2 0 11-4 0 2 2 0 014 0zm8 0a2 2 0 104 0 2 2 0 00-4 0zM3 7h11v8H3V7zm11 3h4l3 3v2h-7v-5z"/>
                            </svg>
                            <span :class="sidebarCollapsed ? 'lg:hidden' : ''" class="truncate">Pemasok &amp; Log Pesan</span>
                        </a>
                        <a href="{{ route('manager.spaces.index') }}"
                           title="Ruang & Booking"
                           :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''"
                           class="{{ $navBase }} {{ request()->routeIs('manager.spaces.*') ? $navActive : $navIdle }}">
                            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <span :class="sidebarCollapsed ? 'lg:hidden' : ''" class="truncate">Ruang &amp; Booking</span>
                        </a>
                    </div>
                </div>
            @endif

            <div class="pt-2 border-t border-[#F6F1E7]/10">
                <a href="{{ route('home') }}"
                   title="Halaman Pelanggan (Publik)"
                   :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : 'justify-between'"
                   class="flex items-center gap-3 min-h-11 px-3 rounded-xl text-[#F6F1E7]/75 hover:bg-[#F6F1E7]/8 hover:text-[#F6F1E7] transition-colors">
                    <span class="flex items-center gap-3 min-w-0">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                        </svg>
                        <span :class="sidebarCollapsed ? 'lg:hidden' : ''" class="truncate">Halaman Pelanggan</span>
                    </span>
                    <span :class="sidebarCollapsed ? 'lg:hidden' : ''"
                          class="font-mono text-[11px] uppercase tracking-wider px-1.5 py-0.5 rounded bg-[#F6F1E7]/10 text-[#C9B294]">Publik</span>
                </a>
            </div>
        </nav>

        {{-- Verified User Footer --}}
        <div class="p-3 border-t border-[#F6F1E7]/10 bg-[#1B130F]">
            <div class="flex items-center gap-2" :class="sidebarCollapsed ? 'lg:flex-col lg:justify-center' : 'justify-between'">
                <div :class="sidebarCollapsed ? 'lg:hidden' : ''" class="min-w-0 px-1">
                    <p class="text-xs font-semibold text-[#F6F1E7] truncate">{{ auth()->user()->name }}</p>
                    <p class="font-mono text-[11px] uppercase tracking-wider text-[#C9B294] mt-0.5">
                        {{ auth()->user()->roleLabel() }}
                    </p>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"
                            title="Keluar ({{ auth()->user()->name }})"
                            aria-label="Keluar dari akun"
                            class="min-h-11 min-w-11 px-3 inline-flex items-center justify-center gap-2 rounded-xl text-xs font-medium text-[#F6F1E7]/85 hover:text-[#F6F1E7] hover:bg-[#F6F1E7]/10 transition-colors">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h6a2 2 0 012 2v1"/>
                        </svg>
                        <span :class="sidebarCollapsed ? 'lg:hidden' : ''">Keluar</span>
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
                        @click="toggleSidebar()"
                        :aria-expanded="window.innerWidth >= 1024 ? !sidebarCollapsed : sidebarOpen"
                        aria-label="Ubah tampilan menu navigasi samping"
                        title="Buka / ringkas menu samping"
                        class="min-h-11 min-w-11 inline-flex items-center justify-center rounded-xl border border-[#241A15]/15 bg-ivory text-ink hover:bg-sand transition-colors shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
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
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                        @if(($unreadNotificationCount ?? 0) > 0)
                            <span class="absolute -top-1 -right-1 min-w-5 h-5 px-1 rounded-full bg-burgundy text-[#FAF7F1] font-mono text-[11px] font-bold flex items-center justify-center tabular-nums">
                                {{ $unreadNotificationCount }}
                            </span>
                        @endif
                    </button>

                    <div x-show="notifOpen"
                         x-cloak
                         @click.outside="notifOpen = false"
                         class="absolute right-0 mt-2 w-[min(22rem,calc(100vw-1.5rem))] sm:w-96 bg-ivory rounded-2xl border border-[#241A15]/15 shadow-xl overflow-hidden z-50">
                        <div class="px-4 py-3 border-b border-[#241A15]/10 bg-[#FAF7F1] flex items-center justify-between gap-2">
                            <p class="text-xs font-semibold text-ink">
                                Notifikasi ({{ $unreadNotificationCount ?? 0 }} belum dibaca)
                            </p>
                            @if(($unreadNotificationCount ?? 0) > 0)
                                <form method="POST" action="{{ route('notifications.read-all') }}">
                                    @csrf
                                    <button type="submit" class="text-xs font-semibold text-burgundy hover:underline">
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
                                        <p class="font-mono text-[11px] text-muted-mono mt-1">{{ $notif->created_at?->diffForHumans() }}</p>
                                    </button>
                                </form>
                            @empty
                                <div class="p-6 text-center text-xs text-muted-mono">
                                    Belum ada notifikasi baru. Peringatan stok dan respons pemasok akan muncul di sini.
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>

                {{-- AI Connection Indicator --}}
                @php
                    $isOnline = ($aiHealth['status'] ?? 'offline') === 'online';
                @endphp
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold border {{ $isOnline ? 'bg-[#ECFDF5] text-[#065F46] border-[#A7F3D0]' : 'bg-[#FFFBEB] text-[#92400E] border-[#FDE68A]' }}"
                      title="{{ $aiHealth['message'] ?? '' }}">
                    <span class="w-2 h-2 rounded-full {{ $isOnline ? 'bg-[#065F46]' : 'bg-[#92400E]' }}"></span>
                    <span class="hidden sm:inline">{{ $isOnline ? 'AI Aktif' : 'AI Tidak Terhubung' }}</span>
                </span>

                {{-- Verified Role Pill --}}
                <span class="hidden md:inline-flex items-center px-3 py-1.5 rounded-full text-xs font-semibold {{ auth()->user()->isOwner() ? 'bg-[#241A15] text-[#F6F1E7]' : 'bg-sand text-ink border border-[#241A15]/15' }}">
                    {{ auth()->user()->roleLabel() }}
                </span>
            </div>
        </header>

        {{-- Graceful Degradation Banner when AI Service is Unreachable --}}
        @if(($aiHealth['status'] ?? 'offline') !== 'online')
            <div class="bg-[#FFFBEB] border-b border-[#FDE68A] px-4 sm:px-6 py-2.5 text-xs sm:text-sm text-[#92400E] flex flex-wrap items-center justify-between gap-3">
                <p>
                    <strong>Layanan AI sedang tidak dapat dihubungi.</strong>
                    Data historis dan hasil prediksi terakhir tetap tersedia.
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

<x-confirm-modal />

@stack('scripts')
</body>
</html>
