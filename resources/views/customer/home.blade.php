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

    $heroPhoto = $highlights->firstWhere('slug', 'almond-croissant')
        ?? $highlights->firstWhere('category_slug', 'pastry-cake')
        ?? $highlights->firstWhere('category_slug', 'coffee-series')
        ?? $highlights->first();

    $usedSlugs = array_filter([$heroPhoto['slug'] ?? null]);

    $stripLeftPhoto = $highlights->first(fn ($i) => ! in_array($i['slug'], $usedSlugs, true) && in_array($i['category_slug'], ['coffee-series', 'milky-series'], true))
        ?? $highlights->first(fn ($i) => ! in_array($i['slug'], $usedSlugs, true));
    if ($stripLeftPhoto) {
        $usedSlugs[] = $stripLeftPhoto['slug'];
    }

    $stripRightPhoto = $highlights->first(fn ($i) => ! in_array($i['slug'], $usedSlugs, true) && in_array($i['category_slug'], ['cake-series', 'donuts-series', 'snacks'], true))
        ?? $highlights->first(fn ($i) => ! in_array($i['slug'], $usedSlugs, true));
    if ($stripRightPhoto) {
        $usedSlugs[] = $stripRightPhoto['slug'];
    }

    $ctaLeftPhoto = $highlights->first(fn ($i) => ! in_array($i['slug'], $usedSlugs, true) && in_array($i['category_slug'], ['coffee-series', 'milky-series', 'tea-series'], true))
        ?? $highlights->first(fn ($i) => ! in_array($i['slug'], $usedSlugs, true))
        ?? $heroPhoto;
    if ($ctaLeftPhoto) {
        $usedSlugs[] = $ctaLeftPhoto['slug'];
    }

    $ctaRightPhoto = $highlights->first(fn ($i) => ! in_array($i['slug'], $usedSlugs, true) && in_array($i['category_slug'], ['snacks', 'pastry-cake', 'cake-series'], true))
        ?? $highlights->first(fn ($i) => ! in_array($i['slug'], $usedSlugs, true))
        ?? $stripRightPhoto;

    $areas = [
        [
            'key' => 'indoor',
            'code' => 'IN-01-04',
            'title' => 'Indoor AC',
            'desc' => 'Ruang tenang ber-AC dekat bar dan jendela untuk kerja santai serta diskusi kecil.',
            'image' => asset('images/areas/indoor-ac.jpg'),
            'gradient' => 'from-[#3B261E] via-[#54151A] to-[#6B1D23]',
        ],
        [
            'key' => 'outdoor',
            'code' => 'OUT-01-03',
            'title' => 'Outdoor Teras',
            'desc' => 'Teras terbuka teduh di bawah kanopi untuk obrolan sore bersama rekan.',
            'image' => asset('images/areas/outdoor-teras.jpg'),
            'gradient' => 'from-[#5A4636] via-[#7A614B] to-[#C9B294]',
        ],
        [
            'key' => 'meeting',
            'code' => 'MC-01 · 10 pax',
            'title' => 'Meeting Corner',
            'desc' => 'Sudut rapat tim kapasitas hingga 10 orang dengan layar presentasi dan papan tulis.',
            'image' => asset('images/areas/meeting-corner.jpg'),
            'gradient' => 'from-[#241A15] via-[#3A2820] to-[#6B1D23]',
        ],
        [
            'key' => 'vip',
            'code' => 'MC-02 · 16 pax',
            'title' => 'Meeting Corner VIP',
            'desc' => 'Ruang privat berpartisi kaca kapasitas 16 orang untuk workshop dan agenda komunitas.',
            'image' => asset('images/areas/meeting-corner-vip.jpg'),
            'gradient' => 'from-[#4A1217] via-[#6B1D23] to-[#241A15]',
        ],
    ];

    // Build swipeable hero deck (max 8 items across categories, Almond Croissant first).
    $deckMax = 8;
    $deckItems = [];
    $deckBuckets = [];
    foreach ($highlights as $item) {
        $catKey = $item['category_slug'] ?? 'menu';
        $deckBuckets[$catKey][] = $item;
    }

    $almondCatKey = null;
    foreach ($deckBuckets as $catKey => $itemsInCat) {
        foreach ($itemsInCat as $idx => $entry) {
            if (($entry['slug'] ?? '') === 'almond-croissant' || strcasecmp((string) ($entry['name'] ?? ''), 'Almond Croissant') === 0) {
                $deckItems[] = $entry;
                unset($deckBuckets[$catKey][$idx]);
                $deckBuckets[$catKey] = array_values($deckBuckets[$catKey]);
                $almondCatKey = $catKey;
                break 2;
            }
        }
    }

    $deckPass = 0;
    while (count($deckItems) < $deckMax) {
        $addedInPass = false;
        foreach ($deckBuckets as $catKey => &$itemsInCat) {
            if ($deckPass === 0 && $almondCatKey !== null && $catKey === $almondCatKey) {
                continue;
            }
            if (empty($itemsInCat)) {
                continue;
            }
            $deckItems[] = array_shift($itemsInCat);
            $addedInPass = true;
            if (count($deckItems) >= $deckMax) {
                break;
            }
        }
        unset($itemsInCat);
        if (! $addedInPass && $deckPass > 0) {
            break;
        }
        $deckPass++;
    }

    $highlightsJson = $highlights->values()->all();
@endphp

@section('content')
{{-- 1. Opsi B: Full-Bleed Illustrated Hero (AI Barista + Scroll-Driven Latte Art Heart) --}}
@include('customer.partials.barista-latte-scroll')

