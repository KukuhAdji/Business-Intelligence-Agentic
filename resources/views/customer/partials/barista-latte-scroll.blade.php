{{-- Opsi B: Full-Bleed Illustrated Café Hero (To The Point + Non-Sticky Scroll-Driven Latte Art Heart) --}}
<section id="hero-utama"
         aria-label="Hero BRISE Coffee & Eatery dengan animasi barista menuang latte art hati"
         class="relative isolate w-full min-h-[calc(100vh-4rem)] flex flex-col justify-between overflow-x-clip border-b border-[#241A15]/10"
         x-data="briseLatteHero()"
         x-init="init()">

    {{-- Full-Bleed Subtle Café Backdrop (spans edge-to-edge behind Hero copy & barista) --}}
    <svg aria-hidden="true"
         viewBox="0 0 1600 620"
         preserveAspectRatio="xMidYMax slice"
         class="pointer-events-none absolute inset-0 w-full h-full opacity-[0.22] select-none -z-10">
        <g fill="none" stroke="#241A15" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            {{-- Hanging pendant lamps across ceiling (spaced clear of left eyebrow text) --}}
            <line x1="70" y1="0" x2="70" y2="128"/>
            <path d="M32 154 C32 128 108 128 108 154 Z" fill="#EFE7D8"/>
            <line x1="940" y1="0" x2="940" y2="62"/>
            <path d="M902 88 C902 64 978 64 978 88 Z" fill="#EFE7D8"/>
            <line x1="1260" y1="0" x2="1260" y2="74"/>
            <path d="M1222 100 C1222 76 1298 76 1298 100 Z" fill="#EFE7D8"/>
            <line x1="1500" y1="0" x2="1500" y2="112"/>
            <path d="M1462 138 C1462 114 1538 114 1538 138 Z" fill="#EFE7D8"/>

            {{-- Left side subtle café wall shelves (kept light behind text) --}}
            <g opacity="0.55">
                <rect x="40" y="378" width="240" height="10" rx="4" fill="#C9B294"/>
                <rect x="64" y="336" width="30" height="42" rx="4" fill="#FFFDFA"/>
                <rect x="108" y="344" width="26" height="34" rx="4" fill="#EFE7D8"/>
                <circle cx="164" cy="360" r="16" fill="#EFE7D8"/>
                <path d="M156 346 C154 330 162 322 166 324 C166 334 162 342 160 346" fill="#5D7D5B"/>
            </g>

            {{-- Right side café wall: shelf, jars, espresso machine silhouette --}}
            <rect x="1240" y="348" width="320" height="12" rx="4" fill="#C9B294"/>
            <path d="M1268 348 L1274 316 L1302 316 L1308 348 Z" fill="#FFFDFA"/>
            <path d="M1274 316 L1278 294 L1298 294 L1302 316 Z" fill="#EFE7D8"/>
            <rect x="1332" y="290" width="28" height="58" rx="6" fill="#6B1D23" opacity="0.38"/>
            <rect x="1376" y="304" width="36" height="44" rx="4" fill="#FFFDFA"/>
            <rect x="1428" y="294" width="44" height="54" rx="5" fill="#EFE7D8"/>

            {{-- Espresso machine doodle on right counter edge --}}
            <g transform="translate(1320, 466)">
                <rect x="0" y="0" width="144" height="78" rx="10" fill="#FFFDFA"/>
                <rect x="14" y="14" width="116" height="24" rx="4" fill="#EFE7D8"/>
                <rect x="34" y="38" width="22" height="18" rx="2" fill="#241A15" opacity="0.3"/>
                <rect x="88" y="38" width="22" height="18" rx="2" fill="#241A15" opacity="0.3"/>
                <rect x="18" y="-18" width="22" height="18" rx="3" fill="#FFFDFA"/>
                <rect x="48" y="-18" width="22" height="18" rx="3" fill="#FFFDFA"/>
            </g>

            {{-- Faint hanging sign top-right --}}
            <rect x="1394" y="182" width="142" height="54" rx="6" fill="#241A15" opacity="0.22"/>
            <line x1="1414" y1="202" x2="1514" y2="202"/>
            <line x1="1428" y1="218" x2="1500" y2="218"/>
        </g>
    </svg>

    {{-- Main Hero Content Grid (Above the fold, immediate access to AI Barista & Booking) --}}
    <div class="relative z-10 flex-1 max-w-7xl w-full mx-auto px-5 sm:px-8 pt-8 sm:pt-10 lg:pt-12 flex flex-col lg:grid lg:grid-cols-12 lg:gap-6 items-end">

        {{-- Left Column: Primary Copy, AI Barista Search, CTAs --}}
        <div class="w-full lg:col-span-5 space-y-5 sm:space-y-6 pb-8 lg:pb-14 lg:self-center">
            <p class="font-mono text-[11px] tracking-[0.16em] uppercase text-burgundy">
                Jl. Kalimantan, Jember &middot; Coffee &amp; Eatery
            </p>

            <h1 class="font-serif text-[2.5rem] sm:text-5xl lg:text-[3.75rem] leading-[1.06] tracking-[-0.02em] text-ink">
                Ruang hangat untuk <span class="italic text-burgundy">kopi &amp; cerita.</span>
            </h1>

            <p class="text-sm sm:text-base text-muted-mono max-w-lg leading-relaxed">
                Temukan racikan kopi dan camilan sesuai selera Anda lewat AI Barista, kunci jadwal ruangan secara langsung, atau ajukan kolaborasi acara komunitas di BRISE Jember.
            </p>

            {{-- Bilah Pencari Referensi Menu AI --}}
            <form method="GET" action="{{ route('customer.menu-ai') }}"
                  class="bg-ivory/95 backdrop-blur-xs rounded-2xl border border-[#241A15]/14 p-2 shadow-xs flex flex-col sm:flex-row gap-2">
                <label for="hero-menu-query" class="sr-only">Ceritakan kopi atau camilan yang Anda inginkan</label>
                <input id="hero-menu-query"
                       name="q"
                       type="text"
                       placeholder="Ceritakan kopi atau camilan yang Anda inginkan..."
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
                   class="inline-flex items-center justify-center min-h-11 px-6 rounded-full border border-[#241A15]/25 text-ink hover:border-burgundy hover:text-burgundy bg-ivory/95 text-sm font-medium tracking-wide transition-colors">
                    Ajukan Kerja Sama
                </a>
            </div>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 pt-1">
                <p class="font-mono text-[11px] text-muted-mono">
                    Buka: Sen-Kam &amp; Min 08.00-01.00 WIB &middot; Jum-Sab 09.00-02.00 WIB
                </p>
            </div>
        </div>

        {{-- Right Column: Bold Oversized Barista Pouring Latte Art Heart + Raised Inset Close-Up --}}
        <div class="w-full lg:col-span-7 flex items-end justify-center lg:justify-end">
            <svg x-ref="svg"
                 viewBox="192 -14 686 408"
                 role="img"
                 aria-labelledby="hero-barista-title hero-barista-desc"
                 class="w-full max-w-2xl lg:max-w-none lg:w-[118%] lg:-mr-12 h-auto max-h-[80vh] select-none overflow-visible block">
                <title id="hero-barista-title">Barista BRISE menuang latte art hati</title>
                <desc id="hero-barista-desc">Ilustrasi vektor barista ramah menuangkan susu ke cangkir espresso membentuk latte art motif hati saat halaman digulir.</desc>

                <defs>
                    <clipPath id="brise-hero-inset-clip">
                        <circle cx="744" cy="146" r="95"/>
                    </clipPath>
                    <radialGradient id="brise-hero-lamp-glow" cx="50%" cy="0%" r="75%">
                        <stop offset="0%" stop-color="#E5C89E" stop-opacity="0.34"/>
                        <stop offset="100%" stop-color="#F6F1E7" stop-opacity="0"/>
                    </radialGradient>
                    <radialGradient id="brise-hero-crema-grad" cx="48%" cy="46%" r="58%">
                        <stop offset="0%" stop-color="#8A5536"/>
                        <stop offset="68%" stop-color="#6A3E24"/>
                        <stop offset="100%" stop-color="#4A2916"/>
                    </radialGradient>
                    <linearGradient id="brise-hero-pitcher-grad" x1="0%" y1="0%" x2="100%" y2="0%">
                        <stop offset="0%" stop-color="#E7E1D8"/>
                        <stop offset="48%" stop-color="#FAF7F2"/>
                        <stop offset="100%" stop-color="#C9C0B4"/>
                    </linearGradient>
                    <linearGradient id="brise-hero-milk-grad" x1="0%" y1="0%" x2="0%" y2="100%">
                        <stop offset="0%" stop-color="#FFFDFA"/>
                        <stop offset="100%" stop-color="#F1E5D3"/>
                    </linearGradient>
                </defs>

                {{-- Warm pendant lamp directly above barista & cup with soft light cone --}}
                <g pointer-events="none">
                    <polygon points="344,36 476,36 584,380 226,380" fill="url(#brise-hero-lamp-glow)"/>
                    <line x1="410" y1="-20" x2="410" y2="14" stroke="#241A15" stroke-width="2.6" opacity="0.45"/>
                    <path d="M362 36 C362 12 458 12 458 36 Z" fill="#EFE7D8" stroke="#241A15" stroke-width="2.6" stroke-linejoin="round" opacity="0.65"/>
                    <ellipse cx="410" cy="36" rx="14" ry="5" fill="#FFFDFA" opacity="0.8"/>
                </g>

                {{-- Potted plant accent snug left of barista --}}
                <g transform="translate(22, 0)" stroke="#241A15" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M206 356 C194 336 186 328 180 332 C184 346 192 356 200 360" fill="#5D7D5B"/>
                    <path d="M214 356 C224 334 234 326 240 332 C236 346 226 356 218 360" fill="#4B6849"/>
                    <path d="M210 356 C206 330 210 316 214 318 C218 328 216 346 212 356" fill="#6F8F6C"/>
                    <path d="M192 358 L230 358 L224 394 L198 394 Z" fill="#C9B294"/>
                </g>

                {{-- ========== BARISTA CHARACTER ========== --}}
                <g stroke="#241A15" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M294 264 C264 282 252 324 256 364 C260 374 280 378 294 370 L306 312"
                          fill="#2E2520"/>
                    <path d="M258 364 C252 380 264 392 280 388 C292 384 298 370 292 362 Z"
                          fill="#F4C7A6"/>

                    <g>
                        <path d="M402 260 C432 272 454 292 472 284 C486 278 494 266 490 256"
                              fill="none" stroke="#241A15" stroke-width="34" stroke-linecap="round"/>
                        <path d="M402 260 C432 272 454 292 472 284 C486 278 494 266 490 256"
                              fill="none" stroke="#2E2520" stroke-width="27" stroke-linecap="round"/>
                    </g>

                    <path d="M286 394 L286 274 C286 244 316 232 350 232 C384 232 414 244 414 274 L414 394 Z"
                          fill="#2E2520"/>

                    <path d="M312 240 L312 278 L296 394 L404 394 L388 278 L388 240 Z"
                          fill="#6B1D23"/>
                    <path d="M318 240 L322 280" fill="none" stroke="#C9B294" stroke-width="6"/>
                    <path d="M382 240 L378 280" fill="none" stroke="#C9B294" stroke-width="6"/>
                    <path d="M306 322 L394 322" fill="none" stroke="#C9B294" stroke-width="4.5"/>
                    <rect x="330" y="338" width="40" height="30" rx="5" fill="#54151A" stroke="#C9B294" stroke-width="2"/>
                    <path d="M316 286 L384 286" fill="none" stroke="#F6F1E7" stroke-width="1.6" stroke-dasharray="5 5" opacity="0.55"/>

                    <path d="M335 212 L335 244 C335 252 365 252 365 244 L365 212 Z"
                          fill="#F4C7A6"/>

                    <ellipse cx="294" cy="176" rx="11" ry="13" fill="#F4C7A6"/>
                    <ellipse cx="406" cy="176" rx="11" ry="13" fill="#F4C7A6"/>

                    <path d="M298 158 C296 122 320 106 350 106 C380 106 404 122 402 158 L400 184 C398 214 378 228 350 228 C322 228 302 214 300 184 Z"
                          fill="#F4C7A6"/>

                    <path d="M294 162 C288 134 298 106 324 98 C334 86 358 84 372 94 C398 92 414 118 408 158 C400 144 388 138 376 144 C368 130 350 130 340 144 C326 136 308 142 294 162 Z"
                          fill="#241A15"/>
                    <path d="M318 108 C332 102 346 102 356 106" fill="none" stroke="#F6F1E7" stroke-width="1.8" opacity="0.22"/>

                    <ellipse cx="320" cy="188" rx="11" ry="6.5" fill="#E38B82" stroke="none" opacity="0.58"/>
                    <ellipse cx="380" cy="188" rx="11" ry="6.5" fill="#E38B82" stroke="none" opacity="0.58"/>

                    <path d="M318 156 C324 152 332 152 338 156" fill="none" stroke="#241A15" stroke-width="3"/>
                    <path d="M362 156 C368 152 376 152 382 156" fill="none" stroke="#241A15" stroke-width="3"/>

                    <g x-ref="eyesOpen">
                        <circle cx="328" cy="171" r="4.2" fill="#241A15" stroke="none"/>
                        <circle cx="372" cy="171" r="4.2" fill="#241A15" stroke="none"/>
                        <circle cx="329.4" cy="169.6" r="1.3" fill="#FFFDFA" stroke="none"/>
                        <circle cx="373.4" cy="169.6" r="1.3" fill="#FFFDFA" stroke="none"/>
                    </g>
                    <g x-ref="eyesHappy" opacity="0">
                        <path d="M321 173 Q328 164 335 173" fill="none" stroke="#241A15" stroke-width="3.2"/>
                        <path d="M365 173 Q372 164 379 173" fill="none" stroke="#241A15" stroke-width="3.2"/>
                    </g>

                    <path d="M350 174 L348 186 C350 189 354 188 355 185" fill="none" stroke="#241A15" stroke-width="2.6"/>
                    <path d="M336 196 C342 208 358 208 364 196" fill="#FFFDFA" stroke="#241A15" stroke-width="3"/>
                </g>

                {{-- Dynamic milk stream --}}
                <path x-ref="milkStream"
                      d=""
                      fill="url(#brise-hero-milk-grad)"
                      stroke="#241A15"
                      stroke-width="1.6"
                      stroke-linejoin="round"
                      opacity="0"/>

                <g x-ref="pourSplashes" opacity="0" fill="#FFFDFA" stroke="#241A15" stroke-width="1.2">
                    <circle cx="536" cy="322" r="3"/>
                    <circle cx="576" cy="318" r="2.6"/>
                    <circle cx="556" cy="313" r="2.1"/>
                </g>

                {{-- Milk pitcher & hand rig --}}
                <g x-ref="pitcherRig" transform="translate(502, 232) rotate(-8)">
                    <path d="M-24 -18 C-48 -18 -50 16 -24 20"
                          fill="none" stroke="#241A15" stroke-width="10" stroke-linecap="round"/>
                    <path d="M-24 -18 C-48 -18 -50 16 -24 20"
                          fill="none" stroke="#E7E1D8" stroke-width="4.5" stroke-linecap="round"/>
                    <path d="M-24 -22 L18 -22 L44 -22 L28 -8 L24 30 C24 36 -20 36 -20 30 Z"
                          fill="url(#brise-hero-pitcher-grad)" stroke="#241A15" stroke-width="3" stroke-linejoin="round"/>
                    <path d="M-19 -22 L38 -22" stroke="#FFFDFA" stroke-width="3" stroke-linecap="round"/>
                    <path d="M-10 -12 L-8 24" stroke="#FFFDFA" stroke-width="3.5" stroke-linecap="round" opacity="0.75"/>
                    <path d="M-40 -10 C-48 -6 -48 16 -36 20 C-26 22 -18 16 -20 6 C-22 -2 -30 -10 -40 -10 Z"
                          fill="#F4C7A6" stroke="#241A15" stroke-width="2.8"/>
                </g>

                {{-- Coffee beans near cup --}}
                <g fill="#5A331D" stroke="#241A15" stroke-width="2" stroke-linecap="round">
                    <g transform="translate(454, 386) rotate(-18)">
                        <ellipse cx="0" cy="0" rx="8" ry="5.5"/>
                        <path d="M-5 0 C-1 -3 1 3 5 0" fill="none" stroke="#C9B294" stroke-width="1.2"/>
                    </g>
                    <g transform="translate(472, 388) rotate(16)">
                        <ellipse cx="0" cy="0" rx="7" ry="5"/>
                        <path d="M-4 0 C-1 2 1 -2 4 0" fill="none" stroke="#C9B294" stroke-width="1.2"/>
                    </g>
                </g>

                {{-- Coffee cup on saucer --}}
                <g stroke="#241A15" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M486 382 C486 393 624 393 624 382 C618 375 492 375 486 382 Z"
                          fill="#EFE7D8"/>
                    <path d="M600 336 C624 334 626 368 596 368"
                          fill="none" stroke="#241A15" stroke-width="11"/>
                    <path d="M600 336 C624 334 626 368 596 368"
                          fill="none" stroke="#FFFDFA" stroke-width="5"/>
                    <path d="M503 328 L607 328 C605 374 584 386 555 386 C526 386 505 374 503 328 Z"
                          fill="#FFFDFA"/>
                    <text x="555" y="362"
                          text-anchor="middle"
                          font-family="Plus Jakarta Sans, sans-serif"
                          font-size="11"
                          font-weight="800"
                          letter-spacing="1.4"
                          fill="#6B1D23"
                          stroke="none">BRISE.</text>
                    <ellipse cx="555" cy="328" rx="52" ry="12" fill="#5A331D"/>
                    <ellipse x-ref="sideCupFoam" cx="555" cy="328" rx="18" ry="4.5" fill="#F8EFE2" stroke="none" opacity="0.25"/>
                </g>

                {{-- Steam --}}
                <g fill="none" stroke="#241A15" stroke-width="2.2" stroke-linecap="round" opacity="0.34">
                    <path class="brise-steam-1" d="M536 308 C528 294 544 282 536 266"/>
                    <path class="brise-steam-2" d="M558 304 C550 288 566 276 558 258"/>
                    <path class="brise-steam-3" d="M578 309 C572 296 586 286 579 272"/>
                </g>

                {{-- Graceful dashed arrow curving up to raised inset close-up --}}
                <g fill="none" stroke="#241A15" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" opacity="0.82">
                    <path d="M614 316 C654 294 670 264 676 232" stroke-dasharray="7 6"/>
                    <path d="M668 240 L677 230 L681 244"/>
                </g>

                {{-- Raised & Enlarged Inset Close-Up Circle (Top-down Latte Art Heart) --}}
                <g>
                    <circle cx="748" cy="152" r="106" fill="#241A15" opacity="0.09"/>
                    <path d="M834 180 C868 192 858 228 824 212"
                          fill="none" stroke="#241A15" stroke-width="15" stroke-linecap="round"/>
                    <path d="M834 180 C868 192 858 228 824 212"
                          fill="none" stroke="#FFFDFA" stroke-width="8" stroke-linecap="round"/>
                    <circle cx="744" cy="146" r="106" fill="#FFFDFA" stroke="#241A15" stroke-width="3.6"/>
                    <circle cx="744" cy="146" r="117" fill="none" stroke="#6B1D23" stroke-width="2" stroke-dasharray="8 7" opacity="0.45"/>

                    <g clip-path="url(#brise-hero-inset-clip)">
                        <circle cx="744" cy="146" r="95" fill="url(#brise-hero-crema-grad)"/>
                        <circle cx="744" cy="146" r="74" fill="none" stroke="#A66B45" stroke-width="9" opacity="0.18"/>
                        <circle cx="744" cy="146" r="50" fill="none" stroke="#B77E58" stroke-width="6.5" opacity="0.12"/>

                        <circle x-ref="ripple1" cx="744" cy="146" r="18" fill="none" stroke="#F8EFE2" stroke-width="2.2" opacity="0"/>
                        <circle x-ref="ripple2" cx="744" cy="146" r="30" fill="none" stroke="#F8EFE2" stroke-width="1.6" opacity="0"/>

                        <g x-ref="latteHeartOuter" transform="translate(744, 148) scale(0.01)" opacity="0">
                            <path d="M0 48 C-16 37 -61 9 -61 -24 C-61 -48 -41 -63 -21 -63 C-8 -63 0 -52 0 -43 C0 -52 8 -63 21 -63 C41 -63 61 -48 61 -24 C61 9 16 37 0 48 Z"
                                  fill="#EBD8BE" opacity="0.88"/>
                        </g>
                        <g x-ref="latteHeartCore" transform="translate(744, 148) scale(0.01)" opacity="0">
                            <path d="M0 44 C-13 33 -53 7 -53 -22 C-53 -43 -36 -56 -19 -56 C-7 -56 0 -46 0 -38 C0 -46 7 -56 19 -56 C36 -56 53 -43 53 -22 C53 7 13 33 0 44 Z"
                                  fill="#FFFDFA"/>
                        </g>

                        <ellipse x-ref="milkBlob" cx="744" cy="144" rx="15" ry="13" fill="#FFFDFA" opacity="0"/>

                        <path x-ref="pullThrough"
                              d="M744 96 L744 198"
                              stroke="#6A3E24"
                              stroke-width="2.5"
                              stroke-linecap="round"
                              stroke-dasharray="102"
                              stroke-dashoffset="102"
                              opacity="0"/>
                    </g>

                    <g x-ref="sparkles" opacity="0" fill="#6B1D23">
                        <path d="M852 72 L856 83 L867 87 L856 91 L852 102 L848 91 L837 87 L848 83 Z"/>
                        <path d="M642 54 L645 62 L653 65 L645 68 L642 76 L639 68 L631 65 L639 62 Z" fill="#C9B294"/>
                        <path d="M828 40 L830 46 L836 48 L830 50 L828 56 L826 50 L820 48 L826 46 Z"/>
                    </g>

                    <text x="744"
                          y="4"
                          text-anchor="middle"
                          font-family="Cormorant Garamond, Georgia, serif"
                          font-style="italic"
                          font-size="25"
                          font-weight="600"
                          fill="#241A15"
                          x-text="stageLabel">Siap menuang</text>
                    <text x="744"
                          y="23"
                          text-anchor="middle"
                          font-family="JetBrains Mono, monospace"
                          font-size="10"
                          letter-spacing="1.5"
                          fill="#6E6259">CLOSE-UP CANGKIR</text>
                </g>
            </svg>
        </div>
    </div>

    {{-- Full-Bleed Wooden Bar Counter + Burgundy Bar Strip Anchoring the Hero --}}
    <div class="relative z-20 w-full shrink-0">
        <div class="w-full h-5 sm:h-6 bg-gradient-to-b from-[#D8BF9E] to-[#BA9B76] border-y-[3px] border-[#241A15]"></div>
        <div class="w-full bg-burgundy-tile border-b-[3px] border-[#241A15] py-3 px-5">
            <div class="max-w-7xl mx-auto flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3 text-[#F6F1E7]/90">
                    <span class="font-mono text-[10px] tracking-[0.16em] uppercase" x-text="hintText">
                        Scroll untuk menuang latte art
                    </span>
                    <svg class="w-3.5 h-3.5 brise-hint-bounce" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-5-5m5 5l5-5"/>
                    </svg>
                </div>

                <div class="w-36 sm:w-44 h-1 rounded-full bg-[#F6F1E7]/25 overflow-hidden" aria-hidden="true">
                    <div class="h-full rounded-full bg-[#C9B294] transition-none"
                         :style="'width: ' + Math.round(displayProgress * 100) + '%'"></div>
                </div>
            </div>
        </div>
    </div>
