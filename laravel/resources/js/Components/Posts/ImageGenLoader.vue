<script setup>
// Animazione di generazione immagine: img-fx (MIT © Jakub Antalik), preset
// "pixels-organic". La libreria è solo React (+ three.js), quindi la montiamo
// come "isola" React dentro questo componente, caricata lazy: React/three
// finiscono in un chunk separato, scaricato solo quando si genera un'immagine.
//
// Flusso: mosaico animato finché il job gira (imageUrl null) → quando arriva
// l'URL l'immagine "si materializza" (reveal) → emit('revealed').
// Se qualcosa non va (import, WebGL assente) → emit('failed'): il padre
// mostra lo spinner classico.
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    imageUrl: { type: String, default: null },
    size: { type: Number, default: 200 }, // lato della card, px CSS
});
const emit = defineEmits(['revealed', 'failed']);

const host = ref(null);
let React = null;
let ImageGeneration = null;
let root = null;
let handle = null;
let darkMq = null;
let revealTimer = null;
let revealed = false;

function hasWebGL() {
    try {
        const c = document.createElement('canvas');
        return !!(c.getContext('webgl2') || c.getContext('webgl'));
    } catch {
        return false;
    }
}

// Colori dai token di app.css (già risolti per il tema corrente).
function palette() {
    const cs = getComputedStyle(host.value);
    const v = (name) => cs.getPropertyValue(name).trim();
    return {
        cardBg: v('--genfx-bg'),
        colors: [1, 2, 3, 4, 5].map((i) => v(`--genfx-${i}`) || null),
    };
}

function markRevealed() {
    if (revealed) return;
    revealed = true;
    clearTimeout(revealTimer);
    emit('revealed');
}

function render() {
    if (!root || !host.value) return;
    const { cardBg, colors } = palette();
    root.render(
        React.createElement(
            ImageGeneration,
            {
                ref: (h) => { handle = h; },
                preset: 'pixels-organic',
                theme: darkMq.matches ? 'dark' : 'light',
                cardBg,
                colors,
                images: props.imageUrl ? [props.imageUrl] : [],
                onCycle: (e) => { if (e.phase === 'visible') markRevealed(); },
            },
            React.createElement('div', {
                style: { width: `${props.size}px`, height: `${props.size}px`, borderRadius: 'var(--radius-lg)' },
            }),
        ),
    );
}

function reveal() {
    if (!props.imageUrl || revealed) return;
    // Rete di sicurezza: se il reveal non parte (immagine lenta, evento perso)
    // non lasciamo l'utente sul mosaico.
    clearTimeout(revealTimer);
    revealTimer = setTimeout(markRevealed, 6000);
    // Dopo il render React con il nuovo `images`: il pool deve essere già aggiornato.
    requestAnimationFrame(() => handle?.triggerReveal({ hold: 'manual' }));
}

const onScheme = () => render();

onMounted(async () => {
    if (!hasWebGL()) return emit('failed');
    try {
        const [react, reactDom, fx] = await Promise.all([
            import('react'),
            import('react-dom/client'),
            import('img-fx'),
        ]);
        if (!host.value) return; // smontato nel frattempo
        React = react;
        ImageGeneration = fx.ImageGeneration;
        darkMq = window.matchMedia('(prefers-color-scheme: dark)');
        darkMq.addEventListener('change', onScheme);
        root = reactDom.createRoot(host.value);
        render();
        reveal(); // l'URL potrebbe essere già arrivato durante il caricamento
    } catch (e) {
        console.error('img-fx non disponibile', e);
        emit('failed');
    }
});

watch(() => props.imageUrl, () => {
    revealed = false;
    render();
    reveal();
});

onBeforeUnmount(() => {
    clearTimeout(revealTimer);
    darkMq?.removeEventListener('change', onScheme);
    root?.unmount();
    root = null;
});
</script>

<template>
    <div ref="host" class="pf-genfx" :style="{ width: size + 'px', height: size + 'px' }" role="img" aria-label="Generazione immagine in corso" />
</template>
