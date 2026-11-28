<script setup>
// Bordo luminoso animato: border-beam (MIT © Jakub Antalik). La libreria è solo
// React, quindi la montiamo come "isola" sopra il contenuto dello slot (stesso
// schema di ImageGenLoader): React e border-beam sono chunk lazy, scaricati in
// idle. Il beam è puro CSS (gradienti + maschere) e non intercetta i click.
// Colore: palette "colorful" della libreria, come nell'esempio ufficiale (strength 1),
// con luminosità/saturazione/alone alzati. Come nella demo, il bordo del campo resta
// appena accennato quando il beam è acceso (vedi .beam-host in app.css).
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    active: { type: Boolean, default: false },
    variant: { type: String, default: 'colorful' },
    strength: { type: Number, default: 1 },
    radius: { type: Number, default: null }, // px; se assente, dal border-radius del contenuto
});

const host = ref(null);
const mount = ref(null);
let React = null;
let Beam = null;
let root = null;
let idleId = null;
// Beam montato: il campo può rinunciare al suo anello di focus (lo sostituisce il beam).
const ready = ref(false);

function radius() {
    if (props.radius != null) return props.radius;
    const el = host.value?.firstElementChild;
    return el ? parseFloat(getComputedStyle(el).borderTopLeftRadius) || 0 : 0;
}

function render() {
    if (!root) return;
    root.render(React.createElement(
        Beam,
        {
            size: 'md',
            colorVariant: props.variant,
            strength: props.strength,
            // Più vivo del default: su un campo largo e basso il beam copre poco perimetro.
            brightness: 1.7,
            saturation: 1.5,
            glowSize: 1.3,
            theme: 'auto',
            active: props.active,
            borderRadius: radius(),
            style: { position: 'absolute', inset: 0 },
        },
        React.createElement('div', { style: { width: '100%', height: '100%' } }),
    ));
}

async function load() {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    try {
        const [react, reactDom, beam] = await Promise.all([
            import('react'),
            import('react-dom/client'),
            import('border-beam'),
        ]);
        if (!mount.value) return; // smontato nel frattempo
        React = react;
        Beam = beam.BorderBeam;
        root = reactDom.createRoot(mount.value);
        await nextTick();
        render();
        ready.value = true;
    } catch (e) {
        console.error('border-beam non disponibile', e);
    }
}

watch(() => props.active, render);

onMounted(() => {
    const ric = window.requestIdleCallback ?? ((cb) => setTimeout(cb, 200));
    idleId = ric(load);
});

onBeforeUnmount(() => {
    (window.cancelIdleCallback ?? clearTimeout)(idleId);
    root?.unmount();
    root = null;
    ready.value = false;
});
</script>

<template>
    <div ref="host" class="beam-host" :class="{ 'has-beam': ready }">
        <slot />
        <div ref="mount" class="beam-mount" aria-hidden="true" />
    </div>
</template>
