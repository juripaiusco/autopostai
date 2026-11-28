<script setup>
// Onda di salvataggio: distortion-waves (MIT © Jakub Antalik). Usiamo solo il
// core vanilla (WaveController, WebGL2), niente wrapper React. L'onda parte
// dall'ultimo pulsante premuto dentro lo slot e attraversa il contenuto.
// Senza WebGL2 o con reduced motion la libreria fa un crossfade da sola.
import { onBeforeUnmount, onMounted, ref } from 'vue';

// Più rapida dei default della libreria (~3,6 s → ~1,3 s): accompagna il
// salvataggio senza farlo sembrare lento.
const FAST = { anticipation: 0.3, travel: 1.1, rimFade: 1.0, hairlineFade: 0.8, particleLife: 1.0 };
const SAFETY_MS = 1600; // mai trattenere la navigazione oltre questo

const root = ref(null);
const content = ref(null);
let controller = null;
let darkMq = null;
let pending = null; // resolve della play() in corso
let idleId = null;

function settle() {
    const done = pending;
    pending = null;
    done?.();
}

function options() {
    const sky = getComputedStyle(root.value).getPropertyValue('--sky').trim() || '#38bdf8';
    return {
        type: 'vertical',
        palette: sky,
        waveStyle: FAST,
        prewarm: false,
        live: false,
        onFinish: settle,
    };
}

const onScheme = () => controller?.update(options());

async function load() {
    try {
        const { WaveController } = await import('distortion-waves');
        if (!root.value) return; // smontato nel frattempo
        controller = new WaveController(root.value, content.value);
        controller.update(options());
        darkMq = window.matchMedia('(prefers-color-scheme: dark)');
        darkMq.addEventListener('change', onScheme);
    } catch (e) {
        console.error('distortion-waves non disponibile', e);
    }
}

// Promise risolta a onda finita (o dopo SAFETY_MS). Se il modulo non è ancora
// pronto risolve subito: il salvataggio non aspetta mai l'animazione.
function play() {
    if (!controller) return Promise.resolve();
    settle();
    return new Promise((resolve) => {
        const timer = setTimeout(settle, SAFETY_MS);
        pending = () => { clearTimeout(timer); resolve(); };
        controller.play();
    });
}

// Scatta in anticipo la "foto" del contenuto (es. al passaggio sui pulsanti),
// così l'onda parte senza esitazione anche su form lunghi.
function prepare() {
    controller?.prepare().catch(() => {});
}

defineExpose({ play, prepare });

onMounted(() => {
    const ric = window.requestIdleCallback ?? ((cb) => setTimeout(cb, 200));
    idleId = ric(load);
});

onBeforeUnmount(() => {
    (window.cancelIdleCallback ?? clearTimeout)(idleId);
    darkMq?.removeEventListener('change', onScheme);
    settle();
    controller?.destroy();
    controller = null;
});
</script>

<template>
    <div ref="root" class="save-wave">
        <div ref="content" class="save-wave-content" data-dw-layer="content">
            <slot />
        </div>
    </div>
</template>
