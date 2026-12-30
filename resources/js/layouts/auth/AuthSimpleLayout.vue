<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    CalendarCheck,
    ClipboardList,
    Moon,
    Package,
    Sun,
} from 'lucide-vue-next';
import type { Component } from 'vue';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    shallowRef,
    useTemplateRef,
} from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { useAppearance } from '@/composables/useAppearance';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();

const page = usePage();
const isLoginPage = computed(() => page.component === 'auth/Login');

const { resolvedAppearance, updateAppearance } = useAppearance();
const isMounted = shallowRef(false);
const prefersReducedMotion = shallowRef(false);

function toggleTheme(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark');
}

type FeatureKey = 'supplies' | 'equipment' | 'requests';

const features: Array<{
    key: FeatureKey;
    label: string;
    hint: string;
    summary: string;
    icon: Component;
}> = [
    {
        key: 'supplies',
        label: 'Track supplies',
        hint: 'Stock levels and alerts',
        summary:
            'Check what is in stock, spot low supplies early, and plan when to restock.',
        icon: Package,
    },
    {
        key: 'equipment',
        label: 'Book equipment',
        hint: 'Shared campus assets',
        summary:
            'Reserve projectors and other shared equipment for the dates you need.',
        icon: CalendarCheck,
    },
    {
        key: 'requests',
        label: 'Request supplies',
        hint: 'Approvals and releases',
        summary:
            'Send a request for supplies and follow it from approval to release.',
        icon: ClipboardList,
    },
];

const activeFeature = shallowRef<FeatureKey>('supplies');
const activeFeatureData = computed(
    () =>
        features.find((item) => item.key === activeFeature.value) ??
        features[0],
);

// Direct DOM refs for zero-VDOM, 120fps GPU-composited motion
const stageRef = useTemplateRef<HTMLElement>('stageEl');
const canvasRef = useTemplateRef<HTMLCanvasElement>('constellationCanvas');
const gridLayerRef = useTemplateRef<HTMLElement>('gridLayerEl');
const farLayerRef = useTemplateRef<HTMLElement>('farLayerEl');
const midLayerRef = useTemplateRef<HTMLElement>('midLayerEl');
const emblemTiltRef = useTemplateRef<HTMLElement>('emblemTiltEl');
const emblemSheenRef = useTemplateRef<HTMLElement>('emblemSheenEl');

const isSpinning = shallowRef(false);

// Mutable physics state (kept outside Vue reactivity for 0-jank frame pacing)
let pointerInside = false;
let targetX = 0;
let targetY = 0;
let fastX = 0; // Crisp inner spotlight & cursor node
let fastY = 0;
let slowX = 0; // Silky weighted liquid outer aura
let slowY = 0;
let prevFastX = 0;
let prevFastY = 0;
let parX = 0;
let parY = 0;
let parVelX = 0;
let parVelY = 0;
let gridOpacity = 0.32;
let stageWidth = 0;
let stageHeight = 0;
let lastFrameTime = 0;
let animFrameId: number | null = null;
let spinTimer: number | undefined;
let resizeObserver: ResizeObserver | null = null;

type Particle = {
    x: number;
    y: number;
    vx: number;
    vy: number;
    size: number;
    baseAlpha: number;
    shape: 'diamond' | 'hex' | 'dot';
    tone: 'gold' | 'ivory' | 'rose';
    angle: number;
    spin: number;
    phase: number;
};

type TrailSpark = {
    x: number;
    y: number;
    vx: number;
    vy: number;
    size: number;
    alpha: number;
    angle: number;
};

type Ripple = {
    x: number;
    y: number;
    radius: number;
    maxRadius: number;
    alpha: number;
    echoRadius: number;
    echoAlpha: number;
};

let particles: Particle[] = [];
const trailSparks: TrailSpark[] = [];
const ripples: Ripple[] = [];

function createParticles(width: number, height: number): Particle[] {
    const count = Math.max(
        34,
        Math.min(54, Math.floor((width * height) / 12200)),
    );
    const shapes: Particle['shape'][] = ['diamond', 'hex', 'dot', 'dot'];
    const tones: Particle['tone'][] = ['gold', 'gold', 'ivory', 'rose'];

    return Array.from({ length: count }, (_, i) => {
        const seed = (i * 137.508) % 360;
        const rad = (seed * Math.PI) / 180;
        const rx = ((i + 0.5) / count) * width;
        const ry = (((i * 73) % 100) / 100) * height;

        return {
            x: (rx + Math.cos(rad) * 34 + width) % width,
            y: (ry + Math.sin(rad) * 34 + height) % height,
            vx: Math.cos(rad) * 14,
            vy: Math.sin(rad) * 14,
            size: i % 5 === 0 ? 5.4 : i % 3 === 0 ? 3.4 : 2.1,
            baseAlpha: i % 4 === 0 ? 0.54 : 0.34,
            shape: shapes[i % shapes.length],
            tone: tones[i % tones.length],
            angle: rad,
            spin: (i % 2 === 0 ? 1 : -1) * 0.45,
            phase: i * 0.7,
        };
    });
}

function particleColor(tone: Particle['tone'], alpha: number): string {
    if (tone === 'gold') {
        return `rgba(234, 197, 112, ${alpha})`;
    }

    if (tone === 'rose') {
        return `rgba(226, 128, 152, ${alpha})`;
    }

    return `rgba(248, 241, 232, ${alpha})`;
}

