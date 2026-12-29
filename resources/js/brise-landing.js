/**
 * BRISE Coffee & Eatery — Landing Page Global Signature Motion Engine
 *
 * 1. Global Full-Page Cursor-Reactive Curved Silk-Wave Background Canvas (#brise-ambient-silk)
 *    - Flows seamlessly behind Hero, Ruang & Suasana, Kurasi Menu, and Cara Nikmati BRISE
 *    - Bends organically toward the user's cursor & shifts smoothly with scroll
 * 2. Scroll-Linked Editorial Typography Drift ([data-scroll-drift]) & Giant Section Watermarks
 * 3. Scroll-Parallax Floating Coffee Beans ([data-scroll-bean]) rotating & gliding with depth
 * 4. Interactive 4-Panel Expanding Space Gallery + Once-Only IntersectionObserver Reveals
 */

const prefersReducedMotion = () =>
    typeof window !== 'undefined' &&
    window.matchMedia &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const clamp01 = (v) => Math.max(0, Math.min(1, v));

/**
 * Interactive 4-Panel Expanding Space Gallery
 */
export function briseSpaceGallery(total = 4) {
    return {
        active: 0,
        total,
        select(idx) {
            this.active = idx;
        },
        next() {
            this.active = (this.active + 1) % this.total;
        },
        prev() {
            this.active = (this.active - 1 + this.total) % this.total;
        },
    };
}

/**
 * Once-only IntersectionObserver scroll reveal (never flickers/hides on scroll back up)
 */
export function initBriseReveals() {
    const nodes = document.querySelectorAll('[data-brise-reveal]');
    if (!nodes.length) return;

    if (prefersReducedMotion() || typeof IntersectionObserver === 'undefined') {
        nodes.forEach((el) => {
            el.classList.remove('brise-io-pending');
            el.classList.add('brise-io-visible');
        });
        return;
    }

    const vh = window.innerHeight || 800;
    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                const el = entry.target;
                const delay = parseInt(el.getAttribute('data-reveal-delay') || '0', 10);
                if (delay > 0) {
                    el.style.transitionDelay = `${delay}ms`;
                }
                el.classList.remove('brise-io-pending');
                el.classList.add('brise-io-visible');
                observer.unobserve(el);
            });
        },
        { threshold: 0.1, rootMargin: '0px 0px -40px 0px' }
    );

    nodes.forEach((el) => {
        const rect = el.getBoundingClientRect();
        if (rect.top < vh * 0.94) {
            el.classList.add('brise-io-visible');
        } else {
            el.classList.add('brise-io-pending');
            observer.observe(el);
        }
    });
}

/**
 * Global Cursor-Reactive Curved Silk-Wave Background Canvas
 * Renders 5 flowing khaki & whisper-burgundy aroma ribbons bending gently toward the mouse
 */