<<<<<<< Updated upstream
                <h1 class="font-serif text-[2.5rem] sm:text-5xl lg:text-[3.75rem] leading-[1.06] tracking-[-0.02em] text-ink">
                    Ruang hangat untuk <span class="italic text-burgundy">kopi &amp; cerita.</span>
                </h1>

                <p class="text-sm sm:text-base text-muted-mono max-w-lg leading-relaxed">
                    Temukan racikan kopi dan camilan sesuai selera Anda lewat AI Barista, kunci jadwal ruangan secara langsung, atau ajukan kolaborasi acara komunitas di BRISE Jember.
                </p>

                {{-- Bilah Pencari Referensi Menu AI --}}
                <form method="GET" action="{{ route('customer.menu-ai') }}"
                      class="bg-ivory rounded-2xl border border-[#241A15]/14 p-2 shadow-xs flex flex-col sm:flex-row gap-2">
                    <label for="hero-menu-query" class="sr-only">Ceritakan kopi atau camilan yang Anda inginkan</label>
                    <input id="hero-menu-query"
                           name="q"
                           type="text"
                           placeholder="Ceritakan kopi atau camilan yang sedang Anda inginkan hari ini..."
                           class="flex-1 min-h-11 bg-transparent rounded-xl px-3.5 py-2 text-sm text-ink placeholder:text-muted-mono/75 focus-visible:outline-2 focus-visible:outline-burgundy">
                    <button type="submit"
                            class="min-h-11 px-6 rounded-full bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-sm font-semibold tracking-wide transition-colors shrink-0">
                        Tanya AI Barista
                    </button>
                </form>

                <div class="flex flex-wrap items-center gap-3 pt-1">
                    <a href="{{ route('customer.booking') }}"
                       class="inline-flex items-center justify-center min-h-11 px-6 rounded-full bg-ink text-[#FAF7F1] hover:bg-burgundy text-sm font-medium tracking-wide transition-colors">
                        Booking Tempat
                    </a>
                    <a href="{{ route('customer.partnership') }}"
                       class="inline-flex items-center justify-center min-h-11 px-6 rounded-full border border-[#241A15]/25 text-ink hover:border-burgundy hover:text-burgundy bg-ivory text-sm font-medium tracking-wide transition-colors">
                        Ajukan Kerja Sama
                    </a>
                </div>

                <p class="font-mono text-[11px] text-muted-mono">
                    Buka: Sen-Kam &amp; Min 08.00-01.00 WIB &middot; Jum-Sab 09.00-02.00 WIB
                </p>
            </div>

            {{-- Right Column: Interactive Photo Card Deck --}}
            <div class="lg:col-span-6 flex items-center justify-center lg:justify-end">
                @if (count($deckItems) > 1)
                    <div class="w-full max-w-xl lg:max-w-none"
                         x-data="briseCardDeck(@js($deckItems))"
                         @keydown.left.prevent="prev()"
                         @keydown.right.prevent="next()">
                        <div class="relative isolate aspect-[4/3] lg:aspect-[5/4] mx-2 mb-5 select-none"
                             @pointerenter="if ($event.pointerType === 'mouse') isHovered = true"
                             @pointerleave="isHovered = false">
                            {{-- Static hero image in initial HTML for immediate LCP preload scanner discovery --}}
                            <img src="{{ $deckItems[0]['url'] }}"
                                 alt="{{ $deckItems[0]['name'] }}"
                                 width="640"
                                 height="512"
                                 fetchpriority="high"
                                 class="absolute inset-0 w-full h-full object-cover rounded-2xl pointer-events-none">

                            <template x-for="card in visibleCards()" :key="card.key">
                                <div class="absolute inset-0 rounded-2xl overflow-hidden bg-[#241A15]"
                                     :class="{
                                         'z-30 shadow-xl ring-1 ring-[#241A15]/10 cursor-pointer': card.offset === 0,
                                         'z-20 shadow-md border border-[#241A15]/10 pointer-events-none': card.offset === 1,
                                         'z-10 border border-[#241A15]/10 pointer-events-none': card.offset === 2
                                     }"
                                     :role="card.offset === 0 ? 'button' : null"
                                     :tabindex="card.offset === 0 ? 0 : null"
                                     :aria-label="card.offset === 0 ? 'Lihat foto menu berikutnya: ' + card.item.name : null"
                                     :style="cardStyle(card.offset)"
                                     @click="card.offset === 0 && next()"
                                     @keydown.enter.prevent="card.offset === 0 && next()"
                                     @keydown.space.prevent="card.offset === 0 && next()">
                                    <img :src="card.item.url"
                                         :alt="card.item.name"
                                         width="640"
                                         height="512"
                                         :fetchpriority="card.offset === 0 ? 'high' : 'auto'"
                                         draggable="false"
                                         class="w-full h-full object-cover select-none pointer-events-none">

                                    <div class="absolute inset-0 bg-gradient-to-t from-[#1B130F]/85 via-[#1B130F]/30 to-transparent pointer-events-none"></div>

                                    <div class="absolute top-4 right-4 inline-flex items-center px-3 py-1 rounded-full bg-[#FAF7F1]/95 text-ink font-mono text-[10px] tracking-[0.12em] tabular-nums pointer-events-none"
                                         x-text="card.counter + ' / ' + total"></div>

                                    <div class="absolute bottom-4 left-4 right-4 flex items-end justify-between gap-3 text-[#F6F1E7] pointer-events-none">
                                        <div>
                                            <p class="font-mono text-[10px] tracking-[0.14em] uppercase text-[#F6F1E7]/90"
                                               x-text="card.item.category"></p>
                                            <p class="font-serif text-xl sm:text-2xl leading-tight"
                                               x-text="card.item.name"></p>
                                        </div>
                                        <span x-show="card.item.price"
                                              class="shrink-0 font-mono text-xs bg-[#1B130F]/80 border border-[#F6F1E7]/20 px-2.5 py-1 rounded-full tabular-nums"
                                              x-text="card.item.price"></span>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="flex items-center justify-center gap-3 pt-1">
                            <button type="button"
                                    @click="prev()"
                                    :disabled="isAnimating"
                                    aria-label="Menu sebelumnya"
                                    class="min-h-11 min-w-11 inline-flex items-center justify-center rounded-full border border-[#241A15]/15 bg-ivory text-ink hover:border-burgundy hover:text-burgundy disabled:opacity-50 transition-colors">
                                <span aria-hidden="true">&lsaquo;</span>
                            </button>
                            <button type="button"
                                    @click="next()"
                                    :disabled="isAnimating"
                                    class="min-h-11 inline-flex items-center gap-2 px-4 rounded-full border border-[#241A15]/15 bg-ivory text-muted-mono hover:border-burgundy hover:text-burgundy disabled:opacity-50 transition-colors">
                                <span class="font-mono text-[10px] tracking-[0.14em] uppercase">Lihat Menu Berikutnya</span>
                            </button>
                        </div>
                    </div>
                @elseif ($heroPhoto && $heroPhoto['url'])
                    <div class="w-full max-w-xl lg:max-w-none">
                        <div class="relative rounded-2xl overflow-hidden bg-[#241A15] aspect-[4/3] lg:aspect-[5/4] shadow-xl">
                            <img src="{{ $heroPhoto['url'] }}"
                                 alt="{{ $heroPhoto['name'] }}"
                                 width="640"
                                 height="512"
                                 fetchpriority="high"
                                 class="w-full h-full object-cover">
                            <div class="absolute inset-0 bg-gradient-to-t from-[#1B130F]/85 via-[#1B130F]/30 to-transparent"></div>
                            <div class="absolute bottom-4 left-4 right-4 flex items-end justify-between gap-3 text-[#F6F1E7]">
                                <div>
                                    <p class="font-mono text-[10px] tracking-[0.14em] uppercase text-[#F6F1E7]/90">{{ $heroPhoto['category'] }}</p>
                                    <p class="font-serif text-xl sm:text-2xl leading-tight">{{ $heroPhoto['name'] }}</p>
                                </div>
                                <span class="shrink-0 font-mono text-xs bg-[#1B130F]/80 border border-[#F6F1E7]/20 px-2.5 py-1 rounded-full tabular-nums">
                                    {{ $heroPhoto['price'] }}
                                </span>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</section>