function drawPolygon(
    ctx: CanvasRenderingContext2D,
    x: number,
    y: number,
    radius: number,
    sides: number,
    angle: number,
): void {
    ctx.beginPath();

    for (let i = 0; i < sides; i++) {
        const theta = angle + (i * Math.PI * 2) / sides;
        const px = x + Math.cos(theta) * radius;
        const py = y + Math.sin(theta) * radius;

        if (i === 0) {
            ctx.moveTo(px, py);
        } else {
            ctx.lineTo(px, py);
        }
    }

    ctx.closePath();
}

let lastWrittenFastX = Number.NaN;
let lastWrittenFastY = Number.NaN;
let lastWrittenSlowX = Number.NaN;
let lastWrittenSlowY = Number.NaN;
let lastWrittenGridOpacity = Number.NaN;
let lastWrittenParX = Number.NaN;
let lastWrittenParY = Number.NaN;
let stageRect: DOMRect | null = null;
let reducedMotionMediaQuery: MediaQueryList | null = null;

function applyDomTransforms(): void {
    const stage = stageRef.value;

    if (!stage || stageWidth <= 0 || stageHeight <= 0) {
        return;
    }

    // Only touch CSS variables when values visibly change, avoiding idle non-composited repaints
    if (
        Number.isNaN(lastWrittenFastX) ||
        Math.abs(fastX - lastWrittenFastX) > 0.1 ||
        Math.abs(fastY - lastWrittenFastY) > 0.1
    ) {
        stage.style.setProperty('--fast-x', `${fastX.toFixed(1)}px`);
        stage.style.setProperty('--fast-y', `${fastY.toFixed(1)}px`);
        lastWrittenFastX = fastX;
        lastWrittenFastY = fastY;
    }

    if (
        Number.isNaN(lastWrittenSlowX) ||
        Math.abs(slowX - lastWrittenSlowX) > 0.1 ||
        Math.abs(slowY - lastWrittenSlowY) > 0.1
    ) {
        stage.style.setProperty('--slow-x', `${slowX.toFixed(1)}px`);
        stage.style.setProperty('--slow-y', `${slowY.toFixed(1)}px`);
        lastWrittenSlowX = slowX;
        lastWrittenSlowY = slowY;
    }

    if (
        gridLayerRef.value &&
        (Number.isNaN(lastWrittenGridOpacity) ||
            Math.abs(gridOpacity - lastWrittenGridOpacity) > 0.002)
    ) {
        gridLayerRef.value.style.opacity = gridOpacity.toFixed(3);
        lastWrittenGridOpacity = gridOpacity;
    }

    if (
        Number.isNaN(lastWrittenParX) ||
        Math.abs(parX - lastWrittenParX) > 0.001 ||
        Math.abs(parY - lastWrittenParY) > 0.001
    ) {
        lastWrittenParX = parX;
        lastWrittenParY = parY;

        if (farLayerRef.value) {
            farLayerRef.value.style.transform = `translate3d(${(parX * -18).toFixed(2)}px, ${(parY * -18).toFixed(2)}px, 0)`;
        }

        if (midLayerRef.value) {
            midLayerRef.value.style.transform = `translate3d(${(parX * 22).toFixed(2)}px, ${(parY * 22).toFixed(2)}px, 0)`;
        }

        if (emblemTiltRef.value) {
            const tx = (parX * 7).toFixed(2);
            const ty = (parY * 7).toFixed(2);
            const rx = (parY * -15).toFixed(2);
            const ry = (parX * 15).toFixed(2);
            emblemTiltRef.value.style.transform = `translate3d(${tx}px, ${ty}px, 0) rotateX(${rx}deg) rotateY(${ry}deg)`;
        }

        if (emblemSheenRef.value) {
            const sx = (50 + parX * 38).toFixed(1);
            const sy = (50 + parY * 38).toFixed(1);
            emblemSheenRef.value.style.background = `radial-gradient(circle at ${sx}% ${sy}%, rgba(255, 244, 214, 0.34), transparent 62%)`;
        }
    }
}