</section>

@push('scripts')
<script>
    window.briseLatteHero = function () {
        const prefersReduced = typeof window !== 'undefined'
            && window.matchMedia
            && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        const clamp01 = (v) => Math.max(0, Math.min(1, v));
        const smooth = (t) => t * t * (3 - 2 * t);
        const lerp = (a, b, t) => a + (b - a) * t;
        const mapRange = (v, inMin, inMax) => clamp01((v - inMin) / (inMax - inMin));

        return {
            targetProgress: prefersReduced ? 1 : 0,
            displayProgress: prefersReduced ? 1 : 0,
            rafId: null,
            scrollHandler: null,
            resizeHandler: null,

            get stageLabel() {
                const p = this.displayProgress;
                if (p < 0.14) return 'Siap menuang';
                if (p < 0.42) return 'Tuang pelan...';
                if (p < 0.78) return 'Membentuk hati';
                return 'Siap dinikmati!';
            },

            get hintText() {
                return this.displayProgress >= 0.88
                    ? 'Menu pilihan di bawah'
                    : 'Scroll untuk menuang latte art';
            },

            init() {
                if (prefersReduced) {
                    this.applyFrame(1);
                    return;
                }

                this.scrollHandler = () => this.measure();
                this.resizeHandler = () => this.measure();

                window.addEventListener('scroll', this.scrollHandler, { passive: true });
                window.addEventListener('resize', this.resizeHandler, { passive: true });

                this.measure();
                this.displayProgress = this.targetProgress;
                this.applyFrame(this.displayProgress);

                const tick = () => {
                    const diff = this.targetProgress - this.displayProgress;
                    if (Math.abs(diff) > 0.0008) {
                        this.displayProgress += diff * 0.28;
                        this.applyFrame(this.displayProgress);
                    }
                    this.rafId = requestAnimationFrame(tick);
                };
                this.rafId = requestAnimationFrame(tick);
            },

            destroy() {
                if (this.rafId) cancelAnimationFrame(this.rafId);
                if (this.scrollHandler) window.removeEventListener('scroll', this.scrollHandler);
                if (this.resizeHandler) window.removeEventListener('resize', this.resizeHandler);
            },

            measure() {
                // Non-sticky: completes smoothly across the first ~62% of the hero height
                const travel = Math.max(260, this.$el.offsetHeight * 0.62);
                const scrolled = window.scrollY || window.pageYOffset || 0;
                this.targetProgress = clamp01(scrolled / travel);
            },

            applyFrame(p) {
                const tiltIn = smooth(mapRange(p, 0.03, 0.24));
                const tiltOut = smooth(mapRange(p, 0.80, 0.96));
                const activePour = tiltIn * (1 - tiltOut);

                const wiggle = Math.sin(p * Math.PI * 10) * 1.9 * mapRange(p, 0.28, 0.68) * (1 - mapRange(p, 0.68, 0.82));

                const pitcherX = lerp(496, 514, activePour) + wiggle * 1.1;
                const pitcherY = lerp(236, 250, activePour) - tiltOut * 10;
                const angleDeg = lerp(-10, 36, activePour) + wiggle * 0.6;
                const rad = angleDeg * Math.PI / 180;

                if (this.$refs.pitcherRig) {
                    this.$refs.pitcherRig.setAttribute(
                        'transform',
                        `translate(${pitcherX.toFixed(2)}, ${pitcherY.toFixed(2)}) rotate(${angleDeg.toFixed(2)})`
                    );
                }

                const spoutLocalX = 44;
                const spoutLocalY = -22;
                const spoutX = pitcherX + spoutLocalX * Math.cos(rad) - spoutLocalY * Math.sin(rad);
                const spoutY = pitcherY + spoutLocalX * Math.sin(rad) + spoutLocalY * Math.cos(rad);

                const streamOn = smooth(mapRange(p, 0.12, 0.22)) * (1 - smooth(mapRange(p, 0.76, 0.85)));
                if (this.$refs.milkStream) {
                    if (streamOn > 0.02) {
                        const targetX = 555 + wiggle * 1.6;
                        const targetY = lerp(spoutY, 329, clamp01(streamOn * 1.15));
                        const topW = lerp(1.5, 4.4, streamOn);
                        const botW = lerp(1.2, 6.2, streamOn);
                        const ctrlX = (spoutX + targetX) / 2 + wiggle * 0.8;
                        const ctrlY = (spoutY + targetY) / 2 + 8;

                        const d = [
                            `M ${(spoutX - topW * 0.5).toFixed(2)} ${spoutY.toFixed(2)}`,
                            `Q ${(ctrlX - topW * 0.6).toFixed(2)} ${ctrlY.toFixed(2)} ${(targetX - botW * 0.5).toFixed(2)} ${targetY.toFixed(2)}`,
                            `L ${(targetX + botW * 0.5).toFixed(2)} ${targetY.toFixed(2)}`,
                            `Q ${(ctrlX + topW * 0.6).toFixed(2)} ${ctrlY.toFixed(2)} ${(spoutX + topW * 0.5).toFixed(2)} ${spoutY.toFixed(2)}`,
                            'Z',
                        ].join(' ');

                        this.$refs.milkStream.setAttribute('d', d);
                        this.$refs.milkStream.setAttribute('opacity', streamOn.toFixed(3));
                    } else {
                        this.$refs.milkStream.setAttribute('opacity', '0');
                    }
                }

                if (this.$refs.pourSplashes) {
                    this.$refs.pourSplashes.setAttribute('opacity', (streamOn * 0.9).toFixed(3));
                }

                if (this.$refs.sideCupFoam) {
                    const rx = lerp(16, 42, smooth(mapRange(p, 0.14, 0.80)));
                    const ry = lerp(4, 9.5, smooth(mapRange(p, 0.14, 0.80)));
                    this.$refs.sideCupFoam.setAttribute('rx', rx.toFixed(2));
                    this.$refs.sideCupFoam.setAttribute('ry', ry.toFixed(2));
                    this.$refs.sideCupFoam.setAttribute('opacity', lerp(0.22, 0.92, smooth(mapRange(p, 0.14, 0.80))).toFixed(3));
                }

                const ripplePhase = mapRange(p, 0.14, 0.78);
                if (this.$refs.ripple1) {
                    const r1 = 16 + ((ripplePhase * 2.2) % 1) * 52;
                    this.$refs.ripple1.setAttribute('r', r1.toFixed(1));
                    this.$refs.ripple1.setAttribute('opacity', (streamOn * (1 - ((ripplePhase * 2.2) % 1)) * 0.65).toFixed(3));
                }
                if (this.$refs.ripple2) {
                    const r2 = 16 + (((ripplePhase * 2.2) + 0.5) % 1) * 52;
                    this.$refs.ripple2.setAttribute('r', r2.toFixed(1));
                    this.$refs.ripple2.setAttribute('opacity', (streamOn * (1 - (((ripplePhase * 2.2) + 0.5) % 1)) * 0.45).toFixed(3));
                }

                const blobIn = smooth(mapRange(p, 0.14, 0.32));
                const blobOut = smooth(mapRange(p, 0.38, 0.58));
                if (this.$refs.milkBlob) {
                    const blobScale = lerp(0.4, 1.85, blobIn);
                    this.$refs.milkBlob.setAttribute('rx', (14 * blobScale).toFixed(1));
                    this.$refs.milkBlob.setAttribute('ry', (12 * blobScale).toFixed(1));
                    this.$refs.milkBlob.setAttribute('opacity', (blobIn * (1 - blobOut) * 0.92).toFixed(3));
                }

                const heartProgress = smooth(mapRange(p, 0.32, 0.78));
                const heartScaleOuter = lerp(0.08, 1.06, heartProgress);
                const heartScaleCore = lerp(0.06, 0.98, heartProgress);
                const heartOpacity = smooth(mapRange(p, 0.28, 0.44));
                const heartTilt = wiggle * 1.4;

                if (this.$refs.latteHeartOuter) {
                    this.$refs.latteHeartOuter.setAttribute(
                        'transform',
                        `translate(744, 148) rotate(${heartTilt.toFixed(2)}) scale(${heartScaleOuter.toFixed(3)})`
                    );
                    this.$refs.latteHeartOuter.setAttribute('opacity', heartOpacity.toFixed(3));
                }
                if (this.$refs.latteHeartCore) {
                    this.$refs.latteHeartCore.setAttribute(
                        'transform',
                        `translate(744, 148) rotate(${heartTilt.toFixed(2)}) scale(${heartScaleCore.toFixed(3)})`
                    );
                    this.$refs.latteHeartCore.setAttribute('opacity', heartOpacity.toFixed(3));
                }

                const pullP = smooth(mapRange(p, 0.76, 0.90));
                if (this.$refs.pullThrough) {
                    this.$refs.pullThrough.setAttribute('stroke-dashoffset', (102 * (1 - pullP)).toFixed(1));
                    this.$refs.pullThrough.setAttribute('opacity', (pullP * (1 - smooth(mapRange(p, 0.88, 0.96))) * 0.35).toFixed(3));
                }

                const done = smooth(mapRange(p, 0.78, 0.92));
                if (this.$refs.sparkles) {
                    this.$refs.sparkles.setAttribute('opacity', done.toFixed(3));
                }
                if (this.$refs.eyesOpen && this.$refs.eyesHappy) {
                    this.$refs.eyesOpen.setAttribute('opacity', (1 - done).toFixed(3));
                    this.$refs.eyesHappy.setAttribute('opacity', done.toFixed(3));
                }
            },
        };
    };
</script>
@endpush