export function initBriseAmbientSilk() {
    const canvas = document.getElementById('brise-ambient-silk');
    if (!canvas) return;

    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const reduced = prefersReducedMotion();
    let w = 0;
    let h = 0;

    let targetMx = 0.62;
    let targetMy = 0.42;
    let currMx = 0.62;
    let currMy = 0.42;
    let targetScroll = window.scrollY || 0;
    let currScroll = targetScroll;

    const resize = () => {
        // Half-res internal canvas scaled smoothly with CSS for silky 60fps curves
        w = Math.max(320, Math.round(window.innerWidth * 0.5));
        h = Math.max(320, Math.round(window.innerHeight * 0.5));
        canvas.width = w;
        canvas.height = h;
    };

    resize();

    const ribbons = [
        { yBase: 0.18, amp: 22, freq: 0.0085, speed: 0.95, color: 'rgba(201, 178, 148, 0.25)', width: 1.7 },
        { yBase: 0.36, amp: 30, freq: 0.007, speed: -0.8, color: 'rgba(107, 29, 35, 0.11)', width: 1.45 },
        { yBase: 0.54, amp: 26, freq: 0.0095, speed: 1.1, color: 'rgba(201, 178, 148, 0.23)', width: 1.85 },
        { yBase: 0.72, amp: 24, freq: 0.0075, speed: -0.7, color: 'rgba(36, 26, 21, 0.08)', width: 1.2 },
        { yBase: 0.88, amp: 18, freq: 0.0105, speed: 0.85, color: 'rgba(107, 29, 35, 0.09)', width: 1.15 },
    ];

    const drawFrame = (now) => {
        const t = reduced ? 0 : now * 0.00042;
        const mx = currMx * w;
        const my = currMy * h;

        ctx.clearRect(0, 0, w, h);

        // Soft warm cursor-following crema aura
        const halo = ctx.createRadialGradient(mx, my, 6, mx, my, Math.max(w, h) * 0.42);
        halo.addColorStop(0, 'rgba(201, 178, 148, 0.22)');
        halo.addColorStop(0.5, 'rgba(107, 29, 35, 0.045)');
        halo.addColorStop(1, 'rgba(246, 241, 231, 0)');
        ctx.fillStyle = halo;
        ctx.fillRect(0, 0, w, h);

        // Scroll phase makes ribbons glide smoothly as you read down the page
        const scrollPhase = currScroll * 0.0018;

        for (const rb of ribbons) {
            ctx.beginPath();
            const baseY = rb.yBase * h;
            for (let x = 0; x <= w; x += 14) {
                const distMouse = Math.hypot(x - mx, baseY - my);
                const pull = Math.exp(-(distMouse * distMouse) / (w * w * 0.085)) * ((my - baseY) * 0.36);
                const wave =
                    Math.sin(x * rb.freq + t * rb.speed + scrollPhase * rb.speed) * rb.amp +
                    Math.cos(x * rb.freq * 1.55 - t * rb.speed * 0.65 - scrollPhase * 0.6) * (rb.amp * 0.42);
                const y = baseY + wave + pull;
                if (x === 0) ctx.moveTo(x, y);
                else ctx.lineTo(x, y);
            }
            ctx.strokeStyle = rb.color;
            ctx.lineWidth = rb.width;
            ctx.stroke();
        }
    };

    if (reduced) {
        drawFrame(0);
        return;
    }

    window.addEventListener(
        'pointermove',
        (e) => {
            if (e.pointerType !== 'mouse') return;
            targetMx = clamp01(e.clientX / (window.innerWidth || 1));
            targetMy = clamp01(e.clientY / (window.innerHeight || 1));
        },
        { passive: true }
    );
    window.addEventListener(
        'scroll',
        () => {
            targetScroll = window.scrollY || 0;
        },
        { passive: true }
    );
    window.addEventListener('resize', resize, { passive: true });

    let rafId = null;
    const loop = (now) => {
        if (document.hidden) {
            rafId = null;
            return;
        }
        currMx += (targetMx - currMx) * 0.065;
        currMy += (targetMy - currMy) * 0.065;
        currScroll += (targetScroll - currScroll) * 0.12;
        drawFrame(now);
        rafId = requestAnimationFrame(loop);
    };

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && rafId === null) {
            rafId = requestAnimationFrame(loop);
        }
    });

    if (!document.hidden) {
        rafId = requestAnimationFrame(loop);
    }
}

/**
 * Scroll-Linked Typography Drift ([data-scroll-drift]) & Floating Coffee Beans ([data-scroll-bean])
 * Single unified passive scroll + RAF pass across all landing sections (GPU translate3d + rotate)
 */
export function initBriseScrollChoreography() {
    const driftNodes = Array.from(document.querySelectorAll('[data-scroll-drift]'));
    const beanNodes = Array.from(document.querySelectorAll('[data-scroll-bean]'));
    if (!driftNodes.length && !beanNodes.length) return;
    if (prefersReducedMotion()) return;

    let pending = false;

    const update = () => {
        pending = false;
        const vh = window.innerHeight || 800;

        for (const el of driftNodes) {
            const rect = el.getBoundingClientRect();
            if (rect.bottom < -120 || rect.top > vh + 120) continue;
            // Normalized progress -1 (below center) to +1 (above center)
            const centerOffset = (rect.top + rect.height * 0.5 - vh * 0.5) / vh;
            const amount = parseFloat(el.getAttribute('data-scroll-drift') || '40');
            const tx = (centerOffset * amount).toFixed(2);
            el.style.transform = `translate3d(${tx}px, 0, 0)`;
        }

        for (const el of beanNodes) {
            const rect = el.getBoundingClientRect();
            if (rect.bottom < -160 || rect.top > vh + 160) continue;
            const centerOffset = (rect.top + rect.height * 0.5 - vh * 0.5) / vh;
            const speedY = parseFloat(el.getAttribute('data-bean-y') || '36');
            const speedX = parseFloat(el.getAttribute('data-bean-x') || '12');
            const baseRot = parseFloat(el.getAttribute('data-bean-base-rot') || '0');
            const spin = parseFloat(el.getAttribute('data-bean-spin') || '42');
            const ty = (centerOffset * speedY).toFixed(2);
            const tx = (centerOffset * speedX).toFixed(2);
            const rot = (baseRot + centerOffset * spin).toFixed(2);
            el.style.transform = `translate3d(${tx}px, ${ty}px, 0) rotate(${rot}deg)`;
        }
    };

    const schedule = () => {
        if (pending) return;
        pending = true;
        requestAnimationFrame(update);
    };

    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule, { passive: true });
    update();
}
