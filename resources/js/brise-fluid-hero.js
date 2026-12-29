/**
 * BRISE Coffee & Eatery — Pure Fluid / Top-Down Luxury Editorial Hero Engine (Ide 3 + Ide 4)
 *
 * 1. Full-Bleed Ambient Crema/Silk Wave Canvas behind the entire Hero (zero-click cursor reactive)
 * 2. Oversized Top-Down Porcelain Cup with 160x160 Semi-Lagrangian 2D Fluid Advection:
 *    - Sleek top-down metallic pitcher spout glides in & pours real microfoam into espresso on load
 *    - Zero-click hover across the cup physically swirls, curls & marbles the real foam & crema
 *    - Optional press-drag injects fresh ivory microfoam so visitors can even draw their own latte art
 *    - Zero-click hover over Mood Chips re-pours Heart / 3-Layer Tulip / Artisan Rosetta / Velvet Swirl
 * 3. Zero-Click Sticky Scroll Choreography:
 *    - Scroll-linked saucer typography rotation, cup zoom, kinetic headline drift & orbiting coffee-bean parallax
 * 4. Automatic pause off-screen (0% idle CPU) + prefers-reduced-motion compliance
 */

const prefersReduced = () =>
    typeof window !== 'undefined' &&
    window.matchMedia &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const clamp01 = (v) => Math.max(0, Math.min(1, v));
const clamp = (v, min, max) => Math.max(min, Math.min(max, v));
const smooth = (t) => t * t * (3 - 2 * t);
const lerp = (a, b, t) => a + (b - a) * t;
const mapRange = (v, a, b) => clamp01((v - a) / (b - a));

const SIM_N = 160;
const SIM_HALF = SIM_N * 0.5;
const SIM_R = SIM_N * 0.488;

const COL_FOAM = [255, 253, 250];
const COL_FOAM_WARM = [238, 222, 198];
const COL_CREMA_GOLD = [179, 122, 79];
const COL_CREMA_MID = [116, 68, 38];
const COL_CREMA_DEEP = [58, 31, 16];