function renderFrame(timestamp: number, animate: boolean): void {
    const canvas = canvasRef.value;

    if (!canvas || stageWidth <= 0 || stageHeight <= 0) {
        return;
    }

    const ctx = canvas.getContext('2d');

    if (!ctx) {
        return;
    }

    // Clamped delta time (in seconds) ensures identical silky speed at 60Hz, 120Hz, 144Hz+
    const dt = lastFrameTime
        ? Math.min(0.05, Math.max(0.001, (timestamp - lastFrameTime) / 1000))
        : 1 / 60;
    lastFrameTime = timestamp;

    if (animate) {
        // Exponential frame-rate-independent smoothing (zero jitter)
        const fastEase = 1 - Math.exp(-12 * dt);
        const slowEase = 1 - Math.exp(-3.4 * dt);

        prevFastX = fastX;
        prevFastY = fastY;
        fastX += (targetX - fastX) * fastEase;
        fastY += (targetY - fastY) * fastEase;
        slowX += (targetX - slowX) * slowEase;
        slowY += (targetY - slowY) * slowEase;

        // Spawn subtle stardust prism sparks along brisk pointer motion
        const moveDist = Math.hypot(fastX - prevFastX, fastY - prevFastY);

        if (pointerInside && moveDist > 2.2 && trailSparks.length < 32) {
            const angle = Math.atan2(fastY - prevFastY, fastX - prevFastX);
            trailSparks.push({
                x: fastX + (Math.random() - 0.5) * 10,
                y: fastY + (Math.random() - 0.5) * 10,
                vx: -Math.cos(angle) * (10 + Math.random() * 14),
                vy: -Math.sin(angle) * (10 + Math.random() * 14) - 6,
                size: 1.6 + Math.random() * 2.2,
                alpha: Math.min(0.68, 0.25 + moveDist * 0.03),
                angle: Math.random() * Math.PI,
            });
        }

        // Critically-damped spring physics for 3D parallax & emblem tilt
        const targetParX = pointerInside ? (fastX / stageWidth - 0.5) * 2 : 0;
        const targetParY = pointerInside ? (fastY / stageHeight - 0.5) * 2 : 0;
        const stiffness = 68;
        const damping = 13;
        const ax = (targetParX - parX) * stiffness - parVelX * damping;
        const ay = (targetParY - parY) * stiffness - parVelY * damping;
        parVelX += ax * dt;
        parVelY += ay * dt;
        parX += parVelX * dt;
        parY += parVelY * dt;

        const targetGridOpacity = pointerInside ? 0.95 : 0.28;
        gridOpacity +=
            (targetGridOpacity - gridOpacity) * (1 - Math.exp(-6 * dt));
    }

    applyDomTransforms();

    ctx.clearRect(0, 0, stageWidth, stageHeight);

    // 1. Soft liquid atmospheric bokeh glow trailing the slow cursor
    const liquidGrad = ctx.createRadialGradient(
        slowX,
        slowY,
        0,
        slowX,
        slowY,
        240,
    );
    liquidGrad.addColorStop(
        0,
        pointerInside
            ? 'rgba(232, 194, 108, 0.11)'
            : 'rgba(232, 194, 108, 0.05)',
    );
    liquidGrad.addColorStop(0.55, 'rgba(148, 28, 66, 0.07)');
    liquidGrad.addColorStop(1, 'rgba(0, 0, 0, 0)');
    ctx.fillStyle = liquidGrad;
    ctx.fillRect(0, 0, stageWidth, stageHeight);

    // 2. Dual concentric hexagonal click ripples
    for (let i = ripples.length - 1; i >= 0; i--) {
        const ripple = ripples[i];

        if (animate) {
            const easeOut = 1 - ripple.radius / ripple.maxRadius;
            ripple.radius += (115 + easeOut * 210) * dt;
            ripple.alpha *= Math.exp(-2.8 * dt);
            ripple.echoRadius = Math.max(0, ripple.radius - 26);
            ripple.echoAlpha = ripple.alpha * 0.55;
        }

        if (ripple.radius >= ripple.maxRadius || ripple.alpha < 0.012) {
            ripples.splice(i, 1);
            continue;
        }

        drawPolygon(ctx, ripple.x, ripple.y, ripple.radius, 6, Math.PI / 6);
        ctx.strokeStyle = `rgba(239, 208, 125, ${ripple.alpha})`;
        ctx.lineWidth = 1.35;
        ctx.stroke();

        if (ripple.echoRadius > 8) {
            drawPolygon(
                ctx,
                ripple.x,
                ripple.y,
                ripple.echoRadius,
                6,
                Math.PI / 6,
            );
            ctx.strokeStyle = `rgba(250, 245, 236, ${ripple.echoAlpha})`;
            ctx.lineWidth = 0.85;
            ctx.stroke();
        }
    }

    // 3. Fading prismatic cursor trail sparks
    for (let i = trailSparks.length - 1; i >= 0; i--) {
        const s = trailSparks[i];

        if (animate) {
            s.x += s.vx * dt;
            s.y += s.vy * dt;
            s.vx *= Math.exp(-3.2 * dt);
            s.vy *= Math.exp(-3.2 * dt);
            s.alpha -= 1.05 * dt;
            s.angle += 1.6 * dt;
        }

        if (s.alpha <= 0.01) {
            trailSparks.splice(i, 1);
            continue;
        }

        drawPolygon(ctx, s.x, s.y, s.size, 4, s.angle);
        ctx.fillStyle = `rgba(244, 217, 146, ${s.alpha})`;
        ctx.fill();
    }

    // 4. Magnetic floating prism constellation
    const linkRadius = 132;
    const linkRadiusSq = linkRadius * linkRadius;
    const cursorRadius = 210;
    const cursorRadiusSq = cursorRadius * cursorRadius;
    const dampFactor = Math.exp(-2.1 * dt);
    const timeSec = timestamp * 0.001;

    // Bucket constellation links into 3 alpha bands so we issue 3 strokes instead of 100+
    const linkBuckets: [number[], number[], number[]] = [[], [], []];

    for (let i = 0; i < particles.length; i++) {
        const p = particles[i];

        if (animate) {
            // Smooth harmonic idle drift so particles feel weightless in fluid
            p.vx += Math.cos(timeSec * 0.45 + p.phase) * 7.5 * dt;
            p.vy += Math.sin(timeSec * 0.38 + p.phase) * 7.5 * dt;
            p.angle += p.spin * dt;

            if (pointerInside) {
                const dx = fastX - p.x;
                const dy = fastY - p.y;
                const distSq = dx * dx + dy * dy;

                if (distSq < cursorRadiusSq) {
                    const dist = Math.sqrt(distSq);

                    if (dist > 34) {
                        const ratio = 1 - dist / cursorRadius;
                        const nx = dx / dist;
                        const ny = dy / dist;
                        p.vx += (nx * 140 - ny * 42) * ratio * ratio * dt;
                        p.vy += (ny * 140 + nx * 42) * ratio * ratio * dt;
                    } else if (dist > 0.5) {
                        p.vx -= (dx / dist) * 180 * dt;
                        p.vy -= (dy / dist) * 180 * dt;
                    }
                }
            }

            for (const ripple of ripples) {
                const dx = p.x - ripple.x;
                const dy = p.y - ripple.y;
                const dist = Math.hypot(dx, dy);

                if (Math.abs(dist - ripple.radius) < 26 && dist > 1) {
                    p.vx += (dx / dist) * 240 * dt;
                    p.vy += (dy / dist) * 240 * dt;
                }
            }

            p.vx *= dampFactor;
            p.vy *= dampFactor;
            p.x += p.vx * dt;
            p.y += p.vy * dt;

            if (p.x < -14) {
                p.x = stageWidth + 14;
            }

            if (p.x > stageWidth + 14) {
                p.x = -14;
            }

            if (p.y < -14) {
                p.y = stageHeight + 14;
            }

            if (p.y > stageHeight + 14) {
                p.y = -14;
            }
        }

        // Particle-to-particle subtle golden constellation threads (squared-dist fast reject)
        for (let j = i + 1; j < particles.length; j++) {
            const q = particles[j];
            const dx = p.x - q.x;
            const dy = p.y - q.y;
            const distSq = dx * dx + dy * dy;

            if (distSq < linkRadiusSq) {
                const ratio = 1 - Math.sqrt(distSq) / linkRadius;
                const bucketIdx = ratio > 0.66 ? 2 : ratio > 0.33 ? 1 : 0;
                linkBuckets[bucketIdx].push(p.x, p.y, q.x, q.y);
            }
        }

        // Luminous cursor-to-particle golden tether threads
        let proximityBoost = 0;

        if (pointerInside) {
            const dx = p.x - fastX;
            const dy = p.y - fastY;
            const distSq = dx * dx + dy * dy;

            if (distSq < cursorRadiusSq) {
                const ratio = 1 - Math.sqrt(distSq) / cursorRadius;
                const smoothRatio = ratio * ratio * (3 - 2 * ratio);
                proximityBoost = smoothRatio * 0.48;
                ctx.beginPath();
                ctx.moveTo(p.x, p.y);
                ctx.lineTo(fastX, fastY);
                ctx.strokeStyle = `rgba(244, 215, 138, ${smoothRatio * 0.38})`;
                ctx.lineWidth = 0.9 + smoothRatio * 0.55;
                ctx.stroke();
            }
        }

        const alpha = Math.min(0.96, p.baseAlpha + proximityBoost);
        const radius = p.size + proximityBoost * 2.4;

        if (p.shape === 'hex') {
            drawPolygon(ctx, p.x, p.y, radius * 1.15, 6, p.angle);
            ctx.strokeStyle = particleColor(p.tone, alpha);
            ctx.lineWidth = 1.15;
            ctx.stroke();
        } else if (p.shape === 'diamond') {
            drawPolygon(ctx, p.x, p.y, radius * 1.1, 4, p.angle);
            ctx.fillStyle = particleColor(p.tone, alpha * 0.82);
            ctx.fill();
        } else {
            ctx.beginPath();
            ctx.arc(p.x, p.y, radius, 0, Math.PI * 2);
            ctx.fillStyle = particleColor(p.tone, alpha);
            ctx.fill();
        }
    }

    const bucketAlphas = [0.04, 0.09, 0.14] as const;
    ctx.lineWidth = 0.8;

    for (let b = 0; b < 3; b++) {
        const segs = linkBuckets[b];

        if (segs.length === 0) {
            continue;
        }

        ctx.beginPath();

        for (let k = 0; k < segs.length; k += 4) {
            ctx.moveTo(segs[k], segs[k + 1]);
            ctx.lineTo(segs[k + 2], segs[k + 3]);
        }

        ctx.strokeStyle = `rgba(234, 197, 112, ${bucketAlphas[b]})`;
        ctx.stroke();
    }

    // 5. Crisp cursor optical node & delicate outer ring
    if (pointerInside) {
        ctx.beginPath();
        ctx.arc(fastX, fastY, 14, 0, Math.PI * 2);
        ctx.strokeStyle = 'rgba(239, 208, 125, 0.28)';
        ctx.lineWidth = 1;
        ctx.stroke();

        ctx.beginPath();
        ctx.arc(fastX, fastY, 3, 0, Math.PI * 2);
        ctx.fillStyle = 'rgba(250, 236, 194, 0.9)';
        ctx.fill();
    }

    if (animate) {
        animFrameId = window.requestAnimationFrame((nextTs) =>
            renderFrame(nextTs, true),
        );
    }
}

