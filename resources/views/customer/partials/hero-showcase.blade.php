{{-- Hero: Clean Editorial Barista Pouring Love Latte Art + Rotating Typography Ring + Parallax Coffee Beans --}}
<section id="hero-utama"
         aria-label="Hero BRISE Coffee & Eatery dengan animasi barista menuang latte art hati"
         class="relative z-10 isolate w-full lg:min-h-[145vh]"
         x-data="briseBaristaStage()"
         x-init="init()"
         @pointermove="onHeroPointerMove($event)"
         @pointerleave="onHeroPointerLeave()">

    {{-- Sticky Desktop Stage --}}
    <div class="relative w-full min-h-[calc(100vh-4rem)] lg:sticky lg:top-16 lg:h-[calc(100vh-4rem)] flex flex-col justify-between overflow-x-clip">

        {{-- Layer 0: Subtle Full-Bleed Architectural Café Wall Backdrop (Parallax Depth) --}}
        <svg aria-hidden="true"
             viewBox="0 0 1600 620"
             preserveAspectRatio="xMidYMax slice"
             :style="backdropParallaxStyle"
             class="pointer-events-none absolute inset-0 w-full h-full opacity-[0.16] select-none -z-10 will-change-transform">
            <g fill="none" stroke="#241A15" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <line x1="74" y1="0" x2="74" y2="112"/>
                <path d="M40 136 C40 112 108 112 108 136 Z" fill="#EFE7D8"/>
                <line x1="1265" y1="0" x2="1265" y2="70"/>
                <path d="M1230 94 C1230 70 1300 70 1300 94 Z" fill="#EFE7D8"/>
                <line x1="1505" y1="0" x2="1505" y2="108"/>
                <path d="M1470 132 C1470 108 1540 108 1540 132 Z" fill="#EFE7D8"/>

                <rect x="1250" y="346" width="310" height="11" rx="4" fill="#C9B294"/>
                <rect x="1282" y="294" width="28" height="52" rx="5" fill="#6B1D23" opacity="0.45"/>
                <rect x="1326" y="306" width="34" height="40" rx="4" fill="#FFFDFA"/>
                <rect x="1376" y="296" width="40" height="50" rx="5" fill="#EFE7D8"/>

                <g transform="translate(1320, 468)">
                    <rect x="0" y="0" width="144" height="78" rx="10" fill="#FFFDFA"/>
                    <rect x="14" y="14" width="116" height="24" rx="4" fill="#EFE7D8"/>
                    <rect x="34" y="38" width="22" height="18" rx="2" fill="#241A15" opacity="0.3"/>
                    <rect x="88" y="38" width="22" height="18" rx="2" fill="#241A15" opacity="0.3"/>
                    <rect x="18" y="-18" width="22" height="18" rx="3" fill="#FFFDFA"/>
                    <rect x="48" y="-18" width="22" height="18" rx="3" fill="#FFFDFA"/>
                </g>
            </g>
        </svg>

        {{-- Orbiting Roasted Coffee Beans in Hero Margins (Mouse + Scroll Parallax) --}}
        <svg aria-hidden="true"
             :style="heroBeanLeftStyle"
             viewBox="0 0 64 64"
             class="pointer-events-none hidden xl:block absolute top-14 left-6 w-11 h-11 opacity-75 will-change-transform">
            <g transform="translate(32, 32)">
                <ellipse cx="0" cy="0" rx="17" ry="11.5" fill="#4F2C17" stroke="#241A15" stroke-width="2"/>
                <path d="M-11 0 C-3 -5.5 3 5.5 11 0" fill="none" stroke="#C9B294" stroke-width="2" stroke-linecap="round"/>
            </g>
        </svg>
        <svg aria-hidden="true"
             :style="heroBeanRightStyle"
             viewBox="0 0 76 76"
             class="pointer-events-none hidden xl:block absolute bottom-20 right-6 w-14 h-14 opacity-75 will-change-transform">
            <g transform="translate(26, 28) rotate(-22)">
                <ellipse cx="0" cy="0" rx="13" ry="8.5" fill="#5E341C" stroke="#241A15" stroke-width="1.8"/>
                <path d="M-8 0 C-2 -4 2 4 8 0" fill="none" stroke="#C9B294" stroke-width="1.6" stroke-linecap="round"/>
            </g>
            <g transform="translate(50, 50) rotate(30)">
                <ellipse cx="0" cy="0" rx="10" ry="7" fill="#3B2112" stroke="#241A15" stroke-width="1.8"/>
                <path d="M-6 0 C-2 3 2 -3 6 0" fill="none" stroke="#C9B294" stroke-width="1.4" stroke-linecap="round"/>
            </g>
        </svg>

        {{-- Main Hero Content Grid --}}
        <div class="relative z-10 flex-1 max-w-7xl w-full mx-auto px-5 sm:px-8 pt-8 sm:pt-10 lg:pt-12 flex flex-col lg:grid lg:grid-cols-12 lg:gap-8 items-end">

            {{-- Left Column (5 cols): Clean, Uncluttered Editorial Copy + AI Barista + Jump to Menu & Booking --}}
            <div class="w-full lg:col-span-5 space-y-6 pb-8 lg:pb-12 lg:self-center">
                {{-- Kinetic Headline with Subtle Horizontal Scroll Drift --}}
                <div class="space-y-2 will-change-transform" :style="headlineDriftStyle">
                    <p class="brise-anim-reveal font-serif italic text-xl sm:text-2xl text-burgundy tracking-wide" style="animation-delay: 80ms;">
                        Breathe, Relax, Enjoy.
                    </p>
                    <h1 class="brise-anim-reveal font-serif text-[2.7rem] sm:text-5xl lg:text-[3.85rem] leading-[1.03] tracking-[-0.02em] text-ink font-medium" style="animation-delay: 160ms;">
                        Ruang hangat untuk <span class="italic text-burgundy">kopi &amp; cerita.</span>
                    </h1>
                </div>

                <p class="brise-anim-reveal text-sm sm:text-base text-muted-mono max-w-lg leading-relaxed" style="animation-delay: 240ms;">
                    Temukan racikan kopi dan pastry sesuai suasana hati lewat AI Barista, nikmati seduhan hangat kami, atau kunci meja favorit Anda di BRISE Jember.
                </p>

                {{-- AI Barista Prompt Bar --}}
                <form method="GET" action="{{ route('customer.menu-ai') }}"
                      class="brise-anim-reveal bg-ivory/95 backdrop-blur-xs rounded-2xl border border-[#241A15]/15 p-2 shadow-sm focus-within:border-burgundy/60 transition-all flex flex-col sm:flex-row gap-2"
                      style="animation-delay: 320ms;">
                    <label for="hero-menu-query" class="sr-only">Ceritakan kopi atau camilan yang Anda inginkan</label>
                    <input id="hero-menu-query"
                           name="q"
                           type="text"
                           placeholder="Mau kopi atau camilan apa hari ini?"
                           class="flex-1 min-h-11 bg-transparent rounded-xl px-3.5 py-2 text-sm text-ink placeholder:text-muted-mono/75 focus:outline-none">
                    <button type="submit"
                            class="min-h-11 px-5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-sm font-semibold tracking-wide transition-colors shrink-0 inline-flex items-center justify-center gap-1.5">
                        <span>Tanya AI Barista</span>
                        <span aria-hidden="true">&rarr;</span>
                    </button>
                </form>

                {{-- Clean Dual Action Row: Jump to Menu Section + Booking Tempat --}}
                <div class="brise-anim-reveal flex flex-wrap items-center gap-3 pt-1" style="animation-delay: 400ms;">
                    <a href="#menu-pilihan"
                       class="group inline-flex items-center gap-2 min-h-11 px-6 rounded-full border border-[#241A15]/20 bg-ivory/95 text-ink hover:border-burgundy hover:text-burgundy text-sm font-semibold tracking-wide shadow-2xs transition-colors">
                        <span>Lihat Menu</span>
                        <svg class="w-4 h-4 transition-transform duration-200 group-hover:translate-y-0.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </a>

                    <a href="{{ route('customer.booking') }}"
                       class="group inline-flex items-center gap-2 min-h-11 px-6 rounded-full bg-[#241A15] text-[#FAF7F1] hover:bg-burgundy text-sm font-semibold tracking-wide transition-colors">
                        <span>Booking Tempat</span>
                        <span class="transition-transform group-hover:translate-x-0.5" aria-hidden="true">&rarr;</span>
                    </a>
                </div>
            </div>

            {{-- Right Column (7 cols): Eye-Tracking Barista + Clean Love Latte Cup with Scroll-Rotating Ring --}}
            <div class="w-full lg:col-span-7 relative flex flex-col items-center lg:items-end justify-end">
                <div class="relative w-full max-w-2xl lg:max-w-none">

                    {{-- Layer 2: Pristine Close-Up Love Latte Cup + Scroll-Linked Circular Typography Ring (Zero Extra Text) --}}
                    <div :style="cupStageStyle"
                         class="relative sm:absolute sm:top-6 sm:right-6 lg:right-4 z-20 flex flex-col items-center mb-6 sm:mb-0 will-change-transform">
                        <div class="relative w-[196px] h-[196px] sm:w-[216px] sm:h-[216px] lg:w-[232px] lg:h-[232px] flex items-center justify-center">
                            {{-- Scroll-Linked Rotating Circular Bistro Typography Halo --}}
                            <svg aria-hidden="true"
                                 viewBox="0 0 300 300"
                                 :style="ringRotateStyle"
                                 class="pointer-events-none absolute -inset-6 w-[calc(100%+3rem)] h-[calc(100%+3rem)] will-change-transform">
                                <defs>
                                    <path id="brise-cup-halo-path" d="M 150, 150 m -136, 0 a 136,136 0 1,1 272,0 a 136,136 0 1,1 -272,0"/>
                                </defs>
                                <circle cx="150" cy="150" r="122" fill="none" stroke="#6B1D23" stroke-width="1.2" stroke-dasharray="5 7" opacity="0.38"/>
                                <text fill="#6E6259" font-family="JetBrains Mono, monospace" font-size="9.5" font-weight="600" letter-spacing="3.5">
                                    <textPath href="#brise-cup-halo-path" startOffset="0%">
                                        BRISE COFFEE &amp; EATERY &middot; BREATHE, RELAX, ENJOY &middot; JEMBER &middot;
                                    </textPath>
                                </text>
                            </svg>

                            {{-- Porcelain Cup Handle --}}
                            <div aria-hidden="true"
                                 class="absolute -right-5 top-[56%] -translate-y-1/2 w-9 h-12 rounded-r-full border-[6px] border-[#241A15] bg-[#FFFDFA] shadow-md -z-10"></div>

                            {{-- Outer Ceramic Rim holding crisp Love Latte Art Canvas --}}
                            <div class="relative w-full h-full rounded-full bg-gradient-to-br from-[#FFFDFA] via-[#F6F1E7] to-[#E5D8C5] p-2.5 shadow-2xl border-[2.5px] border-[#241A15]">
                                <canvas x-ref="fluidCanvas"
                                        width="240"
                                        height="240"
                                        role="img"
                                        aria-label="Close-up latte art hati espresso BRISE yang terbentuk saat barista menuangkan susu"
                                        class="w-full h-full rounded-full block"></canvas>
                            </div>

                            {{-- Sparkle Accents (spaced cleanly outside circular text ring) --}}
                            <svg x-ref="sparkles"
                                 aria-hidden="true"
                                 opacity="0"
                                 viewBox="0 0 320 320"
                                 class="pointer-events-none absolute -inset-10 w-[calc(100%+5rem)] h-[calc(100%+5rem)]">
                                <path d="M294 74 L298 84 L308 88 L298 92 L294 102 L290 92 L280 88 L290 84 Z" fill="#6B1D23"/>
                                <path d="M24 52 L27 59 L34 62 L27 65 L24 72 L21 65 L14 62 L21 59 Z" fill="#C9B294"/>
                                <path d="M268 28 L270 33 L275 35 L270 37 L268 42 L266 37 L261 35 L266 33 Z" fill="#6B1D23"/>
                            </svg>
                        </div>
                    </div>

                    {{-- Layer 1: Eye-Tracking Editorial Barista & Counter SVG --}}
                    <svg x-ref="svg"
                         :style="baristaSvgStyle"
                         viewBox="175 -16 660 412"
                         role="img"
                         aria-labelledby="hero-barista-title hero-barista-desc"
                         class="w-full h-auto max-h-[66vh] sm:max-h-[74vh] select-none overflow-visible block will-change-transform">
                        <title id="hero-barista-title">Barista BRISE menuang latte art hati</title>
                        <desc id="hero-barista-desc">Ilustrasi editorial barista BRISE yang mengikuti gerak kursor dan menuangkan latte art hati secara langsung.</desc>

                        <defs>
                            <radialGradient id="brise-lamp-cone" cx="50%" cy="0%" r="80%">
                                <stop offset="0%" stop-color="#E5C89E" stop-opacity="0.42"/>
                                <stop offset="65%" stop-color="#C9B294" stop-opacity="0.14"/>
                                <stop offset="100%" stop-color="#F6F1E7" stop-opacity="0"/>
                            </radialGradient>
                            <linearGradient id="brise-apron-grad" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="#7D232A"/>
                                <stop offset="55%" stop-color="#6B1D23"/>
                                <stop offset="100%" stop-color="#4A1217"/>
                            </linearGradient>
                            <linearGradient id="brise-shirt-grad" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="#3B2F28"/>
                                <stop offset="100%" stop-color="#221914"/>
                            </linearGradient>
                            <linearGradient id="brise-skin-grad" x1="0%" y1="0%" x2="0%" y2="100%">
                                <stop offset="0%" stop-color="#F7D2B6"/>
                                <stop offset="100%" stop-color="#EAC09E"/>
                            </linearGradient>
                            <linearGradient id="brise-pitcher-metal" x1="0%" y1="0%" x2="100%" y2="0%">
                                <stop offset="0%" stop-color="#DFD7CC"/>
                                <stop offset="38%" stop-color="#FFFDFA"/>
                                <stop offset="72%" stop-color="#EDE6DC"/>
                                <stop offset="100%" stop-color="#BEB3A4"/>
                            </linearGradient>
                            <linearGradient id="brise-milk-flow" x1="0%" y1="0%" x2="0%" y2="100%">
                                <stop offset="0%" stop-color="#FFFDFA"/>
                                <stop offset="100%" stop-color="#EFE3D0"/>
                            </linearGradient>
                            <linearGradient id="brise-cup-porcelain" x1="0%" y1="0%" x2="100%" y2="0%">
                                <stop offset="0%" stop-color="#F3ECE0"/>
                                <stop offset="45%" stop-color="#FFFDFA"/>
                                <stop offset="100%" stop-color="#E5D9C7"/>
                            </linearGradient>
                        </defs>

                        <g class="brise-lamp-sway" pointer-events="none">
                            <polygon points="346,38 474,38 594,394 218,394" fill="url(#brise-lamp-cone)"/>
                            <line x1="410" y1="-20" x2="410" y2="14" stroke="#241A15" stroke-width="2.2" opacity="0.55"/>
                            <path d="M362 38 C362 12 458 12 458 38 Z" fill="#EFE7D8" stroke="#241A15" stroke-width="2.2" stroke-linejoin="round"/>
                            <path d="M372 38 C372 22 448 22 448 38 Z" fill="#C9B294" opacity="0.35"/>
                            <ellipse cx="410" cy="38" rx="16" ry="5.5" fill="#FFFDFA" opacity="0.9"/>
                        </g>

                        <g transform="translate(18, 0)" stroke="#241A15" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M206 356 C194 334 185 326 179 331 C183 346 192 356 200 360" fill="#5D7D5B"/>
                            <path d="M214 356 C225 332 235 324 241 331 C237 346 226 356 218 360" fill="#466344"/>
                            <path d="M210 356 C206 328 210 314 214 316 C218 326 216 346 212 356" fill="#70916D"/>
                            <path d="M192 358 L230 358 L224 394 L198 394 Z" fill="#C9B294"/>
                            <line x1="196" y1="366" x2="226" y2="366" stroke="#241A15" stroke-width="1.4" opacity="0.35"/>
                        </g>

                        <g x-ref="baristaBody" stroke="#241A15" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M294 264 C264 282 252 324 256 364 C260 374 280 378 294 370 L306 312"
                                  fill="url(#brise-shirt-grad)"/>
                            <path d="M258 364 C252 380 264 392 280 388 C292 384 298 370 292 362 Z"
                                  fill="url(#brise-skin-grad)"/>

                            <path x-ref="pourArm"
                                  d="M 398 258 C 430 274 456 284 474 258"
                                  fill="none" stroke="#241A15" stroke-width="31" stroke-linecap="round"/>
                            <path x-ref="pourArmFill"
                                  d="M 398 258 C 430 274 456 284 474 258"
                                  fill="none" stroke="#312620" stroke-width="26" stroke-linecap="round"/>

                            <path d="M286 394 L286 274 C286 244 316 232 350 232 C384 232 414 244 414 274 L414 394 Z"
                                  fill="url(#brise-shirt-grad)"/>

                            <path d="M312 240 L312 278 L296 394 L404 394 L388 278 L388 240 Z"
                                  fill="url(#brise-apron-grad)"/>
                            <path d="M318 240 L322 280" fill="none" stroke="#C9B294" stroke-width="5.5"/>
                            <path d="M382 240 L378 280" fill="none" stroke="#C9B294" stroke-width="5.5"/>
                            <circle cx="322" cy="280" r="2.8" fill="#EFE7D8" stroke="#241A15" stroke-width="1.4"/>
                            <circle cx="378" cy="280" r="2.8" fill="#EFE7D8" stroke="#241A15" stroke-width="1.4"/>
                            <path d="M306 322 L394 322" fill="none" stroke="#C9B294" stroke-width="4"/>
                            <rect x="330" y="338" width="40" height="30" rx="5" fill="#54151A" stroke="#C9B294" stroke-width="1.8"/>
                            <text x="350" y="357" text-anchor="middle" font-family="Plus Jakarta Sans, sans-serif" font-size="8" font-weight="800" letter-spacing="1" fill="#C9B294" stroke="none">BRISE</text>
                            <path d="M316 286 L384 286" fill="none" stroke="#F6F1E7" stroke-width="1.4" stroke-dasharray="4 5" opacity="0.5"/>

                            <path d="M335 212 L335 244 C335 252 365 252 365 244 L365 212 Z" fill="url(#brise-skin-grad)"/>

                            <g x-ref="baristaHead">
                                <ellipse cx="294" cy="176" rx="10" ry="12" fill="url(#brise-skin-grad)"/>
                                <ellipse cx="406" cy="176" rx="10" ry="12" fill="url(#brise-skin-grad)"/>
                                <path d="M298 158 C296 122 320 106 350 106 C380 106 404 122 402 158 L400 184 C398 214 378 228 350 228 C322 228 302 214 300 184 Z"
                                      fill="url(#brise-skin-grad)"/>

                                <path d="M294 162 C288 134 298 106 324 98 C334 86 358 84 372 94 C398 92 414 118 408 158 C400 144 388 138 376 144 C368 130 350 130 340 144 C326 136 308 142 294 162 Z"
                                      fill="#241A15"/>
                                <path d="M318 108 C332 102 346 102 356 106" fill="none" stroke="#C9B294" stroke-width="1.8" opacity="0.35"/>

                                <ellipse cx="320" cy="188" rx="10" ry="5.5" fill="#D9837A" stroke="none" opacity="0.4"/>
                                <ellipse cx="380" cy="188" rx="10" ry="5.5" fill="#D9837A" stroke="none" opacity="0.4"/>

                                <path d="M318 155 C324 151 332 151 338 155" fill="none" stroke="#241A15" stroke-width="2.6"/>
                                <path d="M362 155 C368 151 376 151 382 155" fill="none" stroke="#241A15" stroke-width="2.6"/>

                                <g x-ref="eyesOpen">
                                    <ellipse cx="328" cy="171" rx="7.5" ry="6.2" fill="#FFFDFA" stroke="#241A15" stroke-width="1.6"/>
                                    <ellipse cx="372" cy="171" rx="7.5" ry="6.2" fill="#FFFDFA" stroke="#241A15" stroke-width="1.6"/>
                                    <g x-ref="eyePupils">
                                        <circle cx="328" cy="171" r="3.6" fill="#241A15" stroke="none"/>
                                        <circle cx="372" cy="171" r="3.6" fill="#241A15" stroke="none"/>
                                        <circle cx="329.3" cy="169.7" r="1.2" fill="#FFFDFA" stroke="none"/>
                                        <circle cx="373.3" cy="169.7" r="1.2" fill="#FFFDFA" stroke="none"/>
                                    </g>
                                </g>
                                <g x-ref="eyesHappy" opacity="0">
                                    <path d="M321 173 Q328 164 335 173" fill="none" stroke="#241A15" stroke-width="2.8"/>
                                    <path d="M365 173 Q372 164 379 173" fill="none" stroke="#241A15" stroke-width="2.8"/>
                                </g>

                                <path d="M350 174 L348 186 C350 189 354 188 355 185" fill="none" stroke="#241A15" stroke-width="2.2"/>
                                <path d="M336 196 C342 208 358 208 364 196" fill="#FFFDFA" stroke="#241A15" stroke-width="2.4"/>
                            </g>
                        </g>

                        <path x-ref="milkStream"
                              d=""
                              fill="url(#brise-milk-flow)"
                              stroke="#241A15"
                              stroke-width="1.3"
                              stroke-linejoin="round"
                              opacity="0"/>

                        <g x-ref="pourSplashes" opacity="0" fill="#FFFDFA" stroke="#241A15" stroke-width="1">
                            <circle cx="536" cy="322" r="2.8"/>
                            <circle cx="576" cy="318" r="2.4"/>
                            <circle cx="556" cy="313" r="1.9"/>
                        </g>

                        <g x-ref="pitcherRig" transform="translate(496, 234) rotate(-12)">
                            <path d="M-24 -18 C-48 -18 -50 16 -24 20"
                                  fill="none" stroke="#241A15" stroke-width="9" stroke-linecap="round"/>
                            <path d="M-24 -18 C-48 -18 -50 16 -24 20"
                                  fill="none" stroke="#EDE6DC" stroke-width="4.2" stroke-linecap="round"/>
                            <path d="M-24 -22 L18 -22 L44 -22 L28 -8 L24 30 C24 36 -20 36 -20 30 Z"
                                  fill="url(#brise-pitcher-metal)" stroke="#241A15" stroke-width="2.4" stroke-linejoin="round"/>
                            <path d="M-19 -22 L38 -22" stroke="#FFFDFA" stroke-width="2.6" stroke-linecap="round"/>
                            <path d="M-8 -12 L-6 24" stroke="#FFFDFA" stroke-width="4" stroke-linecap="round" opacity="0.8"/>
                            <path d="M-40 -10 C-48 -6 -48 16 -36 20 C-26 22 -18 16 -20 6 C-22 -2 -30 -10 -40 -10 Z"
                                  fill="url(#brise-skin-grad)" stroke="#241A15" stroke-width="2.3"/>
                        </g>

                        <g fill="#5A331D" stroke="#241A15" stroke-width="1.8" stroke-linecap="round">
                            <g transform="translate(454, 386) rotate(-18)">
                                <ellipse cx="0" cy="0" rx="8" ry="5.5"/>
                                <path d="M-5 0 C-1 -3 1 3 5 0" fill="none" stroke="#C9B294" stroke-width="1.2"/>
                            </g>
                            <g transform="translate(472, 388) rotate(16)">
                                <ellipse cx="0" cy="0" rx="7" ry="5"/>
                                <path d="M-4 0 C-1 2 1 -2 4 0" fill="none" stroke="#C9B294" stroke-width="1.2"/>
                            </g>
                        </g>

                        <g stroke="#241A15" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M486 382 C486 393 624 393 624 382 C618 375 492 375 486 382 Z"
                                  fill="#EFE7D8"/>
                            <path d="M600 336 C624 334 626 368 596 368"
                                  fill="none" stroke="#241A15" stroke-width="10"/>
                            <path d="M600 336 C624 334 626 368 596 368"
                                  fill="none" stroke="#FFFDFA" stroke-width="4.5"/>
                            <path d="M503 328 L607 328 C605 374 584 386 555 386 C526 386 505 374 503 328 Z"
                                  fill="url(#brise-cup-porcelain)"/>
                            <text x="555" y="362"
                                  text-anchor="middle"
                                  font-family="Plus Jakarta Sans, sans-serif"
                                  font-size="11"
                                  font-weight="800"
                                  letter-spacing="1.4"
                                  fill="#6B1D23"
                                  stroke="none">BRISE.</text>
                            <ellipse cx="555" cy="328" rx="52" ry="12" fill="#5A331D"/>
                            <ellipse x-ref="sideCupFoam" cx="555" cy="328" rx="16" ry="4" fill="#F8EFE2" stroke="none" opacity="0.24"/>
                        </g>

                        <g fill="none" stroke="#241A15" stroke-width="2" stroke-linecap="round" opacity="0.34">
                            <path class="brise-steam-1" d="M536 308 C528 294 544 282 536 266"/>
                            <path class="brise-steam-2" d="M558 304 C550 288 566 276 558 258"/>
                            <path class="brise-steam-3" d="M578 309 C572 296 586 286 579 272"/>
                        </g>

                        <g fill="none" stroke="#6B1D23" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" opacity="0.65" class="hidden sm:inline">
                            <path d="M614 316 C656 296 672 272 680 242" stroke-dasharray="6 6"/>
                            <path d="M673 249 L681 240 L685 253"/>
                        </g>
                    </svg>
                </div>
            </div>
        </div>

        {{-- Grounded Full-Bleed Wooden Bistro Counter Top + Live Scroll Progress Hairline --}}
        <div class="relative z-20 w-full shrink-0">
            <div class="w-full h-5 sm:h-6 bg-gradient-to-b from-[#D8BF9E] via-[#C9B294] to-[#B4946E] border-y-[2.5px] border-[#241A15] relative overflow-hidden">
                <div class="hidden lg:block absolute bottom-0 left-0 h-[3px] bg-burgundy transition-none"
                     :style="'width: ' + Math.round(scrollCurr * 100) + '%'"></div>
            </div>
        </div>
    </div>
</section>
