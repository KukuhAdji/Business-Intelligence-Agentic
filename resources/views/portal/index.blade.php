@extends('layouts.portal')

@section('title', 'BRISE. Coffee & Eatery Jember')
@section('editorial', '1')

@php
    $menuDataPath = resource_path('data/portal_menu.json');
    $menuData = file_exists($menuDataPath)
        ? (json_decode((string) file_get_contents($menuDataPath), true) ?? ['highlights' => [], 'catalog' => []])
        : ['highlights' => [], 'catalog' => []];

    $safeAssetUrl = static function (?string $relativePath): ?string {
        if (! $relativePath) {
            return null;
        }
        $normalized = ltrim(str_replace('\\', '/', $relativePath), '/');
        if (! file_exists(public_path($normalized))) {
            return null;
        }
        $encoded = implode('/', array_map('rawurlencode', explode('/', $normalized)));
        return asset($encoded);
    };

    $highlights = collect($menuData['highlights'] ?? [])
        ->map(function (array $item) use ($safeAssetUrl): array {
            $item['url'] = $safeAssetUrl($item['image'] ?? null);
            return $item;
        })
        ->filter(fn (array $item): bool => ! empty($item['url']))
        ->values();

    $catalog = collect($menuData['catalog'] ?? []);

    $highlightCategories = $highlights
        ->map(fn (array $item): array => [
            'slug' => $item['category_slug'] ?? 'menu',
            'label' => $item['category'] ?? 'Menu',
        ])
        ->unique('slug')
        ->values();

    // Pick distinct highlight photos for Hero, Flow Strip, and CTA Split Banner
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

    // Areas with optional local image lookup
    $resolveAreaImage = static function (string $key) use ($safeAssetUrl): ?string {
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            $url = $safeAssetUrl("images/portal/areas/{$key}.{$ext}");
            if ($url !== null) {
                return $url;
            }
        }
        return null;
    };

    $areas = [
        [
            'key' => 'indoor',
            'code' => 'IN-01–04',
            'title' => 'Indoor',
            'desc' => 'Ruang tenang ber-AC untuk kerja santai dan diskusi.',
            'image' => $resolveAreaImage('indoor'),
            'gradient' => 'from-[#3B261E] via-[#54151A] to-[#6B1D23]',
            'icon' => 'indoor',
        ],
        [
            'key' => 'outdoor',
            'code' => 'OUT-01–03',
            'title' => 'Outdoor',
            'desc' => 'Teras terbuka teduh untuk obrolan sore bersama teman.',
            'image' => $resolveAreaImage('outdoor'),
            'gradient' => 'from-[#5A4636] via-[#7A614B] to-[#C9B294]',
            'icon' => 'outdoor',
        ],
        [
            'key' => 'meeting',
            'code' => 'MC-01 · 10 pax',
            'title' => 'Meeting Corner',
            'desc' => 'Sudut rapat tim kecil kapasitas hingga 10 orang.',
            'image' => $resolveAreaImage('meeting'),
            'gradient' => 'from-[#241A15] via-[#3A2820] to-[#6B1D23]',
            'icon' => 'meeting',
        ],
        [
            'key' => 'vip',
            'code' => 'MC-02 · 16 pax',
            'title' => 'Meeting Corner VIP',
            'desc' => 'Ruang privat kapasitas 16 orang untuk agenda khusus.',
            'image' => $resolveAreaImage('vip'),
            'gradient' => 'from-[#4A1217] via-[#6B1D23] to-[#241A15]',
            'icon' => 'vip',
        ],
    ];

    // Build Swipeable Hero Deck: max 8 valid items, round-robin across categories, Almond Croissant first
    $deckMax = 8;
    $deckItems = [];
    $deckBuckets = [];
    foreach ($highlights as $item) {
        $catKey = $item['category_slug'] ?? 'menu';
        $deckBuckets[$catKey][] = [
            'name' => $item['name'] ?? '',
            'slug' => $item['slug'] ?? '',
            'category' => $item['category'] ?? 'Menu',
            'category_slug' => $catKey,
            'price' => $item['price'] ?? null,
            'url' => $item['url'] ?? '',
        ];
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
{{-- 1. Hero Split 2 Columns (Continuous Canvas) --}}
<section class="relative isolate z-0 overflow-x-clip">
    <div class="max-w-7xl mx-auto px-5 sm:px-8 py-12 sm:py-16 lg:py-20">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-center">
            {{-- Left Column --}}
            <div class="lg:col-span-6 space-y-6">
                <p class="inline-flex items-center gap-2 font-mono text-[10px] sm:text-[11px] tracking-[0.16em] uppercase text-burgundy">
                    <span class="w-1.5 h-1.5 rounded-full bg-burgundy"></span>
                    JEMBER &middot; COFFEE, BITES &amp; GOOD VIBES
                </p>

                <h1 class="font-serif text-4xl sm:text-5xl lg:text-[3.75rem] leading-[1.06] tracking-[-0.02em] text-ink">
                    Ruang hangat untuk <span class="italic text-burgundy">kopi &amp; cerita.</span>
                </h1>

                <p class="text-sm sm:text-base text-muted-mono max-w-md leading-relaxed">
                    Pesan meja real-time atau ajukan acara komunitas langsung di BRISE Coffee &amp; Eatery Jember.
                </p>

                <div class="flex flex-wrap items-center gap-3 pt-1">
                    <a href="{{ route('portal.reservasi') }}"
                       class="inline-flex items-center gap-2 px-6 py-3 rounded-full bg-burgundy text-brise-surface hover:bg-burgundy-dark text-sm font-medium tracking-wide transition-colors shadow-xs">
                        <span>Reservasi Meja</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="{{ route('portal.kemitraan') }}"
                       class="inline-flex items-center gap-2 px-6 py-3 rounded-full border border-ink/25 text-ink hover:border-burgundy hover:text-burgundy bg-[#FFFDFA] text-sm font-medium tracking-wide transition-colors">
                        Ajukan Kemitraan
                    </a>
                </div>

                <div class="flex flex-wrap items-center gap-x-3 gap-y-2 pt-1">
                    <p class="font-mono text-[11px] text-muted-mono">
                        Buka: Sen&ndash;Kam &amp; Min 08.00&ndash;01.00 &middot; Jum&ndash;Sab 09.00&ndash;02.00
                    </p>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-brise-surface border border-[#241A15]/10 text-ink font-mono text-[10px] tracking-[0.12em] uppercase shadow-xs">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                        Respon &lt; 30 dtk
                    </span>
                </div>
            </div>

            {{-- Right Column: Clickable Photo Deck --}}
            <div class="lg:col-span-6 flex items-center justify-center lg:justify-end">
                @if (count($deckItems) > 1)
                    <div class="w-full max-w-xl lg:max-w-none"
                         x-data="briseCardDeck(@js($deckItems))"
                         @keydown.left.prevent="prev()"
                         @keydown.right.prevent="next()">
                        {{-- Stacked Card Area --}}
                        <div class="relative isolate aspect-[4/3] lg:aspect-[5/4] mx-2 mb-5 select-none"
                             @pointerenter="if ($event.pointerType === 'mouse') isHovered = true"
                             @pointerleave="isHovered = false">
                            <template x-for="card in visibleCards()" :key="card.key">
                                <div class="absolute inset-0 rounded-2xl overflow-hidden bg-[#241A15]"
                                     :class="{
                                         'z-30 shadow-xl ring-1 ring-[#241A15]/10 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-burgundy focus-visible:ring-offset-2 focus-visible:ring-offset-brise-cream': card.offset === 0,
                                         'z-20 shadow-lg border border-[#241A15]/10 pointer-events-none': card.offset === 1,
                                         'z-10 shadow-md border border-[#241A15]/10 pointer-events-none': card.offset === 2
                                     }"
                                     :role="card.offset === 0 ? 'button' : null"
                                     :tabindex="card.offset === 0 ? 0 : null"
                                     :aria-label="card.offset === 0 ? 'Klik untuk intip menu berikutnya' : null"
                                     :style="cardStyle(card.offset)"
                                     @click="card.offset === 0 && next()"
                                     @keydown.enter.prevent="card.offset === 0 && next()"
                                     @keydown.space.prevent="card.offset === 0 && next()">
                                    <img :src="card.item.url"
                                         :alt="card.item.name"
                                         draggable="false"
                                         class="w-full h-full object-cover select-none pointer-events-none">

                                    <div class="absolute inset-0 bg-gradient-to-t from-[#1B120E]/85 via-[#1B120E]/35 to-transparent pointer-events-none"></div>

                                    {{-- Stack Counter Pill --}}
                                    <div class="absolute top-4 right-4 inline-flex items-center px-3 py-1 rounded-full bg-brise-surface/95 backdrop-blur-sm text-ink font-mono text-[10px] tracking-[0.12em] tabular-nums shadow-sm pointer-events-none"
                                         x-text="card.counter + ' / ' + total"></div>

                                    {{-- Menu Label & Price Pill --}}
                                    <div class="absolute bottom-4 left-4 right-4 flex items-end justify-between gap-3 text-brise-cream pointer-events-none">
                                        <div>
                                            <p class="font-mono text-[10px] tracking-[0.14em] uppercase text-[#F6F1E7]/90"
                                               x-text="card.item.category"></p>
                                            <p class="font-serif text-xl sm:text-2xl leading-tight drop-shadow-sm"
                                               x-text="card.item.name"></p>
                                        </div>
                                        <span x-show="card.item.price"
                                              class="shrink-0 font-mono text-xs bg-[#1B120E]/75 backdrop-blur-sm border border-[#F6F1E7]/15 px-2.5 py-1 rounded-full"
                                              x-text="card.item.price"></span>
                                    </div>
                                </div>
                            </template>
                        </div>

                        {{-- Minimal Click Prompt Pill --}}
                        <div class="flex items-center justify-center pt-1">
                            <button type="button"
                                    @click="next()"
                                    :disabled="isAnimating"
                                    aria-label="Klik untuk intip menu berikutnya"
                                    class="group inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full border border-[#241A15]/15 bg-[#FFFDFA]/90 text-muted-mono hover:border-burgundy/40 hover:text-burgundy disabled:opacity-50 transition-colors motion-reduce:transition-none cursor-pointer">
                                <svg class="w-3.5 h-3.5 shrink-0 transition-transform motion-reduce:transition-none group-hover:scale-110 motion-reduce:group-hover:scale-100"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="1.75"
                                     viewBox="0 0 24 24"
                                     aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.042 21.672 13.684 16.6m0 0-2.51 2.225.569-9.47 5.227 7.917-3.286-.672ZM12 2.25V4.5m5.834.166-1.591 1.591M20.25 10.5H18M7.757 14.743l-1.59 1.59M6 10.5H3.75m4.007-4.243-1.59-1.59"/>
                                </svg>
                                <span class="font-mono text-[10px] tracking-[0.14em] uppercase whitespace-nowrap">
                                    KLIK UNTUK INTIP MENU
                                </span>
                            </button>
                        </div>
                    </div>
                @else
                    @php
                        $singleDeckItem = $deckItems[0] ?? $heroPhoto;
                    @endphp
                    <div class="w-full max-w-xl lg:max-w-none">
                        <div class="relative rounded-2xl overflow-hidden bg-[#241A15] aspect-[4/3] lg:aspect-[5/4] shadow-xl ring-1 ring-[#241A15]/10">
                            @if ($singleDeckItem && $singleDeckItem['url'])
                                <img src="{{ $singleDeckItem['url'] }}"
                                     alt="{{ $singleDeckItem['name'] }}"
                                     draggable="false"
                                     class="w-full h-full object-cover select-none">
                            @else
                                <div class="w-full h-full bg-gradient-to-br from-burgundy via-burgundy-dark to-ink flex items-center justify-center">
                                    <span class="font-sans text-4xl font-extrabold tracking-tight text-brise-cream">BRISE<span class="text-khaki">.</span></span>
                                </div>
                            @endif

                            <div class="absolute inset-0 bg-gradient-to-t from-[#1B120E]/85 via-[#1B120E]/35 to-transparent"></div>

                            @if ($singleDeckItem)
                                <div class="absolute bottom-4 left-4 right-4 flex items-end justify-between gap-3 text-brise-cream">
                                    <div>
                                        <p class="font-mono text-[10px] tracking-[0.14em] uppercase text-[#F6F1E7]/90">{{ $singleDeckItem['category'] }}</p>
                                        <p class="font-serif text-xl sm:text-2xl leading-tight drop-shadow-sm">{{ $singleDeckItem['name'] }}</p>
                                    </div>
                                    @if (! empty($singleDeckItem['price']))
                                        <span class="shrink-0 font-mono text-xs bg-[#1B120E]/75 backdrop-blur-sm border border-[#F6F1E7]/15 px-2.5 py-1 rounded-full">
                                            {{ $singleDeckItem['price'] }}
                                        </span>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</section>

{{-- 2. Section #menu-pilihan (Photo-First Grid + Lightbox + Full Price List Toggle) --}}
<section id="menu-pilihan"
         class="scroll-mt-24 bg-transparent border-t border-[#241A15]/10"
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
             }
         }"
         @keydown.escape.window="lightbox = null">
    <div class="max-w-7xl mx-auto px-5 sm:px-8 py-14 sm:py-16 space-y-8">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
            <div>
                <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy mb-1.5">Menu Pilihan</p>
                <h2 class="font-serif text-3xl sm:text-4xl text-ink leading-tight">
                    Favorit <span class="italic text-burgundy">meja hari ini.</span>
                </h2>
            </div>
            <p class="text-xs sm:text-sm text-muted-mono">
                Coffee &bull; bites &bull; good vibes
            </p>
        </div>

        {{-- Category Filter Tabs --}}
        <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-1">
            <button type="button"
                    @click="selectCategory('all')"
                    :class="activeCategory === 'all' ? 'bg-burgundy text-brise-surface border-burgundy' : 'bg-[#FFFDFA] text-ink/80 border-[#241A15]/10 hover:border-burgundy/50'"
                    class="shrink-0 px-4 py-1.5 rounded-full border text-xs font-medium tracking-wide transition-colors cursor-pointer">
                Semua ({{ $highlights->count() }})
            </button>
            @foreach ($highlightCategories as $cat)
                <button type="button"
                        @click="selectCategory(@js($cat['slug']))"
                        :class="activeCategory === @js($cat['slug']) ? 'bg-burgundy text-brise-surface border-burgundy' : 'bg-[#FFFDFA] text-ink/80 border-[#241A15]/10 hover:border-burgundy/50'"
                        class="shrink-0 px-4 py-1.5 rounded-full border text-xs font-medium tracking-wide transition-colors cursor-pointer">
                    {{ $cat['label'] }}
                </button>
            @endforeach
        </div>

        {{-- 4-Column Desktop / 2-Column Mobile Photo Grid --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
            <template x-for="item in visible" :key="item.slug">
                <article class="group rounded-xl overflow-hidden bg-[#FFFDFA] border border-[#241A15]/10 shadow-xs hover:shadow-sm hover:border-khaki transition-all flex flex-col">
                    <button type="button"
                            @click="lightbox = item"
                            class="relative aspect-square w-full overflow-hidden bg-khaki/20 block text-left cursor-zoom-in">
                        <img :src="item.url"
                             :alt="item.name"
                             loading="lazy"
                             class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                        <span class="absolute top-2.5 left-2.5 px-2.5 py-0.5 rounded-full bg-brise-surface/90 backdrop-blur-sm text-[10px] font-mono tracking-wide text-ink/80"
                              x-text="item.category"></span>
                    </button>
                    <div class="p-3 sm:p-4 flex flex-col justify-between flex-1 gap-1.5">
                        <h3 class="font-medium text-sm text-ink leading-snug line-clamp-2" x-text="item.name"></h3>
                        <p class="font-mono text-xs font-medium text-burgundy" x-text="item.price || '—'"></p>
                    </div>
                </article>
            </template>
        </div>

        {{-- Expand / Collapse Photos & Full Price List Toggles --}}
        <div class="flex flex-wrap items-center justify-center gap-3 pt-2">
            <template x-if="filtered.length > 8">
                <button type="button"
                        @click="expanded = !expanded"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full border border-ink/25 bg-[#FFFDFA] text-ink hover:border-burgundy hover:text-burgundy text-xs font-medium tracking-wide transition-colors cursor-pointer">
                    <span x-text="expanded ? 'Tampilkan Lebih Sedikit' : 'Lihat Semua Foto (' + filtered.length + ')'"></span>
                </button>
            </template>

            <button type="button"
                    @click="showCatalog = !showCatalog"
                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full border border-[#241A15]/10 bg-[#FFFDFA] text-muted-mono hover:text-ink hover:border-ink/30 text-xs font-medium tracking-wide transition-colors cursor-pointer">
                <span x-text="showCatalog ? 'Tutup Daftar Harga' : 'Lihat Daftar Harga Lengkap'"></span>
                <svg class="w-3.5 h-3.5 transition-transform" :class="showCatalog ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                </svg>
            </button>
        </div>

        {{-- Collapsible Compact Price List (Catalog) --}}
        <div x-show="showCatalog"
             x-cloak
             x-transition
             class="pt-4 border-t border-[#241A15]/10">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                @foreach ($catalog as $group)
                    <div class="bg-[#FFFDFA] rounded-xl p-4 sm:p-5 border border-[#241A15]/10 shadow-xs space-y-3">
                        <h3 class="font-serif text-lg font-medium text-ink border-b border-hairline pb-2">
                            {{ $group['category'] }}
                        </h3>
                        <ul class="space-y-1.5">
                            @foreach ($group['items'] as $entry)
                                <li class="flex items-baseline justify-between gap-2 text-xs">
                                    <span class="text-ink/85 leading-snug">{{ $entry['name'] }}</span>
                                    <span class="font-mono text-burgundy shrink-0">{{ $entry['price'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Lightweight Lightbox Modal --}}
    <div x-show="lightbox !== null"
         x-cloak
         x-transition.opacity
         @click.self="lightbox = null"
         role="dialog"
         aria-modal="true"
         class="fixed inset-0 z-50 bg-ink/80 backdrop-blur-sm p-4 sm:p-8 flex items-center justify-center">
        <div x-show="lightbox !== null"
             x-transition
             class="relative max-w-lg w-full bg-brise-surface rounded-2xl overflow-hidden shadow-2xl border border-hairline">
            <button type="button"
                    @click="lightbox = null"
                    aria-label="Tutup pratinjau"
                    class="absolute top-3 right-3 z-10 w-8 h-8 rounded-full bg-ink/70 text-brise-surface hover:bg-burgundy flex items-center justify-center transition-colors cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/>
                </svg>
            </button>
            <div class="aspect-square bg-khaki/20 overflow-hidden">
                <img :src="lightbox?.url" :alt="lightbox?.name" class="w-full h-full object-cover">
            </div>
            <div class="p-4 sm:p-5 flex items-center justify-between gap-4">
                <div>
                    <p class="font-mono text-[10px] tracking-[0.14em] uppercase text-muted-mono" x-text="lightbox?.category"></p>
                    <h3 class="font-serif text-xl text-ink leading-tight" x-text="lightbox?.name"></h3>
                </div>
                <p class="font-mono text-sm font-medium text-burgundy shrink-0" x-text="lightbox?.price || '—'"></p>
            </div>
        </div>
    </div>
</section>

{{-- 3. Section #ruang-area (scroll-mt-24 prevents sticky navbar clipping) --}}
<section id="ruang-area" class="scroll-mt-24 bg-transparent border-t border-[#241A15]/10">
    <div class="max-w-7xl mx-auto px-5 sm:px-8 py-14 sm:py-16 space-y-8">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
            <div>
                <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy mb-1.5">Ruang &amp; Area</p>
                <h2 class="font-serif text-3xl sm:text-4xl text-ink leading-tight">
                    Empat sudut, <span class="italic text-burgundy">satu suasana.</span>
                </h2>
            </div>
            <a href="{{ route('portal.reservasi') }}" class="text-xs font-medium text-burgundy hover:text-burgundy-dark transition-colors">
                Cek ketersediaan meja &rarr;
            </a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            @foreach ($areas as $area)
                <article class="rounded-xl overflow-hidden bg-[#FFFDFA] border border-[#241A15]/10 shadow-xs flex flex-col">
                    <div class="relative aspect-[4/3] overflow-hidden">
                        @if ($area['image'])
                            <img src="{{ $area['image'] }}"
                                 alt="{{ $area['title'] }}"
                                 loading="lazy"
                                 class="w-full h-full object-cover">
                            <div class="absolute inset-0 bg-gradient-to-t from-ink/40 to-transparent"></div>
                        @else
                            <div class="w-full h-full bg-gradient-to-br {{ $area['gradient'] }} flex items-center justify-center">
                                @if ($area['icon'] === 'indoor')
                                    <svg class="w-10 h-10 text-brise-cream/85" fill="none" stroke="currentColor" stroke-width="1.3" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5 12 3l9 7.5M5 9.5V20h14V9.5M9.5 20v-5h5v5"/>
                                    </svg>
                                @elseif ($area['icon'] === 'outdoor')
                                    <svg class="w-10 h-10 text-brise-cream/90" fill="none" stroke="currentColor" stroke-width="1.3" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m0 14v2m9-9h-2M5 12H3m15.36-6.36-1.41 1.41M7.05 16.95l-1.41 1.41m12.72 0-1.41-1.41M7.05 7.05 5.64 5.64M16 12a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z"/>
                                    </svg>
                                @elseif ($area['icon'] === 'meeting')
                                    <svg class="w-10 h-10 text-brise-cream/85" fill="none" stroke="currentColor" stroke-width="1.3" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 11a3 3 0 1 0-6 0 3 3 0 0 0 6 0ZM4 19a4 4 0 0 1 4-4h8a4 4 0 0 1 4 4"/>
                                    </svg>
                                @else
                                    <svg class="w-10 h-10 text-brise-cream/85" fill="none" stroke="currentColor" stroke-width="1.3" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m12 3 2.6 5.27 5.82.85-4.21 4.1.99 5.79L12 16.28l-5.2 2.73.99-5.79-4.21-4.1 5.82-.85L12 3Z"/>
                                    </svg>
                                @endif
                            </div>
                        @endif
                        <span class="absolute top-3 left-3 px-2.5 py-0.5 rounded-full bg-brise-surface/95 text-ink font-mono text-[10px] tracking-[0.1em] uppercase shadow-xs">
                            {{ $area['code'] }}
                        </span>
                    </div>
                    <div class="p-4 space-y-1">
                        <h3 class="font-serif text-xl text-ink">{{ $area['title'] }}</h3>
                        <p class="text-xs text-muted-mono leading-relaxed">{{ $area['desc'] }}</p>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</section>

{{-- 4. Section Alur Reservasi — 3-Panel Horizontal Strip --}}
<section class="bg-transparent border-t border-[#241A15]/10">
    <div class="max-w-7xl mx-auto px-5 sm:px-8 py-14 sm:py-16">
        <div class="grid grid-cols-1 md:grid-cols-3 rounded-2xl overflow-hidden border border-[#241A15]/10 shadow-sm">
            {{-- Left Photo --}}
            <div class="relative min-h-[220px] md:min-h-[300px] bg-khaki/25">
                @if ($stripLeftPhoto && $stripLeftPhoto['url'])
                    <img src="{{ $stripLeftPhoto['url'] }}"
                         alt="{{ $stripLeftPhoto['name'] }}"
                         loading="lazy"
                         class="w-full h-full object-cover">
                    <div class="absolute inset-0 bg-gradient-to-t from-ink/50 via-transparent to-transparent"></div>
                    <span class="absolute bottom-3 left-4 font-mono text-[10px] tracking-[0.12em] uppercase text-brise-cream/90">
                        {{ $stripLeftPhoto['name'] }}
                    </span>
                @endif
            </div>

            {{-- Center Burgundy Tile Panel --}}
            <div class="relative bg-burgundy-tile text-brise-cream p-7 sm:p-8 flex flex-col justify-center space-y-5">
                <p class="relative z-10 font-mono text-[10px] tracking-[0.16em] uppercase text-khaki">Alur Reservasi</p>
                <div class="relative z-10 space-y-4">
                    <div class="flex items-start gap-3">
                        <span class="font-mono text-[11px] bg-brise-cream/15 px-2 py-0.5 rounded shrink-0 mt-0.5">&le; 6 pax</span>
                        <div>
                            <p class="font-medium text-sm">Otomatis</p>
                            <p class="text-xs text-brise-cream/80">Konfirmasi &amp; kode booking instan.</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3 border-t border-brise-cream/15 pt-3.5">
                        <span class="font-mono text-[11px] bg-brise-cream/15 px-2 py-0.5 rounded shrink-0 mt-0.5">7&ndash;15 pax</span>
                        <div>
                            <p class="font-medium text-sm">Approval Manager</p>
                            <p class="text-xs text-brise-cream/80">Penataan meja grup ditinjau singkat.</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3 border-t border-brise-cream/15 pt-3.5">
                        <span class="font-mono text-[11px] bg-brise-cream/15 px-2 py-0.5 rounded shrink-0 mt-0.5">&gt; 15 / VIP</span>
                        <div>
                            <p class="font-medium text-sm">Eskalasi</p>
                            <p class="text-xs text-brise-cream/80">Koordinasi khusus ruang &amp; acara.</p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Right Photo --}}
            <div class="relative min-h-[220px] md:min-h-[300px] bg-khaki/25">
                @if ($stripRightPhoto && $stripRightPhoto['url'])
                    <img src="{{ $stripRightPhoto['url'] }}"
                         alt="{{ $stripRightPhoto['name'] }}"
                         loading="lazy"
                         class="w-full h-full object-cover">
                    <div class="absolute inset-0 bg-gradient-to-t from-ink/50 via-transparent to-transparent"></div>
                    <span class="absolute bottom-3 left-4 font-mono text-[10px] tracking-[0.12em] uppercase text-brise-cream/90">
                        {{ $stripRightPhoto['name'] }}
                    </span>
                @endif
            </div>
        </div>
    </div>
</section>

{{-- 5. Banner CTA Split 50/50 Dark --}}
<section class="grid grid-cols-1 md:grid-cols-2">
    <a href="{{ route('portal.reservasi') }}"
       class="group relative min-h-[240px] sm:min-h-[280px] overflow-hidden flex items-center justify-center p-8 text-center">
        @if ($ctaLeftPhoto && $ctaLeftPhoto['url'])
            <img src="{{ $ctaLeftPhoto['url'] }}"
                 alt="Pesan Meja Cepat"
                 loading="lazy"
                 class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
        @endif
        <div class="absolute inset-0 bg-ink/65 group-hover:bg-burgundy/75 transition-colors duration-300"></div>
        <div class="relative z-10 space-y-2 text-brise-cream">
            <p class="font-mono text-[10px] tracking-[0.18em] uppercase text-khaki">Reservasi Online</p>
            <h2 class="font-serif text-3xl sm:text-4xl">Pesan Meja Cepat</h2>
            <p class="text-xs text-brise-cream/80 pt-1">Pilih area &amp; waktu &rarr;</p>
        </div>
    </a>

    <a href="{{ route('portal.kemitraan') }}"
       class="group relative min-h-[240px] sm:min-h-[280px] overflow-hidden flex items-center justify-center p-8 text-center border-t md:border-t-0 md:border-l border-brise-cream/15">
        @if ($ctaRightPhoto && $ctaRightPhoto['url'])
            <img src="{{ $ctaRightPhoto['url'] }}"
                 alt="Acara & Kemitraan"
                 loading="lazy"
                 class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
        @endif
        <div class="absolute inset-0 bg-ink/70 group-hover:bg-burgundy-dark/80 transition-colors duration-300"></div>
        <div class="relative z-10 space-y-2 text-brise-cream">
            <p class="font-mono text-[10px] tracking-[0.18em] uppercase text-khaki">Kolaborasi</p>
            <h2 class="font-serif text-3xl sm:text-4xl">Acara &amp; Kemitraan</h2>
            <p class="text-xs text-brise-cream/80 pt-1">Ajukan bersama BRISE. &rarr;</p>
        </div>
    </a>
</section>

{{-- Floating Action Button to Reservation Chat --}}
<a href="{{ route('portal.reservasi') }}"
   aria-label="Buka Asisten Reservasi Meja"
   title="Reservasi Meja"
   class="fixed bottom-6 right-6 z-40 w-12 h-12 rounded-full bg-burgundy text-brise-surface hover:bg-burgundy-dark shadow-lg flex items-center justify-center transition-colors">
    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h8M8 14h5m-9 6 2.5-3H18a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v13Z"/>
    </svg>
</a>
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
                        : (offset === 0
                            ? 'transform 240ms cubic-bezier(0.22, 1, 0.36, 1), opacity 240ms cubic-bezier(0.22, 1, 0.36, 1)'
                            : 'transform 240ms cubic-bezier(0.22, 1, 0.36, 1), opacity 240ms cubic-bezier(0.22, 1, 0.36, 1)'));

                const hoverLift = this.isHovered && !this.isExiting && !this.reducedMotion;

                if (offset === 0) {
                    if (this.isExiting) {
                        if (this.reducedMotion) {
                            return `transform: translate3d(0px, 0px, 0) rotate(0deg); opacity: 0; transition: ${transition};`;
                        }
                        return `transform: translate3d(72px, 0, 0) rotate(2deg); opacity: 0; transition: ${transition};`;
                    }
                    if (this.reducedMotion) {
                        return `transform: translate3d(0px, 0px, 0) rotate(0deg); opacity: 1; transition: ${transition};`;
                    }
                    const ty = hoverLift ? -2 : 0;
                    const scale = hoverLift ? 1.005 : 1;
                    return `transform: translate3d(0px, ${ty}px, 0) rotate(0deg) scale(${scale}); opacity: 1; transition: ${transition};`;
                }

                if (this.reducedMotion) {
                    if (offset === 1) {
                        return `transform: translate3d(10px, 8px, 0) rotate(2.5deg) scale(0.97); opacity: 1; transition: ${transition};`;
                    }
                    return `transform: translate3d(-8px, 13px, 0) rotate(-2deg) scale(0.94); opacity: 0.88; transition: ${transition};`;
                }

                const progress = this.isExiting ? 1 : 0;

                if (offset === 1) {
                    const baseTx = hoverLift ? 16 : 10;
                    const baseTy = hoverLift ? 6 : 8;
                    const baseRot = hoverLift ? 4.2 : 2.5;
                    const baseScale = hoverLift ? 0.975 : 0.97;
                    const tx = (baseTx * (1 - progress)).toFixed(2);
                    const ty = (baseTy * (1 - progress)).toFixed(2);
                    const rot = (baseRot * (1 - progress)).toFixed(2);
                    const scale = (baseScale + (1 - baseScale) * progress).toFixed(4);
                    return `transform: translate3d(${tx}px, ${ty}px, 0) rotate(${rot}deg) scale(${scale}); opacity: 1; transition: ${transition};`;
                }

                const baseTx = hoverLift ? -14 : -8;
                const baseTy = hoverLift ? 11 : 13;
                const baseRot = hoverLift ? -3.6 : -2;
                const baseScale = hoverLift ? 0.945 : 0.94;
                const baseOpacity = hoverLift ? 0.94 : 0.88;
                const tx = (baseTx + (10 - baseTx) * progress).toFixed(2);
                const ty = (baseTy + (8 - baseTy) * progress).toFixed(2);
                const rot = (baseRot + (2.5 - baseRot) * progress).toFixed(2);
                const scale = (baseScale + (0.97 - baseScale) * progress).toFixed(4);
                const opacity = (baseOpacity + (1 - baseOpacity) * progress).toFixed(2);
                return `transform: translate3d(${tx}px, ${ty}px, 0) rotate(${rot}deg) scale(${scale}); opacity: ${opacity}; transition: ${transition};`;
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
</script>
@endpush