function stopAnimationLoop(): void {
    if (animFrameId !== null) {
        window.cancelAnimationFrame(animFrameId);
        animFrameId = null;
    }

    lastFrameTime = 0;
}

function startAnimationLoop(): void {
    if (
        animFrameId !== null ||
        prefersReducedMotion.value ||
        document.hidden ||
        stageWidth <= 0 ||
        stageHeight <= 0
    ) {
        return;
    }

    lastFrameTime = 0;
    animFrameId = window.requestAnimationFrame((ts) => renderFrame(ts, true));
}

function handleVisibilityChange(): void {
    if (document.hidden) {
        stopAnimationLoop();
    } else {
        startAnimationLoop();
    }
}

function handleReducedMotionChange(event: MediaQueryListEvent): void {
    prefersReducedMotion.value = event.matches;

    if (event.matches) {
        stopAnimationLoop();
        renderFrame(performance.now(), false);
    } else {
        startAnimationLoop();
    }
}

function syncCanvasSize(): void {
    const stage = stageRef.value;
    const canvas = canvasRef.value;

    if (!stage || !canvas) {
        return;
    }

    const rect = stage.getBoundingClientRect();
    stageRect = rect;

    if (rect.width === 0 || rect.height === 0) {
        stopAnimationLoop();
        stageWidth = 0;
        stageHeight = 0;

        return;
    }

    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    stageWidth = rect.width;
    stageHeight = rect.height;
    canvas.width = Math.round(stageWidth * dpr);
    canvas.height = Math.round(stageHeight * dpr);

    const ctx = canvas.getContext('2d');
    ctx?.setTransform(dpr, 0, 0, dpr, 0, 0);

    if (particles.length === 0) {
        fastX = stageWidth * 0.48;
        fastY = stageHeight * 0.36;
        slowX = fastX;
        slowY = fastY;
        targetX = fastX;
        targetY = fastY;
        prevFastX = fastX;
        prevFastY = fastY;
        particles = createParticles(stageWidth, stageHeight);
    }

    if (prefersReducedMotion.value) {
        renderFrame(performance.now(), false);
    } else {
        startAnimationLoop();
    }
}