{{-- 2. Section #menu-pilihan (Real Supabase PostgreSQL Menu Catalog) --}}
=======
{{-- 2. Section #menu-pilihan (Real Supabase PostgreSQL Menu Catalog + Featured Photo Card Deck) --}}
>>>>>>> Stashed changes
<section id="menu-pilihan"
         class="scroll-mt-24 border-t border-[#241A15]/10 overflow-x-clip"
         x-data="{
             items: @js($highlightsJson),
             activeCategory: 'all',
             expanded: false,
             showCatalog: false,
             lightbox: null,
             get filtered() {
                 if (this.activeCategory === 'all') return this.items;
                 return this.items.filter(item => item.category_slug === this.activeCategory);
             },
             get visible() {
                 return this.expanded ? this.filtered : this.filtered.slice(0, 8);
             },
             selectCategory(slug) {
                 this.activeCategory = slug;
                 this.expanded = false;
                 this.$nextTick(() => window.dispatchEvent(new CustomEvent('brise-menu-layout-change', { detail: { forceShow: true } })));
             }
         }"
         x-effect="expanded; $nextTick(() => window.dispatchEvent(new CustomEvent('brise-menu-layout-change', { detail: { forceShow: true } })))"
         @keydown.escape.window="lightbox = null">
    <div class="max-w-7xl mx-auto px-5 sm:px-8 py-14 sm:py-16 space-y-8">
        {{-- Featured Swipeable Menu Deck (moved cleanly from Hero so first screen stays uncluttered) --}}
        @if (count($deckItems) > 1 || ($heroPhoto && $heroPhoto['url']))
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-center pb-8 border-b border-[#241A15]/10">
                <div class="lg:col-span-5 space-y-4">
                    <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy">Menu Pilihan</p>
                    <h2 class="font-serif text-3xl sm:text-4xl text-ink leading-tight">
                        Favorit <span class="italic text-burgundy">meja hari ini.</span>
                    </h2>
                    <p class="text-sm text-muted-mono leading-relaxed">
                        Geser atau klik kartu foto untuk melihat kurasi minuman dan pastry paling dicari di BRISE Jember.
                    </p>
                    <a href="{{ route('customer.menu-ai') }}"
                       class="inline-flex items-center min-h-11 px-5 rounded-full border border-burgundy/30 bg-ivory text-burgundy hover:bg-burgundy hover:text-[#FAF7F1] text-xs font-semibold transition-colors">
                        Minta Rekomendasi Menu AI
                    </a>
                </div>

                <div class="lg:col-span-7 flex items-center justify-center lg:justify-end">
                    @if (count($deckItems) > 1)
                        <div class="w-full max-w-xl"
                             x-data="briseCardDeck(@js($deckItems))"
                             @keydown.left.prevent="prev()"
                             @keydown.right.prevent="next()">
                            <div class="relative isolate aspect-[4/3] lg:aspect-[5/4] mx-2 mb-4 select-none"
                                 @pointerenter="if ($event.pointerType === 'mouse') isHovered = true"
                                 @pointerleave="isHovered = false">
                                <img src="{{ $deckItems[0]['url'] }}"
                                     alt="{{ $deckItems[0]['name'] }}"
                                     width="640"
                                     height="512"
                                     fetchpriority="high"
                                     class="absolute inset-0 w-full h-full object-cover rounded-2xl pointer-events-none">

                                <template x-for="card in visibleCards()" :key="card.key">
                                    <div class="absolute inset-0 rounded-2xl overflow-hidden bg-[#241A15]"
                                         :class="{
                                             'z-30 shadow-xl ring-1 ring-[#241A15]/10 cursor-pointer': card.offset === 0,
                                             'z-20 shadow-md border border-[#241A15]/10 pointer-events-none': card.offset === 1,
                                             'z-10 border border-[#241A15]/10 pointer-events-none': card.offset === 2
                                         }"
                                         :role="card.offset === 0 ? 'button' : null"
                                         :tabindex="card.offset === 0 ? 0 : null"
                                         :aria-label="card.offset === 0 ? 'Lihat foto menu berikutnya: ' + card.item.name : null"
                                         :style="cardStyle(card.offset)"
                                         @click="card.offset === 0 && next()"
                                         @keydown.enter.prevent="card.offset === 0 && next()"
                                         @keydown.space.prevent="card.offset === 0 && next()">
                                        <img :src="card.item.url"
                                             :alt="card.item.name"
                                             width="640"
                                             height="512"
                                             draggable="false"
                                             class="w-full h-full object-cover select-none pointer-events-none">

                                        <div class="absolute inset-0 bg-gradient-to-t from-[#1B130F]/85 via-[#1B130F]/30 to-transparent pointer-events-none"></div>

                                        <div class="absolute top-4 right-4 inline-flex items-center px-3 py-1 rounded-full bg-[#FAF7F1]/95 text-ink font-mono text-[10px] tracking-[0.12em] tabular-nums pointer-events-none"
                                             x-text="card.counter + ' / ' + total"></div>

                                        <div class="absolute bottom-4 left-4 right-4 flex items-end justify-between gap-3 text-[#F6F1E7] pointer-events-none">
                                            <div>
                                                <p class="font-mono text-[10px] tracking-[0.14em] uppercase text-[#F6F1E7]/90"
                                                   x-text="card.item.category"></p>
                                                <p class="font-serif text-xl sm:text-2xl leading-tight"
                                                   x-text="card.item.name"></p>
                                            </div>
                                            <span x-show="card.item.price"
                                                  class="shrink-0 font-mono text-xs bg-[#1B130F]/80 border border-[#F6F1E7]/20 px-2.5 py-1 rounded-full tabular-nums"
                                                  x-text="card.item.price"></span>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <div class="flex items-center justify-center gap-3 pt-1">
                                <button type="button"
                                        @click="prev()"
                                        :disabled="isAnimating"
                                        aria-label="Menu sebelumnya"
                                        class="min-h-11 min-w-11 inline-flex items-center justify-center rounded-full border border-[#241A15]/15 bg-ivory text-ink hover:border-burgundy hover:text-burgundy disabled:opacity-50 transition-colors">
                                    <span aria-hidden="true">&lsaquo;</span>
                                </button>
                                <button type="button"
                                        @click="next()"
                                        :disabled="isAnimating"
                                        class="min-h-11 inline-flex items-center gap-2 px-4 rounded-full border border-[#241A15]/15 bg-ivory text-muted-mono hover:border-burgundy hover:text-burgundy disabled:opacity-50 transition-colors">
                                    <span class="font-mono text-[10px] tracking-[0.14em] uppercase">Lihat Menu Berikutnya</span>
                                </button>
                            </div>
                        </div>
                    @elseif ($heroPhoto && $heroPhoto['url'])
                        <div class="w-full max-w-xl">
                            <div class="relative rounded-2xl overflow-hidden bg-[#241A15] aspect-[4/3] lg:aspect-[5/4] shadow-xl">
                                <img src="{{ $heroPhoto['url'] }}"
                                     alt="{{ $heroPhoto['name'] }}"
                                     width="640"
                                     height="512"
                                     fetchpriority="high"
                                     class="w-full h-full object-cover">
                                <div class="absolute inset-0 bg-gradient-to-t from-[#1B130F]/85 via-[#1B130F]/30 to-transparent"></div>
                                <div class="absolute bottom-4 left-4 right-4 flex items-end justify-between gap-3 text-[#F6F1E7]">
                                    <div>
                                        <p class="font-mono text-[10px] tracking-[0.14em] uppercase text-[#F6F1E7]/90">{{ $heroPhoto['category'] }}</p>
                                        <p class="font-serif text-xl sm:text-2xl leading-tight">{{ $heroPhoto['name'] }}</p>
                                    </div>
                                    <span class="shrink-0 font-mono text-xs bg-[#1B130F]/80 border border-[#F6F1E7]/20 px-2.5 py-1 rounded-full tabular-nums">
                                        {{ $heroPhoto['price'] }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @else
            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
                <div>
                    <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy mb-1.5">Menu Pilihan</p>
                    <h2 class="font-serif text-3xl sm:text-4xl text-ink leading-tight">
                        Favorit <span class="italic text-burgundy">meja hari ini.</span>
                    </h2>
                </div>
                <a href="{{ route('customer.menu-ai') }}"
                   class="inline-flex items-center min-h-11 px-5 rounded-full border border-burgundy/30 bg-ivory text-burgundy hover:bg-burgundy hover:text-[#FAF7F1] text-xs font-semibold transition-colors self-start sm:self-auto">
                    Minta Rekomendasi Menu AI
                </a>
            </div>
        @endif

        @if ($highlights->isEmpty())
            <div class="bg-[#FAF7F1] border border-[#241A15]/10 rounded-2xl p-8 text-center space-y-3">
                <p class="text-sm font-medium text-ink">Foto katalog menu sedang diperbarui.</p>
                <p class="text-xs text-muted-mono">Buka daftar harga lengkap di bawah atau tanya langsung kepada AI Barista BRISE.</p>
            </div>
        @else
            <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-1" role="tablist" aria-label="Filter kategori menu">
                <button type="button"
                        role="tab"
                        :aria-selected="activeCategory === 'all'"
                        @click="selectCategory('all')"
                        :class="activeCategory === 'all' ? 'bg-burgundy text-[#FAF7F1] border-burgundy' : 'bg-ivory text-ink border-[#241A15]/14 hover:border-burgundy/50'"
                        class="shrink-0 min-h-11 px-4 rounded-full border text-xs font-medium tracking-wide transition-colors">
                    Semua ({{ $highlights->count() }})
                </button>
                @foreach ($highlightCategories as $cat)
                    <button type="button"
                            role="tab"
                            :aria-selected="activeCategory === @js($cat['slug'])"
                            @click="selectCategory(@js($cat['slug']))"
                            :class="activeCategory === @js($cat['slug']) ? 'bg-burgundy text-[#FAF7F1] border-burgundy' : 'bg-ivory text-ink border-[#241A15]/14 hover:border-burgundy/50'"
                            class="shrink-0 min-h-11 px-4 rounded-full border text-xs font-medium tracking-wide transition-colors">
                        {{ $cat['label'] }}
                    </button>
                @endforeach
            </div>

            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5"
                 x-data="briseMenuSplitScroll()"
                 x-init="init()">
                <template x-for="(item, idx) in visible" :key="item.slug">
                    <article data-split-card
                             :data-idx="idx"
                             class="group will-change-transform rounded-2xl overflow-hidden bg-ivory border border-[#241A15]/10 shadow-xs hover:border-khaki transition-colors flex flex-col">
                        <button type="button"
                                @click="lightbox = item"
                                :aria-label="'Lihat foto besar ' + item.name"
                                class="relative aspect-square w-full overflow-hidden bg-sand/50 block text-left">
                            <img :src="item.url"
                                 :alt="item.name"
                                 width="400"
                                 height="400"
                                 loading="lazy"
                                 class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                            <span class="absolute top-2.5 left-2.5 px-2.5 py-0.5 rounded-full bg-[#FAF7F1]/95 text-[10px] font-mono tracking-wide text-ink"
                                  x-text="item.category"></span>
                        </button>
                        <div class="p-3.5 sm:p-4 flex flex-col justify-between flex-1 gap-1.5">
                            <h3 class="font-medium text-sm text-ink leading-snug line-clamp-2" x-text="item.name"></h3>
                            <p class="font-mono text-xs font-semibold text-burgundy tabular-nums" x-text="item.price"></p>
                        </div>
                    </article>
                </template>
            </div>
        @endif

        <div class="flex flex-wrap items-center justify-center gap-3 pt-2">
            <template x-if="filtered.length > 8">
                <button type="button"
                        @click="expanded = !expanded"
                        class="min-h-11 inline-flex items-center gap-2 px-5 rounded-full border border-[#241A15]/25 bg-ivory text-ink hover:border-burgundy hover:text-burgundy text-xs font-semibold tracking-wide transition-colors">
                    <span x-text="expanded ? 'Tampilkan Lebih Sedikit' : 'Lihat Semua Foto (' + filtered.length + ')'"></span>
                </button>
            </template>

            <button type="button"
                    @click="showCatalog = !showCatalog"
                    :aria-expanded="showCatalog"
                    class="min-h-11 inline-flex items-center gap-2 px-5 rounded-full border border-[#241A15]/18 bg-ivory text-ink hover:border-burgundy text-xs font-semibold tracking-wide transition-colors">
                <span x-text="showCatalog ? 'Tutup Daftar Harga' : 'Lihat Daftar Harga Lengkap'"></span>
            </button>
        </div>

        <div x-show="showCatalog" x-cloak x-transition class="pt-4 border-t border-[#241A15]/10">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5">
                @foreach ($catalog as $group)
                    <div class="bg-ivory rounded-2xl p-5 border border-[#241A15]/10 space-y-3">
                        <h3 class="font-serif text-lg font-semibold text-ink border-b border-[#241A15]/10 pb-2">
                            {{ $group['category'] }}
                        </h3>
                        <ul class="space-y-1.5">
                            @foreach ($group['items'] as $entry)
                                <li class="flex items-baseline justify-between gap-2 text-xs">
                                    <span class="text-ink/85 leading-snug">{{ $entry['name'] }}</span>
                                    <span class="font-mono text-burgundy font-medium shrink-0 tabular-nums">{{ $entry['price'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Lightbox Modal --}}
    <div x-show="lightbox !== null"
         x-cloak
         x-transition.opacity
         @click.self="lightbox = null"
         role="dialog"
         aria-modal="true"
         aria-label="Pratinjau foto menu"
         class="fixed inset-0 z-50 bg-[#1B130F]/75 backdrop-blur-xs p-4 sm:p-8 flex items-center justify-center">
        <div x-show="lightbox !== null"
             x-transition
             class="relative max-w-lg w-full bg-ivory rounded-2xl overflow-hidden shadow-xl border border-[#241A15]/15">
            <button type="button"
                    @click="lightbox = null"
                    aria-label="Tutup pratinjau menu"
                    class="absolute top-3 right-3 z-10 min-h-11 min-w-11 rounded-full bg-[#1B130F]/80 text-[#FAF7F1] hover:bg-burgundy flex items-center justify-center transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/>
                </svg>
            </button>
            <div class="aspect-square bg-sand/50 overflow-hidden">
                <img :src="lightbox?.url" :alt="lightbox?.name" class="w-full h-full object-cover">
            </div>
            <div class="p-5 flex items-center justify-between gap-4">
                <div>
                    <p class="font-mono text-[10px] tracking-[0.14em] uppercase text-muted-mono" x-text="lightbox?.category"></p>
                    <h3 class="font-serif text-2xl font-semibold text-ink leading-tight" x-text="lightbox?.name"></h3>
                    <p class="text-xs text-muted-mono mt-1" x-text="lightbox?.description"></p>
                </div>
                <p class="font-mono text-sm font-semibold text-burgundy shrink-0 tabular-nums" x-text="lightbox?.price"></p>
            </div>
        </div>
    </div>
</section>

{{-- 3. Section #ruang-area --}}
<section id="ruang-area" class="scroll-mt-24 border-t border-[#241A15]/10">
    <div class="max-w-7xl mx-auto px-5 sm:px-8 py-14 sm:py-16 space-y-8">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
            <div>
                <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy mb-1.5">Ruang &amp; Area</p>
                <h2 class="font-serif text-3xl sm:text-4xl text-ink leading-tight">
                    Empat zona, <span class="italic text-burgundy">satu suasana.</span>
                </h2>
            </div>
            <a href="{{ route('customer.booking') }}" class="min-h-11 inline-flex items-center text-xs font-semibold text-burgundy hover:underline">
                Cek ketersediaan ruangan
            </a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5"
             x-data="briseAreaStagger()"
             x-init="init()">
            @foreach ($areas as $index => $area)
                <article data-area-card
                         data-idx="{{ $index }}"
                         class="group will-change-transform rounded-2xl overflow-hidden bg-ivory border border-[#241A15]/10 shadow-xs hover:border-khaki flex flex-col">
                    <div class="relative aspect-[4/3] overflow-hidden bg-gradient-to-br {{ $area['gradient'] }} flex items-end p-4">
                        <img src="{{ $area['image'] }}"
                             alt="{{ $area['title'] }}"
                             width="640"
                             height="480"
                             loading="lazy"
                             class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                        <div class="absolute inset-0 bg-gradient-to-t from-[#1B130F]/55 via-transparent to-transparent pointer-events-none"></div>
                        <span class="relative z-10 px-2.5 py-1 rounded-full bg-[#FAF7F1]/95 text-ink font-mono text-[10px] tracking-[0.1em] uppercase">
                            {{ $area['code'] }}
                        </span>
                    </div>
                    <div class="p-4 space-y-1.5 flex-1">
                        <h3 class="font-serif text-xl font-semibold text-ink">{{ $area['title'] }}</h3>
                        <p class="text-xs text-muted-mono leading-relaxed">{{ $area['desc'] }}</p>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</section>

{{-- 4. Section 3-Panel Burgundy Tile Strip --}}
<section class="border-t border-[#241A15]/10">
    <div class="max-w-7xl mx-auto px-5 sm:px-8 py-14 sm:py-16">
        <div class="grid grid-cols-1 md:grid-cols-3 rounded-2xl overflow-hidden border border-[#241A15]/10">
            <div class="relative min-h-[220px] md:min-h-[300px] bg-sand/50">
                @if ($stripLeftPhoto && $stripLeftPhoto['url'])
                    <img src="{{ $stripLeftPhoto['url'] }}"
                         alt="{{ $stripLeftPhoto['name'] }}"
                         width="480"
                         height="360"
                         loading="lazy"
                         class="w-full h-full object-cover">
                    <div class="absolute inset-0 bg-gradient-to-t from-[#1B130F]/65 via-transparent to-transparent"></div>
                    <span class="absolute bottom-3 left-4 font-mono text-[10px] tracking-[0.12em] uppercase text-[#F6F1E7]">
                        {{ $stripLeftPhoto['name'] }}
                    </span>
                @endif
            </div>

            <div class="bg-burgundy-tile text-[#F6F1E7] p-7 sm:p-8 flex flex-col justify-center space-y-5">
                <p class="font-mono text-[10px] tracking-[0.16em] uppercase text-khaki">Alur Booking &amp; Kerja Sama</p>
                <div class="space-y-4">
                    <div class="flex items-start gap-3">
                        <span class="font-mono text-[11px] bg-[#F6F1E7]/15 px-2 py-0.5 rounded shrink-0 mt-0.5">Tanpa Login</span>
                        <div>
                            <p class="font-semibold text-sm">Isi Form &amp; Email Aktif</p>
                            <p class="text-xs text-[#F6F1E7]/85">Cukup masukkan email aktif Anda tanpa perlu membuat akun.</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3 border-t border-[#F6F1E7]/15 pt-3.5">
                        <span class="font-mono text-[11px] bg-[#F6F1E7]/15 px-2 py-0.5 rounded shrink-0 mt-0.5">10 Menit</span>
                        <div>
                            <p class="font-semibold text-sm">Konfirmasi Booking via Email</p>
                            <p class="text-xs text-[#F6F1E7]/85">Ruangan tersedia langsung dicatat AI Agentic; konfirmasi melalui email dalam 10 menit.</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3 border-t border-[#F6F1E7]/15 pt-3.5">
                        <span class="font-mono text-[11px] bg-[#F6F1E7]/15 px-2 py-0.5 rounded shrink-0 mt-0.5">2x24 Jam</span>
                        <div>
                            <p class="font-semibold text-sm">Kerja Sama Disetujui Pemilik</p>
                            <p class="text-xs text-[#F6F1E7]/85">Email konfirmasi 2x24 jam dikirim otomatis setelah proposal disetujui Pemilik.</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="relative min-h-[220px] md:min-h-[300px] bg-sand/50">
                @if ($stripRightPhoto && $stripRightPhoto['url'])
                    <img src="{{ $stripRightPhoto['url'] }}"
                         alt="{{ $stripRightPhoto['name'] }}"
                         width="480"
                         height="360"
                         loading="lazy"
                         class="w-full h-full object-cover">
                    <div class="absolute inset-0 bg-gradient-to-t from-[#1B130F]/65 via-transparent to-transparent"></div>
                    <span class="absolute bottom-3 left-4 font-mono text-[10px] tracking-[0.12em] uppercase text-[#F6F1E7]">
                        {{ $stripRightPhoto['name'] }}
                    </span>
                @endif
            </div>
        </div>
    </div>
</section>

{{-- 5. Banner Split 50/50 Dark --}}
<section class="grid grid-cols-1 md:grid-cols-2">
    <a href="{{ route('customer.booking') }}"
       class="group relative min-h-[240px] sm:min-h-[280px] overflow-hidden flex items-center justify-center p-8 text-center">
        @if ($ctaLeftPhoto && $ctaLeftPhoto['url'])
            <img src="{{ $ctaLeftPhoto['url'] }}"
                 alt="Booking Tempat BRISE"
                 width="720"
                 height="400"
                 loading="lazy"
                 class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
        @endif
        <div class="absolute inset-0 bg-[#1B130F]/70 group-hover:bg-burgundy/80 transition-colors duration-300"></div>
        <div class="relative z-10 space-y-2 text-[#F6F1E7]">
            <p class="font-mono text-[10px] tracking-[0.18em] uppercase text-khaki">Booking Ruangan</p>
            <h2 class="font-serif text-3xl sm:text-4xl">Kunci Meja &amp; Ruangan</h2>
            <p class="text-xs text-[#F6F1E7]/85 pt-1">Pilih area, jam, dan menu pendamping</p>
        </div>
    </a>

    <a href="{{ route('customer.partnership') }}"
       class="group relative min-h-[240px] sm:min-h-[280px] overflow-hidden flex items-center justify-center p-8 text-center border-t md:border-t-0 md:border-l border-[#F6F1E7]/15">
        @if ($ctaRightPhoto && $ctaRightPhoto['url'])
            <img src="{{ $ctaRightPhoto['url'] }}"
                 alt="Kerja Sama Acara BRISE"
                 width="720"
                 height="400"
                 loading="lazy"
                 class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
        @endif
        <div class="absolute inset-0 bg-[#1B130F]/75 group-hover:bg-burgundy-dark/85 transition-colors duration-300"></div>
        <div class="relative z-10 space-y-2 text-[#F6F1E7]">
            <p class="font-mono text-[10px] tracking-[0.18em] uppercase text-khaki">Kolaborasi Acara</p>
            <h2 class="font-serif text-3xl sm:text-4xl">Diskusi &amp; Pengajuan Kerja Sama</h2>
            <p class="text-xs text-[#F6F1E7]/85 pt-1">Unggah proposal komunitas atau acara kampus</p>
        </div>
    </a>
</section>
@endsection

@push('scripts')
<script>
    window.briseCardDeck = function (initialItems) {
        const items = Array.isArray(initialItems) ? initialItems : [];
        const prefersReduced = typeof window !== 'undefined'
            && window.matchMedia
            && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        return {
            items,
            index: 0,
            isHovered: false,
            isAnimating: false,
            isExiting: false,
            skipTransition: false,
            reducedMotion: prefersReduced,

            get total() {
                return this.items.length;
            },

            visibleCards() {
                const count = Math.min(3, this.total);
                const stack = [];
                for (let offset = count - 1; offset >= 0; offset--) {
                    const idx = (this.index + offset) % this.total;
                    const item = this.items[idx];
                    stack.push({
                        key: (item.slug ? item.slug + '-' + idx : 'card-' + idx),
                        item,
                        offset,
                        counter: idx + 1,
                    });
                }
                return stack;
            },

            cardStyle(offset) {
                const transition = this.skipTransition
                    ? 'none'
                    : (this.reducedMotion
                        ? 'opacity 140ms ease'
                        : 'transform 240ms cubic-bezier(0.22, 1, 0.36, 1), opacity 240ms cubic-bezier(0.22, 1, 0.36, 1)');

                const hoverLift = this.isHovered && !this.isExiting && !this.reducedMotion;

                if (offset === 0) {
                    if (this.isExiting) {
                        return this.reducedMotion
                            ? `transform: translate3d(0px, 0px, 0); opacity: 0; transition: ${transition};`
                            : `transform: translate3d(72px, 0, 0) rotate(2deg); opacity: 0; transition: ${transition};`;
                    }
                    const ty = hoverLift ? -2 : 0;
                    const scale = hoverLift ? 1.005 : 1;
                    return `transform: translate3d(0px, ${ty}px, 0) scale(${scale}); opacity: 1; transition: ${transition};`;
                }

                const progress = this.isExiting ? 1 : 0;
                if (offset === 1) {
                    const baseTx = hoverLift ? 16 : 10;
                    const baseTy = hoverLift ? 6 : 8;
                    const baseRot = hoverLift ? 4 : 2.5;
                    const baseScale = hoverLift ? 0.975 : 0.97;
                    return `transform: translate3d(${(baseTx * (1 - progress)).toFixed(2)}px, ${(baseTy * (1 - progress)).toFixed(2)}px, 0) rotate(${(baseRot * (1 - progress)).toFixed(2)}deg) scale(${(baseScale + (1 - baseScale) * progress).toFixed(4)}); opacity: 1; transition: ${transition};`;
                }

                const baseTx = hoverLift ? -14 : -8;
                const baseTy = hoverLift ? 11 : 13;
                const baseRot = hoverLift ? -3.5 : -2;
                const baseScale = hoverLift ? 0.945 : 0.94;
                return `transform: translate3d(${(baseTx + (10 - baseTx) * progress).toFixed(2)}px, ${(baseTy + (8 - baseTy) * progress).toFixed(2)}px, 0) rotate(${(baseRot + (2.5 - baseRot) * progress).toFixed(2)}deg) scale(${(baseScale + (0.97 - baseScale) * progress).toFixed(4)}); opacity: 0.9; transition: ${transition};`;
            },

            next() {
                if (this.isAnimating || this.total <= 1) return;
                this.isAnimating = true;
                this.isExiting = true;
                const duration = this.reducedMotion ? 140 : 240;
                setTimeout(() => {
                    this.skipTransition = true;
                    this.index = (this.index + 1) % this.total;
                    this.isExiting = false;
                    requestAnimationFrame(() => {
                        requestAnimationFrame(() => {
                            this.skipTransition = false;
                            this.isAnimating = false;
                        });
                    });
                }, duration);
            },

            prev() {
                if (this.isAnimating || this.total <= 1) return;
                this.isAnimating = true;
                this.skipTransition = true;
                this.index = (this.index - 1 + this.total) % this.total;
                this.isExiting = false;
                requestAnimationFrame(() => {
                    requestAnimationFrame(() => {
                        this.skipTransition = false;
                        this.isAnimating = false;
                    });
                });
            },
        };
    };

    window.briseMenuSplitScroll = function () {
        const prefersReduced = typeof window !== 'undefined'
            && window.matchMedia
            && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        return {
            shown: prefersReduced,
            pending: false,
            rafId: null,
            scrollHandler: null,
            resizeHandler: null,
            layoutHandler: null,

            init() {
                if (prefersReduced) {
                    this.applyState(true, false);
                    return;
                }

                const schedule = () => {
                    if (this.pending) return;
                    this.pending = true;
                    this.rafId = requestAnimationFrame(() => {
                        this.pending = false;
                        this.evaluate();
                    });
                };

                this.scrollHandler = schedule;
                this.resizeHandler = schedule;
                this.layoutHandler = (event) => {
                    const forceShow = Boolean(event?.detail?.forceShow);
                    this.$nextTick(() => {
                        if (forceShow) {
                            this.shown = true;
                            this.applyState(true, true);
                        } else {
                            this.evaluate();
                        }
                    });
                };

                window.addEventListener('scroll', this.scrollHandler, { passive: true });
                window.addEventListener('resize', this.resizeHandler, { passive: true });
                window.addEventListener('brise-menu-layout-change', this.layoutHandler);

                this.$nextTick(() => {
                    this.evaluate(true);
                });
            },

            destroy() {
                if (this.rafId) cancelAnimationFrame(this.rafId);
                if (this.scrollHandler) window.removeEventListener('scroll', this.scrollHandler);
                if (this.resizeHandler) window.removeEventListener('resize', this.resizeHandler);
                if (this.layoutHandler) window.removeEventListener('brise-menu-layout-change', this.layoutHandler);
            },

            evaluate(isInitial = false) {
                const rect = this.$el.getBoundingClientRect();
                const vh = window.innerHeight || 800;

                // Deeper threshold: wait until the grid is well into the viewport so all cards enter together in full view
                const enterReady = rect.top <= vh * 0.44 && rect.bottom >= vh * 0.14;
                const exitFar = rect.top > vh * 0.76 || rect.bottom < vh * 0.08;

                if (!this.shown && enterReady) {
                    this.shown = true;
                    this.applyState(true, !isInitial);
                } else if (this.shown && exitFar) {
                    this.shown = false;
                    this.applyState(false, !isInitial);
                } else if (isInitial) {
                    this.applyState(this.shown, false);
                }
            },

            applyState(visible, animate = true) {
                const cards = this.$el.querySelectorAll('[data-split-card]');
                if (!cards.length) return;

                const isDesktop = window.innerWidth >= 1024;
                cards.forEach((card) => {
                    const idx = parseInt(card.getAttribute('data-idx') || '0', 10);
                    let dir = -1;
                    let maxShift = 48;

                    if (isDesktop) {
                        const col = idx % 4;
                        dir = col < 2 ? -1 : 1;
                        maxShift = (col === 0 || col === 3) ? 84 : 52;
                    } else {
                        const col = idx % 2;
                        dir = col === 0 ? -1 : 1;
                        maxShift = 46;
                    }

                    card.style.transition = animate
                        ? 'transform 560ms cubic-bezier(0.22, 1, 0.36, 1), opacity 420ms ease, border-color 200ms ease'
                        : 'none';
                    card.style.transitionDelay = '0ms';

                    if (visible) {
                        card.style.transform = 'translate3d(0, 0, 0) scale(1) rotate(0deg)';
                        card.style.opacity = '1';
                        card.style.pointerEvents = 'auto';
                    } else {
                        card.style.transform = `translate3d(${dir * maxShift}px, 0, 0) scale(0.95) rotate(${dir * 1.2}deg)`;
                        card.style.opacity = '0';
                        card.style.pointerEvents = 'none';
                    }
                });
            },
        };
    };

    window.briseAreaStagger = function () {
        const prefersReduced = typeof window !== 'undefined'
            && window.matchMedia
            && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        return {
            shown: prefersReduced,
            pending: false,
            rafId: null,
            scrollHandler: null,
            resizeHandler: null,

            init() {
                if (prefersReduced) {
                    this.applyState(true, false);
                    return;
                }

                const schedule = () => {
                    if (this.pending) return;
                    this.pending = true;
                    this.rafId = requestAnimationFrame(() => {
                        this.pending = false;
                        this.evaluate();
                    });
                };

                this.scrollHandler = schedule;
                this.resizeHandler = schedule;

                window.addEventListener('scroll', this.scrollHandler, { passive: true });
                window.addEventListener('resize', this.resizeHandler, { passive: true });

                this.$nextTick(() => this.evaluate(true));
            },

            destroy() {
                if (this.rafId) cancelAnimationFrame(this.rafId);
                if (this.scrollHandler) window.removeEventListener('scroll', this.scrollHandler);
                if (this.resizeHandler) window.removeEventListener('resize', this.resizeHandler);
            },

            evaluate(isInitial = false) {
                const rect = this.$el.getBoundingClientRect();
                const vh = window.innerHeight || 800;

                // Matches #menu-pilihan feel: wait until grid sits clearly in viewport, then reveal one-by-one from below
                const enterReady = rect.top <= vh * 0.62 && rect.bottom >= vh * 0.14;
                const exitFar = rect.top > vh * 0.86 || rect.bottom < vh * 0.08;

                if (!this.shown && enterReady) {
                    this.shown = true;
                    this.applyState(true, !isInitial);
                } else if (this.shown && exitFar) {
                    this.shown = false;
                    this.applyState(false, !isInitial);
                } else if (isInitial) {
                    this.applyState(this.shown, false);
                }
            },

            applyState(visible, animate = true) {
                const cards = this.$el.querySelectorAll('[data-area-card]');
                if (!cards.length) return;

                cards.forEach((card) => {
                    const idx = parseInt(card.getAttribute('data-idx') || '0', 10);
                    const delay = visible ? idx * 110 : 0;

                    card.style.transition = animate
                        ? 'transform 560ms cubic-bezier(0.22, 1, 0.36, 1), opacity 420ms ease, border-color 200ms ease'
                        : 'none';
                    card.style.transitionDelay = `${delay}ms`;

                    if (visible) {
                        card.style.transform = 'translate3d(0, 0, 0) scale(1)';
                        card.style.opacity = '1';
                        card.style.pointerEvents = 'auto';
                    } else {
                        card.style.transform = 'translate3d(0, 48px, 0) scale(0.96)';
                        card.style.opacity = '0';
                        card.style.pointerEvents = 'none';
                    }
                });
            },
        };
    };
</script>
@endpush