export function briseFluidHero(initialMoods = []) {
    const moods = Array.isArray(initialMoods) && initialMoods.length > 0 ? initialMoods : [];

    return {
        moods,
        activeIdx: 0,
        queryText: '',
        reduced: prefersReduced(),

        // Pour choreography timeline (0..1)
        progress: prefersReduced() ? 1 : 0,
        prevProgress: 0,
        isPouring: false,
        pourStartMs: 0,
        pourDurationMs: 3100,

        // Pointer tracking across entire Hero (-1..1)
        heroTargetX: 0,
        heroTargetY: 0,
        heroCurrX: 0,
        heroCurrY: 0,

        // Pointer in normalized ambient canvas coords (0..1)
        ambX: 0.65,
        ambY: 0.48,
        ambCurrX: 0.65,
        ambCurrY: 0.48,

        // Sticky scroll choreography (0..1)
        scrollTarget: 0,
        scrollCurr: 0,
        scrollWaveFired: false,

        // Cup interaction state
        hasStirred: false,
        isPointerDownCup: false,
        lastCupPos: null,
        hoverDebounce: null,
        inViewport: true,

        // Fluid simulation buffers
        cupCanvas: null,
        cupCtx: null,
        ambCanvas: null,
        ambCtx: null,
        offCanvas: null,
        offCtx: null,
        imgData: null,
        rBuf: null,
        gBuf: null,
        bBuf: null,
        rNext: null,
        gNext: null,
        bNext: null,
        vx: null,
        vy: null,
        insideMask: null,
        rafId: null,
        observer: null,
        scrollHandler: null,
        resizeHandler: null,

        get activeMood() {
            return this.moods[this.activeIdx] || null;
        },

        get activeMotif() {
            return this.activeMood?.motif || 'rosetta';
        },

        get motifName() {
            if (this.activeMotif === 'tulip') return '3-Layer Tulip';
            if (this.activeMotif === 'rosetta') return 'Artisan Rosetta';
            if (this.activeMotif === 'swirl') return 'Velvet Swirl';
            return 'Layered Heart';
        },

        get statusLine() {
            if (this.isPouring) {
                if (this.activeMotif === 'tulip') return 'Menuang 3 kelopak tulip...';
                if (this.activeMotif === 'rosetta') return 'Mengukir daun rosetta...';
                if (this.activeMotif === 'swirl') return 'Memutar pusaran velvet...';
                return 'Menuang hati berlapis...';
            }
            if (this.hasStirred) {
                return 'Crema cair mengikuti gerakmu · Tahan & geser untuk tuang foam';
            }
            return 'Gerakkan kursor di permukaan kopi untuk mengaduk crema';
        },

        get headlineDriftStyle() {
            if (this.reduced) return '';
            const tx = (-this.scrollCurr * 18).toFixed(2);
            return `transform: translate3d(${tx}px, 0, 0);`;
        },

        get cupVesselStyle() {
            if (this.reduced) return '';
            const tx = (this.heroCurrX * 11).toFixed(2);
            const ty = (this.heroCurrY * 9 - this.scrollCurr * 10).toFixed(2);
            const scale = (1 + smooth(mapRange(this.scrollCurr, 0.04, 0.72)) * 0.09).toFixed(4);
            const rx = (-this.heroCurrY * 4.2).toFixed(2);
            const ry = (this.heroCurrX * 4.6).toFixed(2);
            return `transform: perspective(1200px) translate3d(${tx}px, ${ty}px, 0) rotateX(${rx}deg) rotateY(${ry}deg) scale(${scale});`;
        },

        get ringRotateStyle() {
            if (this.reduced) return '';
            const deg = (this.scrollCurr * 68 + this.heroCurrX * 8).toFixed(2);
            return `transform: rotate(${deg}deg);`;
        },

        get beanTopLeftStyle() {
            if (this.reduced) return '';
            const tx = (-this.heroCurrX * 16 - this.scrollCurr * 22).toFixed(2);
            const ty = (-this.heroCurrY * 14 - this.scrollCurr * 16).toFixed(2);
            const rot = (-24 + this.scrollCurr * 34).toFixed(1);
            return `transform: translate3d(${tx}px, ${ty}px, 0) rotate(${rot}deg);`;
        },

        get beanBottomRightStyle() {
            if (this.reduced) return '';
            const tx = (this.heroCurrX * 18 + this.scrollCurr * 26).toFixed(2);
            const ty = (this.heroCurrY * 14 + this.scrollCurr * 12).toFixed(2);
            const rot = (18 - this.scrollCurr * 28).toFixed(1);
            return `transform: translate3d(${tx}px, ${ty}px, 0) rotate(${rot}deg);`;
        },

        get pitcherOverlayStyle() {
            if (this.reduced || !this.isPouring) {
                return 'opacity: 0; transform: translate3d(64px, -46px, 0) rotate(-18deg) scale(0.92); pointer-events: none;';
            }
            const p = this.progress;
            const enter = smooth(mapRange(p, 0.0, 0.16));
            const exit = smooth(mapRange(p, 0.84, 1.0));
            const vis = enter * (1 - exit);

            let wiggleX = 0;
            let trackY = 0;
            if (this.activeMotif === 'rosetta') {
                const t = mapRange(p, 0.16, 0.74);
                wiggleX = Math.sin(t * Math.PI * 12) * lerp(14, 5, t);
                trackY = lerp(18, -22, t);
            } else if (this.activeMotif === 'tulip') {
                const t = mapRange(p, 0.16, 0.76);
                trackY = lerp(14, -20, t);
                wiggleX = Math.sin(t * Math.PI * 6) * 4;
            } else if (this.activeMotif === 'swirl') {
                const t = mapRange(p, 0.16, 0.82);
                wiggleX = Math.cos(t * Math.PI * 4.5) * 14;
                trackY = Math.sin(t * Math.PI * 4.5) * 14;
            } else {
                const t = mapRange(p, 0.16, 0.74);
                wiggleX = Math.sin(t * Math.PI * 6) * 5;
                trackY = lerp(4, -10, t);
            }

            // Pull-through sweep downward at end
            const pullT = smooth(mapRange(p, 0.75, 0.9));
            if (pullT > 0) {
                trackY = lerp(trackY, 34, pullT);
                wiggleX *= 1 - pullT;
            }

            const tx = (lerp(62, 0, enter) + exit * 68 + wiggleX).toFixed(1);
            const ty = (lerp(-42, 0, enter) - exit * 44 + trackY).toFixed(1);
            const rot = (lerp(-16, 4, enter) - exit * 18 + wiggleX * 0.25).toFixed(1);
            return `opacity: ${vis.toFixed(3)}; transform: translate3d(${tx}px, ${ty}px, 0) rotate(${rot}deg); pointer-events: none;`;
        },

        init() {
            this.initFluidBuffers();
            this.setupCanvases();
            this.resetFluidBase();

            if (this.reduced) {
                this.progress = 1;
                this.stampCompletedMotif(this.activeMotif);
                this.blitFluidToCup(0);
                this.renderAmbientCanvas(0);
                return;
            }

            if (typeof IntersectionObserver !== 'undefined') {
                this.observer = new IntersectionObserver(
                    (entries) => {
                        this.inViewport = Boolean(entries[0]?.isIntersecting);
                    },
                    { threshold: 0.02 }
                );
                this.observer.observe(this.$el);
            }

            this.scrollHandler = () => this.measureScroll();
            this.resizeHandler = () => {
                this.measureScroll();
                this.resizeAmbientCanvas();
            };
            window.addEventListener('scroll', this.scrollHandler, { passive: true });
            window.addEventListener('resize', this.resizeHandler, { passive: true });
            this.measureScroll();

            // Auto-pour opening Artisan Rosetta / Heart shortly after page load
            setTimeout(() => {
                this.startPour();
            }, 280);

            const loop = (now) => {
                if (this.inViewport) {
                    this.heroCurrX += (this.heroTargetX - this.heroCurrX) * 0.085;
                    this.heroCurrY += (this.heroTargetY - this.heroCurrY) * 0.085;
                    this.ambCurrX += (this.ambX - this.ambCurrX) * 0.06;
                    this.ambCurrY += (this.ambY - this.ambCurrY) * 0.06;
                    this.scrollCurr += (this.scrollTarget - this.scrollCurr) * 0.11;

                    // Subtle liquid shimmer wave when scrolling through sticky showcase
                    if (!this.scrollWaveFired && this.scrollCurr > 0.24 && !this.isPouring && !this.hasStirred) {
                        this.scrollWaveFired = true;
                        this.injectRadialEddy(SIM_HALF, SIM_HALF, 2.0, 34);
                    } else if (this.scrollCurr < 0.06) {
                        this.scrollWaveFired = false;
                    }

                    if (this.isPouring) {
                        const elapsed = now - this.pourStartMs;
                        this.prevProgress = this.progress;
                        this.progress = clamp01(elapsed / this.pourDurationMs);
                        this.injectPourIntoFluid(this.prevProgress, this.progress, this.activeMotif);
                        if (this.progress >= 1) {
                            this.progress = 1;
                            this.isPouring = false;
                        }
                    }

                    this.stepFluidSimulation();
                    this.blitFluidToCup(now);
                    this.renderAmbientCanvas(now);
                }
                this.rafId = requestAnimationFrame(loop);
            };
            this.rafId = requestAnimationFrame(loop);
        },

        destroy() {
            if (this.rafId) cancelAnimationFrame(this.rafId);
            if (this.hoverDebounce) clearTimeout(this.hoverDebounce);
            if (this.observer) this.observer.disconnect();
            if (this.scrollHandler) window.removeEventListener('scroll', this.scrollHandler);
            if (this.resizeHandler) window.removeEventListener('resize', this.resizeHandler);
        },

        measureScroll() {
            if (!this.$el) return;
            const rect = this.$el.getBoundingClientRect();
            const vh = window.innerHeight || 800;
            const stickyTravel = Math.max(1, this.$el.offsetHeight - vh);
            const scrolled = Math.max(0, -rect.top);
            this.scrollTarget = clamp01(scrolled / stickyTravel);
        },

        onHeroPointerMove(event) {
            if (this.reduced || event.pointerType !== 'mouse') return;
            const rect = this.$el.getBoundingClientRect();
            if (!rect.width || !rect.height) return;
            const u = clamp01((event.clientX - rect.left) / rect.width);
            const v = clamp01((event.clientY - rect.top) / rect.height);
            this.ambX = u;
            this.ambY = v;
            this.heroTargetX = u * 2 - 1;
            this.heroTargetY = v * 2 - 1;
        },

        onHeroPointerLeave() {
            this.heroTargetX = 0;
            this.heroTargetY = 0;
            this.ambX = 0.65;
            this.ambY = 0.48;
        },

        initFluidBuffers() {
            const total = SIM_N * SIM_N;
            this.rBuf = new Float32Array(total);
            this.gBuf = new Float32Array(total);
            this.bBuf = new Float32Array(total);
            this.rNext = new Float32Array(total);
            this.gNext = new Float32Array(total);
            this.bNext = new Float32Array(total);
            this.vx = new Float32Array(total);
            this.vy = new Float32Array(total);
            this.insideMask = new Uint8Array(total);

            for (let y = 0; y < SIM_N; y++) {
                for (let x = 0; x < SIM_N; x++) {
                    const dx = x - SIM_HALF;
                    const dy = y - SIM_HALF;
                    this.insideMask[y * SIM_N + x] = dx * dx + dy * dy <= SIM_R * SIM_R ? 1 : 0;
                }
            }

            this.offCanvas = document.createElement('canvas');
            this.offCanvas.width = SIM_N;
            this.offCanvas.height = SIM_N;
            this.offCtx = this.offCanvas.getContext('2d');
            this.imgData = this.offCtx.createImageData(SIM_N, SIM_N);
        },

        setupCanvases() {
            const cup = this.$refs.cupCanvas;
            if (cup) {
                this.cupCanvas = cup;
                this.cupCtx = cup.getContext('2d');
                const dpr = Math.min(window.devicePixelRatio || 1, 2);
                const logical = 400;
                cup.width = logical * dpr;
                cup.height = logical * dpr;
                this.cupCtx.setTransform(dpr, 0, 0, dpr, 0, 0);
            }
            this.resizeAmbientCanvas();
        },

        resizeAmbientCanvas() {
            const amb = this.$refs.ambientCanvas;
            if (!amb) return;
            this.ambCanvas = amb;
            this.ambCtx = amb.getContext('2d');
            const rect = amb.getBoundingClientRect();
            const w = Math.max(320, Math.round(rect.width || window.innerWidth));
            const h = Math.max(320, Math.round(rect.height || window.innerHeight));
            // Half-res internal canvas scaled smoothly with CSS for silky 60fps organic silk waves
            amb.width = Math.round(w * 0.5);
            amb.height = Math.round(h * 0.5);
        },

        /**
         * Layer 0: Full-Bleed Flowing Silk-Crema & Burgundy Whisper Waves (cursor + scroll reactive)
         */
        renderAmbientCanvas(now) {
            const ctx = this.ambCtx;
            const c = this.ambCanvas;
            if (!ctx || !c) return;

            const w = c.width;
            const h = c.height;
            const t = now * 0.00045;
            const mx = this.ambCurrX * w;
            const my = this.ambCurrY * h;

            ctx.clearRect(0, 0, w, h);

            // Soft cursor-following golden crema halo
            const halo = ctx.createRadialGradient(mx, my, 8, mx, my, Math.max(w, h) * 0.44);
            halo.addColorStop(0, 'rgba(201, 178, 148, 0.28)');
            halo.addColorStop(0.5, 'rgba(107, 29, 35, 0.055)');
            halo.addColorStop(1, 'rgba(246, 241, 231, 0)');
            ctx.fillStyle = halo;
            ctx.fillRect(0, 0, w, h);

            // 5 Flowing Silk Aroma Ribbons reacting to mouse Y & scroll progress
            const ribbons = [
                { yBase: 0.24, amp: 24, freq: 0.009, speed: 1.0, color: 'rgba(201, 178, 148, 0.24)', width: 1.6 },
                { yBase: 0.40, amp: 32, freq: 0.007, speed: -0.85, color: 'rgba(107, 29, 35, 0.11)', width: 1.4 },
                { yBase: 0.56, amp: 28, freq: 0.010, speed: 1.15, color: 'rgba(201, 178, 148, 0.22)', width: 1.8 },
                { yBase: 0.72, amp: 22, freq: 0.008, speed: -0.75, color: 'rgba(36, 26, 21, 0.075)', width: 1.2 },
                { yBase: 0.86, amp: 18, freq: 0.011, speed: 0.9, color: 'rgba(107, 29, 35, 0.085)', width: 1.1 },
            ];

            const scrollShift = this.scrollCurr * 42;
            for (const rb of ribbons) {
                ctx.beginPath();
                const baseY = rb.yBase * h - scrollShift * 0.4;
                for (let x = 0; x <= w; x += 14) {
                    const distMouse = Math.hypot(x - mx, baseY - my);
                    const pull = Math.exp(-(distMouse * distMouse) / (w * w * 0.08)) * ((my - baseY) * 0.32);
                    const wave =
                        Math.sin(x * rb.freq + t * rb.speed) * rb.amp +
                        Math.cos(x * rb.freq * 1.6 - t * rb.speed * 0.7) * (rb.amp * 0.42);
                    const y = baseY + wave + pull;
                    if (x === 0) ctx.moveTo(x, y);
                    else ctx.lineTo(x, y);
                }
                ctx.strokeStyle = rb.color;
                ctx.lineWidth = rb.width;
                ctx.stroke();
            }
        },

        resetFluidBase() {
            this.vx.fill(0);
            this.vy.fill(0);
            for (let y = 0; y < SIM_N; y++) {
                for (let x = 0; x < SIM_N; x++) {
                    const idx = y * SIM_N + x;
                    const dx = (x - SIM_HALF) / SIM_R;
                    const dy = (y - SIM_HALF) / SIM_R;
                    const dist = Math.min(1, Math.hypot(dx, dy));
                    const ang = Math.atan2(dy, dx);

                    // Rich golden espresso crema with organic tiger-stripe mottling
                    const mottle =
                        Math.sin(dist * 13 + ang * 2.5) * 0.075 +
                        Math.cos(dist * 8 - ang * 3.5) * 0.05 +
                        Math.sin((dx * 5 + dy * 4) * 2.2) * 0.025;
                    const t = clamp01(dist * 0.92 + mottle);

                    let r, g, b;
                    if (t < 0.54) {
                        const k = t / 0.54;
                        r = lerp(COL_CREMA_GOLD[0], COL_CREMA_MID[0], k);
                        g = lerp(COL_CREMA_GOLD[1], COL_CREMA_MID[1], k);
                        b = lerp(COL_CREMA_GOLD[2], COL_CREMA_MID[2], k);
                    } else {
                        const k = (t - 0.54) / 0.46;
                        r = lerp(COL_CREMA_MID[0], COL_CREMA_DEEP[0], k);
                        g = lerp(COL_CREMA_MID[1], COL_CREMA_DEEP[1], k);
                        b = lerp(COL_CREMA_MID[2], COL_CREMA_DEEP[2], k);
                    }

                    this.rBuf[idx] = r;
                    this.gBuf[idx] = g;
                    this.bBuf[idx] = b;
                }
            }
        },

        depositFoam(cx, cy, radius, color, alpha, pushStrength = 0, dirVx = 0, dirVy = 0) {
            const x0 = Math.max(1, Math.floor(cx - radius - 2));
            const x1 = Math.min(SIM_N - 2, Math.ceil(cx + radius + 2));
            const y0 = Math.max(1, Math.floor(cy - radius - 2));
            const y1 = Math.min(SIM_N - 2, Math.ceil(cy + radius + 2));
            const r2 = radius * radius;

            for (let y = y0; y <= y1; y++) {
                const dy = y - cy;
                for (let x = x0; x <= x1; x++) {
                    const idx = y * SIM_N + x;
                    if (!this.insideMask[idx]) continue;
                    const dx = x - cx;
                    const d2 = dx * dx + dy * dy;
                    if (d2 > r2) continue;

                    const d = Math.sqrt(d2);
                    const falloff = smooth(1 - d / radius);
                    const blend = clamp01(falloff * alpha);

                    this.rBuf[idx] = lerp(this.rBuf[idx], color[0], blend);
                    this.gBuf[idx] = lerp(this.gBuf[idx], color[1], blend);
                    this.bBuf[idx] = lerp(this.bBuf[idx], color[2], blend);

                    if (pushStrength !== 0 && d > 0.01) {
                        const push = falloff * pushStrength;
                        this.vx[idx] += (dx / d) * push + dirVx * falloff;
                        this.vy[idx] += (dy / d) * push + dirVy * falloff;
                    } else if (dirVx !== 0 || dirVy !== 0) {
                        this.vx[idx] += dirVx * falloff;
                        this.vy[idx] += dirVy * falloff;
                    }
                }
            }
        },

        injectVelocityBrush(cx, cy, radius, pushVx, pushVy, curlStrength = 0) {
            const x0 = Math.max(1, Math.floor(cx - radius - 1));
            const x1 = Math.min(SIM_N - 2, Math.ceil(cx + radius + 1));
            const y0 = Math.max(1, Math.floor(cy - radius - 1));
            const y1 = Math.min(SIM_N - 2, Math.ceil(cy + radius + 1));
            const r2 = radius * radius;

            for (let y = y0; y <= y1; y++) {
                const dy = y - cy;
                for (let x = x0; x <= x1; x++) {
                    const idx = y * SIM_N + x;
                    if (!this.insideMask[idx]) continue;
                    const dx = x - cx;
                    const d2 = dx * dx + dy * dy;
                    if (d2 > r2) continue;

                    const d = Math.sqrt(d2);
                    const falloff = smooth(1 - d / radius);

                    let swirlX = 0;
                    let swirlY = 0;
                    if (curlStrength !== 0 && d > 0.2) {
                        swirlX = (-dy / d) * curlStrength * falloff;
                        swirlY = (dx / d) * curlStrength * falloff;
                    }

                    this.vx[idx] = clamp(this.vx[idx] + (pushVx * falloff + swirlX), -8.5, 8.5);
                    this.vy[idx] = clamp(this.vy[idx] + (pushVy * falloff + swirlY), -8.5, 8.5);
                }
            }
        },

        injectRadialEddy(cx, cy, strength, radius) {
            const x0 = Math.max(1, Math.floor(cx - radius));
            const x1 = Math.min(SIM_N - 2, Math.ceil(cx + radius));
            const y0 = Math.max(1, Math.floor(cy - radius));
            const y1 = Math.min(SIM_N - 2, Math.ceil(cy + radius));
            for (let y = y0; y <= y1; y++) {
                const dy = y - cy;
                for (let x = x0; x <= x1; x++) {
                    const idx = y * SIM_N + x;
                    if (!this.insideMask[idx]) continue;
                    const dx = x - cx;
                    const d = Math.hypot(dx, dy);
                    if (d < 0.5 || d > radius) continue;
                    const falloff = Math.sin((d / radius) * Math.PI);
                    this.vx[idx] += (-dy / d) * strength * falloff;
                    this.vy[idx] += (dx / d) * strength * falloff;
                }
            }
        },

        injectPourIntoFluid(prevP, currP, motif) {
            if (currP <= prevP) return;

            if (motif === 'tulip') {
                if (currP >= 0.14 && currP <= 0.4) {
                    this.depositFoam(SIM_HALF, SIM_HALF + 14, 18, COL_FOAM_WARM, 0.35, 1.1, 0, -0.65);
                } else if (currP >= 0.43 && currP <= 0.6) {
                    this.depositFoam(SIM_HALF, SIM_HALF - 4, 15, COL_FOAM, 0.42, 1.0, 0, -0.58);
                } else if (currP >= 0.63 && currP <= 0.76) {
                    this.depositFoam(SIM_HALF, SIM_HALF - 22, 12, COL_FOAM, 0.5, 0.85, 0, -0.4);
                }
                if (currP >= 0.77 && currP <= 0.91) {
                    const t = mapRange(currP, 0.77, 0.91);
                    const py = lerp(SIM_HALF - 44, SIM_HALF + 48, t);
                    this.injectVelocityBrush(SIM_HALF, py, 13, 0, 3.6, 0);
                }
            } else if (motif === 'rosetta') {
                if (currP >= 0.14 && currP <= 0.74) {
                    const t = mapRange(currP, 0.14, 0.74);
                    const wiggleX = Math.sin(t * Math.PI * 13) * lerp(20, 7, t);
                    const py = lerp(SIM_HALF + 26, SIM_HALF - 28, t);
                    const rad = lerp(14.5, 9.5, t);
                    const col = Math.sin(t * Math.PI * 13) > 0 ? COL_FOAM : COL_FOAM_WARM;
                    this.depositFoam(SIM_HALF + wiggleX, py, rad, col, 0.46, 0.92, wiggleX * 0.06, -0.32);
                }
                if (currP >= 0.75 && currP <= 0.91) {
                    const t = mapRange(currP, 0.75, 0.91);
                    const py = lerp(SIM_HALF - 42, SIM_HALF + 48, t);
                    this.injectVelocityBrush(SIM_HALF, py, 12, 0, 3.8, 0);
                }
            } else if (motif === 'swirl') {
                if (currP >= 0.14 && currP <= 0.84) {
                    const t = mapRange(currP, 0.14, 0.84);
                    const ang = t * Math.PI * 4.8;
                    const rad = lerp(5, 40, t);
                    const px = SIM_HALF + Math.cos(ang) * rad;
                    const py = SIM_HALF + Math.sin(ang) * rad;
                    const tvx = -Math.sin(ang) * 1.75;
                    const tvy = Math.cos(ang) * 1.75;
                    this.depositFoam(px, py, 12, t > 0.4 ? COL_FOAM : COL_FOAM_WARM, 0.48, 0.4, tvx, tvy);
                }
            } else {
                // Layered Heart
                if (currP >= 0.14 && currP <= 0.56) {
                    const t = mapRange(currP, 0.14, 0.56);
                    const sway = Math.sin(t * Math.PI * 6) * 5;
                    this.depositFoam(SIM_HALF + sway, SIM_HALF - 3, lerp(14, 19.5, t), COL_FOAM_WARM, 0.35, 1.15, 0, 0.12);
                }
                if (currP >= 0.48 && currP <= 0.74) {
                    const t = mapRange(currP, 0.48, 0.74);
                    this.depositFoam(SIM_HALF, SIM_HALF - 8, lerp(10, 15.5, t), COL_FOAM, 0.46, 0.92, 0, 0.18);
                }
                if (currP >= 0.75 && currP <= 0.92) {
                    const t = mapRange(currP, 0.75, 0.92);
                    const py = lerp(SIM_HALF - 44, SIM_HALF + 48, t);
                    this.injectVelocityBrush(SIM_HALF, py, 16, 0, 3.9, 0);
                }
            }
        },

        stampCompletedMotif(motif) {
            this.resetFluidBase();
            const steps = 48;
            for (let i = 1; i <= steps; i++) {
                this.injectPourIntoFluid((i - 1) / steps, i / steps, motif);
                this.stepFluidSimulation();
            }
        },

        stepFluidSimulation() {
            const N = SIM_N;
            const rSrc = this.rBuf;
            const gSrc = this.gBuf;
            const bSrc = this.bBuf;
            const rDst = this.rNext;
            const gDst = this.gNext;
            const bDst = this.bNext;
            const vx = this.vx;
            const vy = this.vy;
            const mask = this.insideMask;

            let maxVelSq = 0;

            for (let y = 1; y < N - 1; y++) {
                const row = y * N;
                for (let x = 1; x < N - 1; x++) {
                    const idx = row + x;
                    if (!mask[idx]) continue;

                    const u = vx[idx];
                    const v = vy[idx];
                    const vSq = u * u + v * v;
                    if (vSq > maxVelSq) maxVelSq = vSq;

                    if (vSq < 0.0004) {
                        rDst[idx] = rSrc[idx];
                        gDst[idx] = gSrc[idx];
                        bDst[idx] = bSrc[idx];
                        vx[idx] = 0;
                        vy[idx] = 0;
                        continue;
                    }

                    let sx = x - u;
                    let sy = y - v;
                    const sdx = sx - SIM_HALF;
                    const sdy = sy - SIM_HALF;
                    const sDist = Math.hypot(sdx, sdy);
                    if (sDist > SIM_R - 1.5) {
                        const scale = (SIM_R - 1.5) / sDist;
                        sx = SIM_HALF + sdx * scale;
                        sy = SIM_HALF + sdy * scale;
                    }

                    const x0 = sx | 0;
                    const y0 = sy | 0;
                    const fx = sx - x0;
                    const fy = sy - y0;
                    const i00 = y0 * N + x0;
                    const i10 = i00 + 1;
                    const i01 = i00 + N;
                    const i11 = i01 + 1;

                    const w00 = (1 - fx) * (1 - fy);
                    const w10 = fx * (1 - fy);
                    const w01 = (1 - fx) * fy;
                    const w11 = fx * fy;

                    rDst[idx] = rSrc[i00] * w00 + rSrc[i10] * w10 + rSrc[i01] * w01 + rSrc[i11] * w11;
                    gDst[idx] = gSrc[i00] * w00 + gSrc[i10] * w10 + gSrc[i01] * w01 + gSrc[i11] * w11;
                    bDst[idx] = bSrc[i00] * w00 + bSrc[i10] * w10 + bSrc[i01] * w01 + bSrc[i11] * w11;

                    vx[idx] = u * 0.9;
                    vy[idx] = v * 0.9;
                }
            }

            if (maxVelSq >= 0.0004) {
                this.rBuf = rDst;
                this.gBuf = gDst;
                this.bBuf = bDst;
                this.rNext = rSrc;
                this.gNext = gSrc;
                this.bNext = bSrc;
            }
        },

        blitFluidToCup(now) {
            const ctx = this.cupCtx;
            if (!ctx) return;

            const data = this.imgData.data;
            const rBuf = this.rBuf;
            const gBuf = this.gBuf;
            const bBuf = this.bBuf;
            const mask = this.insideMask;
            const total = SIM_N * SIM_N;

            for (let i = 0; i < total; i++) {
                const p4 = i * 4;
                if (mask[i]) {
                    data[p4] = rBuf[i];
                    data[p4 + 1] = gBuf[i];
                    data[p4 + 2] = bBuf[i];
                    data[p4 + 3] = 255;
                } else {
                    data[p4 + 3] = 0;
                }
            }
            this.offCtx.putImageData(this.imgData, 0, 0);

            const size = 400;
            const cx = 200;
            const cy = 200;
            const cupR = 186;

            ctx.clearRect(0, 0, size, size);
            ctx.save();
            ctx.beginPath();
            ctx.arc(cx, cy, cupR, 0, Math.PI * 2);
            ctx.clip();

            ctx.imageSmoothingEnabled = true;
            ctx.imageSmoothingQuality = 'high';
            ctx.save();
            ctx.translate(cx, cy);
            const gentleTurn = this.reduced ? 0 : Math.sin(now * 0.0008) * 0.02 + this.scrollCurr * 0.16;
            ctx.rotate(gentleTurn);
            ctx.drawImage(this.offCanvas, -cupR - 6, -cupR - 6, (cupR + 6) * 2, (cupR + 6) * 2);
            ctx.restore();

            // Realistic inner ceramic cup depth shadow
            const rimGrad = ctx.createRadialGradient(cx, cy, cupR - 30, cx, cy, cupR);
            rimGrad.addColorStop(0, 'rgba(27, 19, 15, 0)');
            rimGrad.addColorStop(0.65, 'rgba(27, 19, 15, 0.14)');
            rimGrad.addColorStop(1, 'rgba(27, 19, 15, 0.48)');
            ctx.fillStyle = rimGrad;
            ctx.fillRect(0, 0, size, size);

            // Warm glossy liquid meniscus reflection arcs
            ctx.beginPath();
            ctx.arc(cx, cy, cupR - 14, Math.PI * 1.1, Math.PI * 1.38);
            ctx.strokeStyle = 'rgba(255, 253, 250, 0.28)';
            ctx.lineWidth = 5;
            ctx.lineCap = 'round';
            ctx.stroke();

            ctx.beginPath();
            ctx.arc(cx, cy, cupR - 14, Math.PI * 0.16, Math.PI * 0.27);
            ctx.strokeStyle = 'rgba(201, 178, 148, 0.22)';
            ctx.lineWidth = 3;
            ctx.lineCap = 'round';
            ctx.stroke();

            ctx.restore();
        },

        onCupPointerDown(event) {
            this.isPointerDownCup = true;
            this.onCupPointerMove(event);
        },

        onCupPointerUp() {
            this.isPointerDownCup = false;
        },

        /**
         * ZERO-CLICK Real Liquid Stirring on hover + Bonus Live Microfoam Pour when holding pointer down!
         */
        onCupPointerMove(event) {
            if (this.reduced || !this.cupCanvas) return;
            const rect = this.cupCanvas.getBoundingClientRect();
            if (!rect.width || !rect.height) return;

            const sx = ((event.clientX - rect.left) / rect.width) * SIM_N;
            const sy = ((event.clientY - rect.top) / rect.height) * SIM_N;
            const dxC = sx - SIM_HALF;
            const dyC = sy - SIM_HALF;
            if (dxC * dxC + dyC * dyC > (SIM_R - 2) * (SIM_R - 2)) {
                this.lastCupPos = null;
                return;
            }

            if (this.lastCupPos) {
                const dx = sx - this.lastCupPos.x;
                const dy = sy - this.lastCupPos.y;
                const dist = Math.hypot(dx, dy);

                if (dist > 0.35) {
                    this.hasStirred = true;
                    const steps = Math.min(7, Math.max(1, Math.ceil(dist / 3)));
                    const pushVx = clamp(dx * 0.72, -6.8, 6.8);
                    const pushVy = clamp(dy * 0.72, -6.8, 6.8);
                    const curl = clamp((dx - dy) * 0.09, -1.5, 1.5);

                    for (let s = 1; s <= steps; s++) {
                        const ix = lerp(this.lastCupPos.x, sx, s / steps);
                        const iy = lerp(this.lastCupPos.y, sy, s / steps);
                        if (this.isPointerDownCup) {
                            // Holding pointer pours fresh ivory microfoam directly!
                            this.depositFoam(ix, iy, 8.5, COL_FOAM, 0.45, 0.65, pushVx * 0.35, pushVy * 0.35);
                        } else {
                            // Pure zero-click hover smoothly swirls and warps the existing latte art
                            this.injectVelocityBrush(ix, iy, 15, pushVx, pushVy, curl);
                        }
                    }
                }
            } else {
                this.injectRadialEddy(sx, sy, 1.4, 18);
            }

            this.lastCupPos = { x: sx, y: sy };
        },

        onCupPointerLeave() {
            this.lastCupPos = null;
            this.isPointerDownCup = false;
        },

        startPour() {
            if (this.reduced) {
                this.progress = 1;
                this.stampCompletedMotif(this.activeMotif);
                this.blitFluidToCup(0);
                return;
            }
            this.resetFluidBase();
            this.hasStirred = false;
            this.progress = 0;
            this.prevProgress = 0;
            this.isPouring = true;
            this.pourStartMs = performance.now();
        },

        hoverMood(idx) {
            if (idx === this.activeIdx) return;
            clearTimeout(this.hoverDebounce);
            this.hoverDebounce = setTimeout(() => {
                this.activeIdx = idx;
                this.startPour();
            }, 85);
        },

        selectMood(idx, fillQuery = true) {
            clearTimeout(this.hoverDebounce);
            this.activeIdx = idx;
            if (fillQuery && this.activeMood?.prompt) {
                this.queryText = this.activeMood.prompt;
            }
            this.startPour();
        },

        replayPour() {
            this.startPour();
        },
    };
}