function handleStagePointerMove(event: PointerEvent): void {
    const stage = stageRef.value;

    if (!stage) {
        return;
    }

    const rect = stageRect ?? stage.getBoundingClientRect();
    targetX = event.clientX - rect.left;
    targetY = event.clientY - rect.top;
    pointerInside = true;
}

function handleStagePointerLeave(): void {
    pointerInside = false;
}

function handleStageClick(event: MouseEvent): void {
    if (prefersReducedMotion.value) {
        return;
    }

    const stage = stageRef.value;

    if (!stage) {
        return;
    }

    const rect = stageRect ?? stage.getBoundingClientRect();
    ripples.push({
        x: event.clientX - rect.left,
        y: event.clientY - rect.top,
        radius: 10,
        maxRadius: 195,
        alpha: 0.58,
        echoRadius: 0,
        echoAlpha: 0,
    });
}

function handleCardPointerMove(event: PointerEvent): void {
    const el = event.currentTarget as HTMLElement | null;

    if (!el) {
        return;
    }

    const rect = el.getBoundingClientRect();
    el.style.setProperty(
        '--card-x',
        `${(event.clientX - rect.left).toFixed(1)}px`,
    );
    el.style.setProperty(
        '--card-y',
        `${(event.clientY - rect.top).toFixed(1)}px`,
    );
}

function triggerEmblemSpin(): void {
    if (prefersReducedMotion.value || isSpinning.value) {
        return;
    }

    isSpinning.value = true;
    window.clearTimeout(spinTimer);
    spinTimer = window.setTimeout(() => {
        isSpinning.value = false;
    }, 700);
}

onMounted(() => {
    isMounted.value = true;
    reducedMotionMediaQuery = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    );
    prefersReducedMotion.value = reducedMotionMediaQuery.matches;
    reducedMotionMediaQuery.addEventListener(
        'change',
        handleReducedMotionChange,
    );
    document.addEventListener('visibilitychange', handleVisibilityChange);

    syncCanvasSize();

    if (stageRef.value && typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(() => syncCanvasSize());
        resizeObserver.observe(stageRef.value);
    }

    if (prefersReducedMotion.value) {
        renderFrame(performance.now(), false);
    } else {
        startAnimationLoop();
    }
});

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
    reducedMotionMediaQuery?.removeEventListener(
        'change',
        handleReducedMotionChange,
    );
    document.removeEventListener('visibilitychange', handleVisibilityChange);

    if (typeof window !== 'undefined') {
        window.clearTimeout(spinTimer);
        stopAnimationLoop();
    }
});
</script>

