/**
 * BRISE Coffee & Eatery — Editorial Barista Love Latte Art Stage Engine
 * - Auto-play cinematic Love Latte (Layered Heart) pour on load
 * - Crisp, pristine heart latte art rendering (stays intact — no cursor stirring)
 * - Zero-click Barista eye-tracking & gentle head lean toward cursor + 3-layer parallax
 * - Zero-click sticky scroll choreography: rotating typography halo, kinetic headline drift,
 *   orbiting coffee beans & smooth cup zoom
 */

const prefersReduced = () =>
    typeof window !== 'undefined' &&
    window.matchMedia &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const clamp01 = (v) => Math.max(0, Math.min(1, v));
const clamp = (v, min, max) => Math.max(min, Math.min(max, v));
const smooth = (t) => t * t * (3 - 2 * t);
const easeOutCubic = (t) => 1 - Math.pow(1 - clamp01(t), 3);
const lerp = (a, b, t) => a + (b - a) * t;
const mapRange = (v, a, b) => clamp01((v - a) / (b - a));

export function briseBaristaStage() {
    return {
        reduced: prefersReduced(),

        // Pour timeline state (0..1)
        progress: prefersReduced() ? 1 : 0,
        isPouring: false,
        pourStartMs: 0,
        pourDurationMs: 3200,

        // Zero-click mouse tracking across Hero (-1..1)
        heroTargetX: 0,
        heroTargetY: 0,
        heroCurrX: 0,
        heroCurrY: 0,

        // Zero-click sticky scroll progress (0..1)
        scrollTarget: 0,
        scrollCurr: 0,

        // Idle & expressive state
        isBlinking: false,
        blinkTimeout: null,
        inViewport: true,

        // Canvas & pour ripples
        canvas: null,
        ctx: null,
        ripples: [],
        lastRippleEmit: 0,
        rafId: null,
        observer: null,
        scrollHandler: null,
        resizeHandler: null,

        get headlineDriftStyle() {
            if (this.reduced) return '';
            const tx = (-this.scrollCurr * 18).toFixed(2);
            return `transform: translate3d(${tx}px, 0, 0);`;
        },

        get backdropParallaxStyle() {
            if (this.reduced) return '';
            const tx = (-this.heroCurrX * 8).toFixed(2);
            const ty = (-this.heroCurrY * 5 - this.scrollCurr * 16).toFixed(2);
            return `transform: translate3d(${tx}px, ${ty}px, 0);`;
        },

        get cupStageStyle() {
            if (this.reduced) return '';
            const tx = (this.heroCurrX * 9 - this.scrollCurr * 12).toFixed(2);
            const ty = (this.heroCurrY * 6 + this.scrollCurr * 6).toFixed(2);
            const scale = (1 + smooth(mapRange(this.scrollCurr, 0.05, 0.7)) * 0.1).toFixed(4);
            return `transform: translate3d(${tx}px, ${ty}px, 0) scale(${scale});`;
        },

        get ringRotateStyle() {
            if (this.reduced) return '';
            const deg = (this.scrollCurr * 72 + this.heroCurrX * 7).toFixed(2);
            return `transform: rotate(${deg}deg);`;
        },

        get baristaSvgStyle() {
            if (this.reduced) return '';
            const tx = (this.heroCurrX * 4).toFixed(2);
            const ty = (this.heroCurrY * 3 + this.scrollCurr * 9).toFixed(2);
            return `transform: translate3d(${tx}px, ${ty}px, 0);`;
        },

        get heroBeanLeftStyle() {
            if (this.reduced) return '';
            const tx = (-this.heroCurrX * 14 - this.scrollCurr * 22).toFixed(2);
            const ty = (-this.heroCurrY * 10 - this.scrollCurr * 18).toFixed(2);
            const rot = (-22 + this.scrollCurr * 38).toFixed(1);
            return `transform: translate3d(${tx}px, ${ty}px, 0) rotate(${rot}deg);`;
        },

        get heroBeanRightStyle() {
            if (this.reduced) return '';
            const tx = (this.heroCurrX * 16 + this.scrollCurr * 24).toFixed(2);
            const ty = (this.heroCurrY * 12 + this.scrollCurr * 14).toFixed(2);
            const rot = (16 - this.scrollCurr * 32).toFixed(1);
            return `transform: translate3d(${tx}px, ${ty}px, 0) rotate(${rot}deg);`;
        },

        init() {
            this.setupCanvas();

            if (this.reduced) {
                this.progress = 1;
                this.applySvgFrame(1, 0);
                this.renderCup(1, 0);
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
            this.resizeHandler = () => this.measureScroll();
            window.addEventListener('scroll', this.scrollHandler, { passive: true });
            window.addEventListener('resize', this.resizeHandler, { passive: true });
            this.measureScroll();

            this.scheduleBlink();

            setTimeout(() => {
                this.startPour();
            }, 340);

            const loop = (now) => {
                if (this.inViewport) {
                    this.heroCurrX += (this.heroTargetX - this.heroCurrX) * 0.09;
                    this.heroCurrY += (this.heroTargetY - this.heroCurrY) * 0.09;
                    this.scrollCurr += (this.scrollTarget - this.scrollCurr) * 0.11;

                    if (this.isPouring) {
                        const elapsed = now - this.pourStartMs;
                        this.progress = clamp01(elapsed / this.pourDurationMs);
                        if (this.progress >= 1) {
                            this.progress = 1;
                            this.isPouring = false;
                        }
                        if (this.progress > 0.14 && this.progress < 0.78 && now - this.lastRippleEmit > 220) {
                            this.lastRippleEmit = now;
                            this.ripples.push({
                                x: 120 + (Math.random() - 0.5) * 12,
                                y: 118 + (Math.random() - 0.5) * 12,
                                r: 8,
                                maxR: 64 + Math.random() * 20,
                                alpha: 0.52,
                            });
                        }
                    }

                    this.applySvgFrame(this.progress, now);
                    this.renderCup(this.progress, now);
                }
                this.rafId = requestAnimationFrame(loop);
            };
            this.rafId = requestAnimationFrame(loop);
        },

        destroy() {
            if (this.rafId) cancelAnimationFrame(this.rafId);
            if (this.blinkTimeout) clearTimeout(this.blinkTimeout);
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
            const nx = ((event.clientX - rect.left) / rect.width) * 2 - 1;
            const ny = ((event.clientY - rect.top) / rect.height) * 2 - 1;
            this.heroTargetX = clamp(nx, -1, 1);
            this.heroTargetY = clamp(ny, -1, 1);
        },

        onHeroPointerLeave() {
            this.heroTargetX = 0;
            this.heroTargetY = 0;
        },

        setupCanvas() {
            const c = this.$refs.fluidCanvas;
            if (!c) return;
            this.canvas = c;
            this.ctx = c.getContext('2d');
            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            const logical = 240;
            c.width = logical * dpr;
            c.height = logical * dpr;
            this.ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        },

        scheduleBlink() {
            const nextIn = 2600 + Math.random() * 2800;
            this.blinkTimeout = setTimeout(() => {
                if (this.progress < 0.85) {
                    this.isBlinking = true;
                    setTimeout(() => {
                        this.isBlinking = false;
                        this.scheduleBlink();
                    }, 145);
                } else {
                    this.scheduleBlink();
                }
            }, nextIn);
        },

        startPour() {
            if (this.reduced) {
                this.progress = 1;
                this.applySvgFrame(1, 0);
                this.renderCup(1, 0);
                return;
            }
            this.ripples = [];
            this.progress = 0;
            this.isPouring = true;
            this.pourStartMs = performance.now();
            this.lastRippleEmit = 0;
        },

        applySvgFrame(p, now) {
            const breathe = this.reduced ? 0 : Math.sin(now * 0.0022) * 1.7;

            if (this.$refs.baristaBody) {
                this.$refs.baristaBody.setAttribute('transform', `translate(0, ${breathe.toFixed(2)})`);
            }

            const lookX = clamp(this.heroCurrX * 3.8, -3.8, 3.8);
            const lookY = clamp(this.heroCurrY * 2.4, -2.2, 2.4);
            const headTilt = clamp(this.heroCurrX * 2.4, -2.5, 2.5);

            if (this.$refs.baristaHead) {
                this.$refs.baristaHead.setAttribute('transform', `rotate(${headTilt.toFixed(2)} 350 225)`);
            }
            if (this.$refs.eyePupils) {
                this.$refs.eyePupils.setAttribute('transform', `translate(${lookX.toFixed(2)}, ${lookY.toFixed(2)})`);
            }

            const tiltIn = smooth(mapRange(p, 0.04, 0.2));
            const tiltOut = smooth(mapRange(p, 0.82, 0.96));
            const activePour = tiltIn * (1 - tiltOut);

            const wiggle = Math.sin(p * Math.PI * 10) * 1.8 * mapRange(p, 0.22, 0.72) * (1 - mapRange(p, 0.72, 0.84));
            const pullLift = smooth(mapRange(p, 0.74, 0.85)) * (1 - smooth(mapRange(p, 0.86, 0.96)));
            const idlePitcherShift = (1 - activePour) * this.heroCurrX * 3.5;

            const pitcherX = lerp(496, 514, activePour) + wiggle * 1.2 - pullLift * 5 + idlePitcherShift;
            const pitcherY = lerp(234, 248, activePour) - pullLift * 14 - tiltOut * 8 + breathe * 0.6;
            const angleDeg = lerp(-12, 37, activePour) + wiggle * 0.75 - pullLift * 8;
            const rad = (angleDeg * Math.PI) / 180;

            if (this.$refs.pitcherRig) {
                this.$refs.pitcherRig.setAttribute(
                    'transform',
                    `translate(${pitcherX.toFixed(2)}, ${pitcherY.toFixed(2)}) rotate(${angleDeg.toFixed(2)})`
                );
            }

            if (this.$refs.pourArm && this.$refs.pourArmFill) {
                const handX = pitcherX - 28 * Math.cos(rad);
                const handY = pitcherY - 28 * Math.sin(rad);
                const armD = `M 398 ${(258 + breathe).toFixed(1)} C 430 ${(274 + breathe).toFixed(1)} ${(handX - 24).toFixed(1)} ${(handY + 18).toFixed(1)} ${handX.toFixed(1)} ${handY.toFixed(1)}`;
                this.$refs.pourArm.setAttribute('d', armD);
                this.$refs.pourArmFill.setAttribute('d', armD);
            }

            const spoutLocalX = 44;
            const spoutLocalY = -22;
            const spoutX = pitcherX + spoutLocalX * Math.cos(rad) - spoutLocalY * Math.sin(rad);
            const spoutY = pitcherY + spoutLocalX * Math.sin(rad) + spoutLocalY * Math.cos(rad);

            const streamOn = smooth(mapRange(p, 0.12, 0.21)) * (1 - smooth(mapRange(p, 0.79, 0.87)));
            if (this.$refs.milkStream) {
                if (streamOn > 0.02) {
                    const targetX = 556 + wiggle * 1.9;
                    const targetY = lerp(spoutY, 330, clamp01(streamOn * 1.18));
                    const topW = lerp(1.6, 4.6, streamOn) * (1 - pullLift * 0.45);
                    const botW = lerp(1.4, 6.4, streamOn) * (1 - pullLift * 0.4);
                    const ctrlX = (spoutX + targetX) / 2 + wiggle * 0.9;
                    const ctrlY = (spoutY + targetY) / 2 + 9;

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
                const splashBob = Math.sin(now * 0.02) * 2.5;
                this.$refs.pourSplashes.setAttribute('transform', `translate(0, ${splashBob.toFixed(1)})`);
                this.$refs.pourSplashes.setAttribute('opacity', (streamOn * 0.9).toFixed(3));
            }

            if (this.$refs.sideCupFoam) {
                const foamT = smooth(mapRange(p, 0.14, 0.82));
                this.$refs.sideCupFoam.setAttribute('rx', lerp(16, 44, foamT).toFixed(2));
                this.$refs.sideCupFoam.setAttribute('ry', lerp(4, 10, foamT).toFixed(2));
                this.$refs.sideCupFoam.setAttribute('opacity', lerp(0.24, 0.95, foamT).toFixed(3));
            }

            const done = smooth(mapRange(p, 0.82, 0.94));
            const showHappy = this.scrollCurr > 0.55 || (p >= 0.88 && Math.abs(this.heroCurrX) < 0.08);
            const happyOpacity = showHappy ? done : 0;

            if (this.$refs.eyesOpen && this.$refs.eyesHappy) {
                const openOpacity = this.isBlinking ? 0 : 1 - happyOpacity;
                this.$refs.eyesOpen.setAttribute('opacity', openOpacity.toFixed(3));
                this.$refs.eyesHappy.setAttribute('opacity', happyOpacity.toFixed(3));
            }
            if (this.$refs.sparkles) {
                const twinkle = this.reduced ? 1 : 0.72 + Math.sin(now * 0.005) * 0.28;
                this.$refs.sparkles.setAttribute('opacity', (done * twinkle).toFixed(3));
            }
        },

        renderCup(p, now) {
            const ctx = this.ctx;
            if (!ctx) return;

            const size = 240;
            const cx = 120;
            const cy = 120;
            const cupR = 104;

            ctx.clearRect(0, 0, size, size);
            ctx.save();
            ctx.beginPath();
            ctx.arc(cx, cy, cupR, 0, Math.PI * 2);
            ctx.clip();

            // Espresso Crema Base
            const cremaGrad = ctx.createRadialGradient(cx - 10, cy - 12, 8, cx, cy, cupR);
            cremaGrad.addColorStop(0, '#9B633F');
            cremaGrad.addColorStop(0.55, '#734427');
            cremaGrad.addColorStop(0.88, '#4F2C17');
            cremaGrad.addColorStop(1, '#361C0E');
            ctx.fillStyle = cremaGrad;
            ctx.fillRect(0, 0, size, size);

            // Subtle ambient crema rings
            const tSlow = now * 0.0005;
            ctx.save();
            ctx.translate(cx, cy);
            ctx.rotate(tSlow * 0.35 + this.scrollCurr * 0.2);
            for (let i = 0; i < 3; i++) {
                ctx.beginPath();
                ctx.arc(0, 0, 38 + i * 22, i * 1.4, i * 1.4 + Math.PI * 1.25);
                ctx.strokeStyle = i % 2 === 0 ? 'rgba(201, 178, 148, 0.14)' : 'rgba(54, 28, 14, 0.2)';
                ctx.lineWidth = 7 - i * 1.5;
                ctx.lineCap = 'round';
                ctx.stroke();
            }
            ctx.restore();

            // Initial milk bloom during pour
            const bloomIn = smooth(mapRange(p, 0.13, 0.36));
            const bloomFade = 1 - smooth(mapRange(p, 0.45, 0.72));
            if (bloomIn * bloomFade > 0.01) {
                const br = lerp(10, 44, bloomIn);
                const bGrad = ctx.createRadialGradient(cx, cy, 2, cx, cy, br);
                bGrad.addColorStop(0, `rgba(255, 253, 250, ${(0.88 * bloomIn * bloomFade).toFixed(3)})`);
                bGrad.addColorStop(0.65, `rgba(235, 216, 190, ${(0.45 * bloomIn * bloomFade).toFixed(3)})`);
                bGrad.addColorStop(1, 'rgba(235, 216, 190, 0)');
                ctx.fillStyle = bGrad;
                ctx.beginPath();
                ctx.arc(cx, cy, br, 0, Math.PI * 2);
                ctx.fill();
            }

            // Crisp Love Latte (Layered Heart) Motif
            const gentleFloat = this.reduced ? 0 : Math.sin(now * 0.0018) * 0.015;
            ctx.save();
            ctx.translate(cx, cy);
            ctx.rotate(gentleFloat);
            this.drawLayeredHeartMotif(ctx, p);
            ctx.restore();

            // Pour-only expanding concentric ripples
            for (let i = this.ripples.length - 1; i >= 0; i--) {
                const rp = this.ripples[i];
                rp.r += 1.3;
                rp.alpha *= 0.955;
                if (rp.r >= rp.maxR || rp.alpha < 0.02) {
                    this.ripples.splice(i, 1);
                    continue;
                }
                ctx.beginPath();
                ctx.arc(rp.x, rp.y, rp.r, 0, Math.PI * 2);
                ctx.strokeStyle = `rgba(248, 239, 226, ${rp.alpha.toFixed(3)})`;
                ctx.lineWidth = 2;
                ctx.stroke();
            }

            // Inner porcelain rim shadow & glossy meniscus glint
            const rimShadow = ctx.createRadialGradient(cx, cy, cupR - 14, cx, cy, cupR);
            rimShadow.addColorStop(0, 'rgba(27, 19, 15, 0)');
            rimShadow.addColorStop(1, 'rgba(27, 19, 15, 0.36)');
            ctx.fillStyle = rimShadow;
            ctx.fillRect(0, 0, size, size);

            ctx.beginPath();
            ctx.arc(cx, cy, cupR - 8, Math.PI * 1.12, Math.PI * 1.38);
            ctx.strokeStyle = 'rgba(255, 253, 250, 0.24)';
            ctx.lineWidth = 3.5;
            ctx.lineCap = 'round';
            ctx.stroke();

            ctx.restore();
        },

        drawHeartPath(ctx, s) {
            ctx.beginPath();
            ctx.moveTo(0, 48 * s);
            ctx.bezierCurveTo(-18 * s, 35 * s, -62 * s, 8 * s, -62 * s, -22 * s);
            ctx.bezierCurveTo(-62 * s, -48 * s, -40 * s, -62 * s, -20 * s, -62 * s);
            ctx.bezierCurveTo(-7 * s, -62 * s, 0, -50 * s, 0, -40 * s);
            ctx.bezierCurveTo(0, -50 * s, 7 * s, -62 * s, 20 * s, -62 * s);
            ctx.bezierCurveTo(40 * s, -62 * s, 62 * s, -48 * s, 62 * s, -22 * s);
            ctx.bezierCurveTo(62 * s, 8 * s, 18 * s, 35 * s, 0, 48 * s);
            ctx.closePath();
        },

        drawLayeredHeartMotif(ctx, p) {
            const outerT = easeOutCubic(mapRange(p, 0.22, 0.76));
            const midT = easeOutCubic(mapRange(p, 0.34, 0.8));
            const coreT = easeOutCubic(mapRange(p, 0.46, 0.84));
            if (outerT <= 0.01) return;

            ctx.save();
            ctx.translate(0, 6);

            ctx.globalAlpha = outerT * 0.88;
            this.drawHeartPath(ctx, lerp(0.15, 1.16, outerT));
            ctx.fillStyle = '#EBD8BE';
            ctx.fill();

            if (midT > 0.01) {
                ctx.globalAlpha = midT * 0.65;
                this.drawHeartPath(ctx, lerp(0.12, 0.92, midT));
                ctx.fillStyle = '#7A492B';
                ctx.fill();
            }

            if (coreT > 0.01) {
                ctx.globalAlpha = coreT * 0.98;
                this.drawHeartPath(ctx, lerp(0.1, 0.78, coreT));
                ctx.fillStyle = '#FFFDFA';
                ctx.fill();
            }

            const pullT = smooth(mapRange(p, 0.74, 0.88));
            if (pullT > 0.01) {
                ctx.globalAlpha = pullT * 0.36;
                ctx.beginPath();
                ctx.moveTo(0, -48);
                ctx.lineTo(0, lerp(-48, 56, pullT));
                ctx.strokeStyle = '#5E341C';
                ctx.lineWidth = 2.6;
                ctx.lineCap = 'round';
                ctx.stroke();
            }
            ctx.restore();
        },
    };
}
