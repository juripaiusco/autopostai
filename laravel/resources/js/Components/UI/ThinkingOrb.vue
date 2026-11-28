<script setup>
// Thinking orb (thinking-orbs, MIT © Jakub Antalik) senza React: usiamo solo
// l'engine framework-free (geometria + painter canvas 2D) e lo pilotiamo da Vue.
// Colore: token --orb-ink (brand sky); tema chiaro/scuro dal dispositivo.
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { MODE_FRAMES, paintFrame, resolvePreset } from 'thinking-orbs/engine';

const props = defineProps({
    state: { type: String, default: 'working' },
    size: { type: Number, default: 64 }, // px CSS; la taratura resta quella "64" della libreria
    label: { type: String, default: 'Elaborazione in corso…' },
});

const canvas = ref(null);
let stopLoop = () => {};

function parseRgb(color) {
    const hex = color.trim().match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i);
    if (hex) {
        const h = hex[1].length === 3 ? hex[1].replace(/./g, (c) => c + c) : hex[1];
        const n = parseInt(h, 16);
        return { r: (n >> 16) & 255, g: (n >> 8) & 255, b: n & 255 };
    }
    const fn = color.match(/rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)/i);
    return fn ? { r: +fn[1], g: +fn[2], b: +fn[3] } : undefined;
}

function start() {
    stopLoop();
    const el = canvas.value;
    const ctx = el?.getContext('2d');
    if (!ctx) return;

    const size = props.size;
    const dpr = Math.min(2, window.devicePixelRatio || 1);
    el.width = Math.round(size * dpr);
    el.height = Math.round(size * dpr);

    const { mode, speed, opts } = resolvePreset(props.state, 64);
    const frameFn = MODE_FRAMES[mode];
    const tint = parseRgb(getComputedStyle(el).getPropertyValue('--orb-ink') || '#38bdf8');
    const darkMq = window.matchMedia('(prefers-color-scheme: dark)');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const draw = (t) => {
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, size, size);
        paintFrame(ctx, frameFn(size, t, opts), darkMq.matches, tint);
    };

    if (reduced) {
        draw(0.6); // fotogramma statico, come la libreria originale
        return;
    }

    let raf = 0;
    const loop = () => {
        draw((performance.now() / 1000) * speed);
        raf = requestAnimationFrame(loop);
    };
    const onVisibility = () => {
        cancelAnimationFrame(raf);
        if (document.visibilityState !== 'hidden') raf = requestAnimationFrame(loop);
    };
    const onScheme = () => start(); // tint/tema riletti dai token aggiornati

    document.addEventListener('visibilitychange', onVisibility);
    darkMq.addEventListener('change', onScheme);
    raf = requestAnimationFrame(loop);

    stopLoop = () => {
        cancelAnimationFrame(raf);
        document.removeEventListener('visibilitychange', onVisibility);
        darkMq.removeEventListener('change', onScheme);
    };
}

onMounted(start);
watch(() => [props.state, props.size], start);
onBeforeUnmount(() => stopLoop());
</script>

<template>
    <canvas ref="canvas" role="img" :aria-label="label" :style="{ width: size + 'px', height: size + 'px', display: 'block' }" />
</template>