<template>
    <main
        class="min-h-svh bg-background text-foreground selection:bg-[#d6ae5a]/35 selection:text-foreground"
    >
        <div class="mx-auto grid min-h-svh grid-cols-1 lg:grid-cols-12">
            <!-- Left Interactive Liquid-Motion Stage (Desktop, 120fps zero-VDOM physics) -->
            <section
                ref="stageEl"
                class="relative hidden overflow-hidden border-r border-white/10 bg-[#19050d] px-8 py-8 text-[#f6f1ea] lg:col-span-6 lg:flex lg:flex-col lg:justify-between xl:px-14 xl:py-12"
                style="
                    background-image:
                        radial-gradient(
                            26rem 22rem at var(--fast-x, 48%) var(--fast-y, 36%),
                            rgba(239, 208, 125, 0.14),
                            transparent 64%
                        ),
                        radial-gradient(
                            38rem 32rem at var(--slow-x, 48%) var(--slow-y, 36%),
                            rgba(166, 30, 74, 0.24),
                            transparent 68%
                        ),
                        radial-gradient(
                            46rem 36rem at 10% 8%,
                            rgba(138, 22, 58, 0.42),
                            transparent 66%
                        ),
                        radial-gradient(
                            38rem 32rem at 92% 94%,
                            rgba(104, 16, 44, 0.34),
                            transparent 64%
                        );
                "
                @pointermove="handleStagePointerMove"
                @pointerleave="handleStagePointerLeave"
                @click="handleStageClick"
            >
                <!-- Layer 1: Cursor-Illuminated Brass Architectural Drafting Grid -->
                <div
                    ref="gridLayerEl"
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0"
                    style="
                        opacity: 0.28;
                        background-image:
                            linear-gradient(
                                to right,
                                rgba(236, 202, 118, 0.24) 1px,
                                transparent 1px
                            ),
                            linear-gradient(
                                to bottom,
                                rgba(236, 202, 118, 0.24) 1px,
                                transparent 1px
                            );
                        background-size: 44px 44px;
                        mask-image: radial-gradient(
                            260px circle at var(--fast-x, 48%)
                                var(--fast-y, 36%),
                            black 0%,
                            transparent 78%
                        );
                        -webkit-mask-image: radial-gradient(
                            260px circle at var(--fast-x, 48%)
                                var(--fast-y, 36%),
                            black 0%,
                            transparent 78%
                        );
                    "
                />

                <!-- Layer 2: 120fps Interactive Constellation, Stardust Trail & Ripple Canvas -->
                <canvas
                    ref="constellationCanvas"
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 h-full w-full"
                />

                <!-- Layer 3: Far Spring-Parallax Architectural Geometry -->
                <div
                    ref="farLayerEl"
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 will-change-transform"
                >
                    <svg
                        viewBox="0 0 420 420"
                        fill="none"
                        class="prism-orbit-ring absolute -top-24 -right-24 size-[24rem] text-[#e2be6b]/16"
                    >
                        <circle
                            cx="210"
                            cy="210"
                            r="176"
                            stroke="currentColor"
                            stroke-width="1"
                            stroke-dasharray="5 9"
                        />
                        <polygon
                            points="210,56 343,133 343,287 210,364 77,287 77,133"
                            stroke="currentColor"
                            stroke-width="1.2"
                        />
                        <circle cx="210" cy="56" r="3" fill="currentColor" />
                        <circle cx="343" cy="287" r="3" fill="currentColor" />
                    </svg>

                    <svg
                        viewBox="0 0 360 360"
                        fill="none"
                        class="prism-orbit-ring-reverse absolute -right-16 -bottom-24 size-[21rem] text-[#f4ebe0]/11"
                    >
                        <polygon
                            points="180,36 305,108 305,252 180,324 55,252 55,108"
                            stroke="currentColor"
                            stroke-width="1.2"
                        />
                        <polygon
                            points="180,88 260,134 260,226 180,272 100,226 100,134"
                            stroke="#e2be6b"
                            stroke-opacity="0.38"
                            stroke-width="1"
                            stroke-dasharray="4 6"
                        />
                    </svg>
                </div>

                <!-- Layer 4: Mid Spring-Parallax Floating Isometric Mini-Prisms -->
                <div
                    ref="midLayerEl"
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 will-change-transform"
                >
                    <svg
                        viewBox="0 0 64 64"
                        fill="none"
                        class="prism-float-alt absolute top-[17%] right-[12%] size-14 opacity-60"
                    >
                        <polygon
                            points="32,8 52,19 32,30 12,19"
                            fill="#fbf6ec"
                            fill-opacity="0.24"
                            stroke="#e2be6b"
                            stroke-opacity="0.6"
                            stroke-width="1.2"
                        />
                        <polygon
                            points="12,19 32,30 32,54 12,43"
                            fill="#faf7f2"
                            fill-opacity="0.09"
                            stroke="#faf7f2"
                            stroke-opacity="0.34"
                            stroke-width="1.2"
                        />
                        <polygon
                            points="32,30 52,19 52,43 32,54"
                            fill="#e2be6b"
                            fill-opacity="0.22"
                            stroke="#e2be6b"
                            stroke-opacity="0.6"
                            stroke-width="1.2"
                        />
                    </svg>

                    <svg
                        viewBox="0 0 44 44"
                        fill="none"
                        class="prism-float-watermark absolute top-[46%] right-[8%] size-9 opacity-50"
                    >
                        <polygon
                            points="22,3 39,22 22,41 5,22"
                            fill="#e2be6b"
                            fill-opacity="0.16"
                            stroke="#e2be6b"
                            stroke-opacity="0.55"
                            stroke-width="1.25"
                        />
                        <circle
                            cx="22"
                            cy="22"
                            r="2.5"
                            fill="#efd07d"
                            fill-opacity="0.85"
                        />
                    </svg>

                    <svg
                        viewBox="0 0 36 36"
                        fill="none"
                        class="prism-float-alt absolute bottom-[16%] left-[7%] size-7 opacity-45"
                    >
                        <polygon
                            points="18,3 20.6,12.8 30.8,13.6 22.8,19.8 25.4,29.6 18,24 10.6,29.6 13.2,19.8 5.2,13.6 15.4,12.8"
                            fill="#efd07d"
                            fill-opacity="0.6"
                        />
                    </svg>
                </div>

                <!-- Foreground Content Rail -->
                <div
                    class="relative z-10 mx-auto flex h-full w-full max-w-[31rem] flex-col justify-between"
                >
                    <!-- Top Brand Wordmark & Campus Context -->
                    <div class="flex items-center justify-between gap-4">
                        <Link
                            :href="home()"
                            class="flex w-fit items-center gap-2.5 rounded-lg focus-visible:ring-2 focus-visible:ring-[#e2be6b] focus-visible:ring-offset-4 focus-visible:ring-offset-[#19050d] focus-visible:outline-none"
                            aria-label="PRISM home"
                        >
                            <span
                                class="text-sm leading-none font-semibold tracking-[0.26em] text-[#faf7f2] uppercase"
                            >
                                PRISM
                            </span>
                            <span
                                aria-hidden="true"
                                class="h-3.5 w-px bg-white/25"
                            />
                            <span
                                class="text-[11px] leading-none font-medium tracking-[0.14em] whitespace-nowrap text-[#e2be6b] uppercase"
                            >
                                PUP San Juan Campus
                            </span>
                        </Link>
                    </div>

                    <!-- Centerpiece: Spring-Physics 3D Medallion + Headline + Sheen Cards -->
                    <div class="my-auto py-6">
                        <div class="mb-7 flex items-center gap-5">
                            <button
                                type="button"
                                aria-label="Spin the PRISM logo"
                                title="Click to spin the logo"
                                class="group relative flex size-32 shrink-0 cursor-pointer items-center justify-center rounded-full focus-visible:ring-2 focus-visible:ring-[#e2be6b] focus-visible:ring-offset-4 focus-visible:ring-offset-[#19050d] focus-visible:outline-none"
                                style="perspective: 720px"
                                @click.stop="triggerEmblemSpin"
                            >
                                <svg
                                    aria-hidden="true"
                                    viewBox="0 0 140 140"
                                    fill="none"
                                    class="prism-orbit-ring pointer-events-none absolute inset-0 size-full text-[#e2be6b]/45 transition-colors duration-300 group-hover:text-[#efd07d]/85"
                                >
                                    <circle
                                        cx="70"
                                        cy="70"
                                        r="65"
                                        stroke="currentColor"
                                        stroke-width="1.1"
                                        stroke-dasharray="4 7"
                                    />
                                    <circle
                                        cx="70"
                                        cy="5"
                                        r="3"
                                        fill="currentColor"
                                    />
                                    <circle
                                        cx="70"
                                        cy="135"
                                        r="2"
                                        fill="currentColor"
                                        fill-opacity="0.65"
                                    />
                                </svg>

                                <svg
                                    aria-hidden="true"
                                    viewBox="0 0 112 112"
                                    fill="none"
                                    class="prism-orbit-ring-reverse pointer-events-none absolute inset-3 size-[calc(100%-1.5rem)] text-[#f5eee2]/28 transition-colors duration-300 group-hover:text-[#e2be6b]/65"
                                >
                                    <circle
                                        cx="56"
                                        cy="56"
                                        r="51"
                                        stroke="currentColor"
                                        stroke-width="1"
                                        stroke-dasharray="44 26 16 26"
                                    />
                                </svg>

                                <!-- Spring-Damped 3D Emblem with Dynamic Specular Sheen -->
                                <div
                                    ref="emblemTiltEl"
                                    class="relative will-change-transform"
                                >
                                    <div
                                        class="relative overflow-hidden rounded-[1.25rem] transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:scale-108"
                                        :class="{
                                            'prism-spin-once': isSpinning,
                                        }"
                                    >
                                        <AppLogoIcon
                                            class="size-[5.15rem] drop-shadow-[0_16px_28px_rgba(0,0,0,0.7)]"
                                        />
                                        <span
                                            ref="emblemSheenEl"
                                            aria-hidden="true"
                                            class="pointer-events-none absolute inset-0 mix-blend-soft-light"
                                        />
                                    </div>
                                </div>
                            </button>

                            <div class="min-w-0 space-y-1.5">
                                <p
                                    class="font-mono text-[11px] font-semibold tracking-[0.14em] text-[#e2be6b] uppercase"
                                >
                                    Property and supply system
                                </p>
                                <p
                                    class="text-xs leading-relaxed text-[#d7cbc3]"
                                >
                                    For faculty and staff of PUP San Juan
                                    Campus.
                                </p>
                            </div>
                        </div>

                        <!-- Editorial Headline -->
                        <div class="space-y-3">
                            <p
                                class="font-display text-[2.35rem] leading-[1.1] font-normal tracking-[-0.025em] text-balance text-[#faf7f2] xl:text-[2.75rem]"
                            >
                                Property and supplies,
                                <span class="text-[#efd07d]">made simple.</span>
                            </p>
                            <p
                                class="max-w-[27.5rem] text-[0.94rem] leading-relaxed text-[#dfd5cd]"
                            >
                                Manage campus supplies, equipment, and requests
                                in one organized place.
                            </p>
                        </div>

                        <!-- Interactive Per-Card Sheen Feature Cards -->
                        <div class="mt-7 space-y-3.5">
                            <div
                                class="grid grid-cols-3 gap-2.5"
                                role="tablist"
                                aria-label="What you can do in PRISM"
                            >
                                <button
                                    v-for="item in features"
                                    :key="item.key"
                                    type="button"
                                    role="tab"
                                    :aria-selected="activeFeature === item.key"
                                    class="prism-feature-card group relative flex min-w-0 cursor-pointer flex-col items-start rounded-xl border p-3 text-left backdrop-blur-xs transition-[transform,border-color,background-color,box-shadow] duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] hover:-translate-y-1.5 focus-visible:ring-2 focus-visible:ring-[#e2be6b] focus-visible:outline-none motion-reduce:hover:translate-y-0 xl:p-3.5"
                                    :class="
                                        activeFeature === item.key
                                            ? 'border-[#e2be6b]/70 bg-[#36101f]/90 text-[#faf7f2] shadow-[0_16px_30px_-12px_rgba(0,0,0,0.68)]'
                                            : 'border-white/12 bg-white/[0.045] text-[#d5c8bf] hover:border-[#e2be6b]/45 hover:bg-[#2c0c19]/80 hover:text-[#faf7f2]'
                                    "
                                    @pointermove="handleCardPointerMove"
                                    @mouseenter="activeFeature = item.key"
                                    @focus="activeFeature = item.key"
                                    @click.stop="activeFeature = item.key"
                                >
                                    <span
                                        class="mb-2.5 flex size-8 items-center justify-center rounded-lg border transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:scale-110 group-hover:-rotate-6"
                                        :class="
                                            activeFeature === item.key
                                                ? 'border-[#e2be6b]/50 bg-[#e2be6b]/18 text-[#efd07d]'
                                                : 'border-white/12 bg-white/[0.06] text-[#e2be6b]'
                                        "
                                    >
                                        <component
                                            :is="item.icon"
                                            aria-hidden="true"
                                            class="size-4"
                                        />
                                    </span>
                                    <span
                                        class="text-xs leading-snug font-semibold text-[#faf7f2]"
                                    >
                                        {{ item.label }}
                                    </span>
                                    <span
                                        class="mt-0.5 text-[11px] leading-snug text-[#c9bbb1]"
                                    >
                                        {{ item.hint }}
                                    </span>
                                </button>
                            </div>

                            <!-- Live Plain-English Highlight Bar -->
                            <div
                                class="flex min-h-[3.75rem] items-center rounded-xl border border-white/10 bg-black/25 px-4 py-2.5 backdrop-blur-xs"
                            >
                                <Transition name="prism-deck" mode="out-in">
                                    <p
                                        :key="activeFeatureData.key"
                                        class="text-xs leading-relaxed text-[#e6dcd4]"
                                    >
                                        <strong
                                            class="mr-1.5 font-semibold text-[#efd07d]"
                                            >{{
                                                activeFeatureData.label
                                            }}:</strong
                                        >
                                        {{ activeFeatureData.summary }}
                                    </p>
                                </Transition>
                            </div>
                        </div>
                    </div>

                    <!-- Simple Campus Footer -->
                    <div
                        class="flex items-center justify-between gap-4 border-t border-white/12 pt-4 text-xs text-[#c7b9b0]"
                    >
                        <span
                            >Polytechnic University of the Philippines &middot;
                            San Juan</span
                        >
                        <span
                            class="font-mono text-[11px] tracking-[0.16em] text-[#e2be6b]"
                        >
                            PRISM
                        </span>
                    </div>
                </div>
            </section>

            <!-- Right Sign-In Stage (Clean, Focused, Zero Duplicate Logo) -->
            <section
                class="relative flex min-h-svh min-w-0 flex-col justify-between bg-background px-3 py-4 text-foreground sm:px-10 sm:py-7 lg:col-span-6 lg:px-12"
            >
                <!-- Subtle Architectural Paper Grid Texture -->
                <div
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 opacity-[0.3] dark:opacity-[0.14]"
                    style="
                        background-image:
                            linear-gradient(
                                to right,
                                var(--border) 1px,
                                transparent 1px
                            ),
                            linear-gradient(
                                to bottom,
                                var(--border) 1px,
                                transparent 1px
                            );
                        background-size: 56px 56px;
                        mask-image: radial-gradient(
                            ellipse 75% 70% at 50% 50%,
                            black 15%,
                            transparent 85%
                        );
                    "
                />

                <!-- Top Row: Mobile Brand Lockup (hidden on desktop) + Theme Switcher -->
                <div
                    class="relative z-10 mx-auto flex w-full max-w-[26.5rem] items-center justify-between gap-3"
                >
                    <Link
                        :href="home()"
                        class="flex min-w-0 items-center gap-2.5 rounded-lg text-foreground focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-4 focus-visible:outline-none lg:hidden"
                        aria-label="PRISM home"
                    >
                        <AppLogoIcon class="size-9 shrink-0" />
                        <span class="grid min-w-0">
                            <span
                                class="text-sm leading-none font-semibold tracking-[0.22em] uppercase"
                            >
                                PRISM
                            </span>
                            <span
                                class="mt-1 truncate text-xs leading-tight text-muted-foreground"
                            >
                                PUP San Juan Campus
                            </span>
                        </span>
                    </Link>

                    <div class="hidden lg:block" />

                    <button
                        v-if="isMounted"
                        type="button"
                        :aria-label="
                            resolvedAppearance === 'dark'
                                ? 'Switch to light mode'
                                : 'Switch to dark mode'
                        "
                        class="group inline-flex min-h-11 min-w-11 shrink-0 cursor-pointer items-center justify-center gap-2 rounded-full border border-border bg-card px-3.5 py-1.5 text-xs font-medium whitespace-nowrap text-muted-foreground shadow-2xs transition-[border-color,color,background-color,transform] duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] hover:-translate-y-0.5 hover:border-foreground/25 hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none active:translate-y-0 motion-reduce:hover:translate-y-0 sm:min-h-9"
                        @click="toggleTheme"
                    >
                        <Sun
                            v-if="resolvedAppearance === 'dark'"
                            aria-hidden="true"
                            class="size-3.5 text-brand-gold transition-transform duration-300 group-hover:rotate-45"
                        />
                        <Moon
                            v-else
                            aria-hidden="true"
                            class="size-3.5 text-primary transition-transform duration-300 group-hover:-rotate-12"
                        />
                        <span class="hidden min-[360px]:inline">{{
                            resolvedAppearance === 'dark'
                                ? 'Light mode'
                                : 'Dark mode'
                        }}</span>
                    </button>
                </div>

                <!-- Center Tactile Sign-In Card (No redundant logo) -->
                <div class="relative z-10 mx-auto my-4 w-full max-w-[26.5rem]">
                    <div
                        class="prism-enter rounded-2xl border border-border/90 bg-muted/50 p-1.5 shadow-elevated transition-[border-color,box-shadow] duration-300 focus-within:border-primary/35 dark:bg-white/[0.025]"
                    >
                        <div
                            class="rounded-[13px] border border-border bg-card px-4 py-6 sm:p-8"
                        >
                            <header class="mb-6 space-y-2">
                                <h1
                                    v-if="title"
                                    class="font-display text-[1.75rem] leading-tight font-normal tracking-[-0.02em] text-balance text-foreground sm:text-[2.1rem]"
                                >
                                    {{
                                        isLoginPage ? 'Sign in to PRISM' : title
                                    }}
                                </h1>
                                <p
                                    v-if="description"
                                    class="text-sm leading-6 text-pretty text-muted-foreground"
                                >
                                    {{
                                        isLoginPage
                                            ? 'Use the personal or university email address linked to your account.'
                                            : description
                                    }}
                                </p>
                            </header>

                            <slot />
                        </div>
                    </div>
                </div>

                <!-- Quiet Bottom Help Line -->
                <p
                    class="relative z-10 mx-auto w-full max-w-[26.5rem] text-center text-xs leading-relaxed text-balance text-muted-foreground"
                >
                    Need an account or help signing in? Please contact your
                    administrator.
                </p>
            </section>
        </div>
    </main>
</template>
