<script setup>
// Bordo luminoso animato: border-beam (MIT © Jakub Antalik). La libreria è solo
// React, quindi la montiamo come "isola" sopra il contenuto dello slot (stesso
// schema di ImageGenLoader): React e border-beam sono chunk lazy, scaricati in
// idle. Il beam è puro CSS (gradienti + maschere) e non intercetta i click.
// Colore: la libreria ha solo palette fisse. Due beam sincronizzati uno sopra
// l'altro: "colorful" (attenuata, con la sua deriva di tinta) per gli accenti e
// "ice" a tinta fissa (≈ brand #38BDF8) più forte, così l'azzurro resta dominante.
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    active: { type: Boolean, default: false },
    variant: { type: String, default: 'colorful' },
    accent: { type: String, default: 'ice' }, // null = solo `variant`
    variantStrength: { type: Number, default: 0.6 },
    accentStrength: { type: Number, default: 0.85 },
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

function layer(colorVariant, strength, staticColors) {
    return React.createElement(
        Beam,
        {
            size: 'md',
            colorVariant,
            strength,
            staticColors,
            theme: 'auto',
            active: props.active,
            borderRadius: radius(),
            style: { position: 'absolute', inset: 0 },
        },
        React.createElement('div', { style: { width: '100%', height: '100%' } }),
    );
}

function render() {
    if (!root) return;
    root.render(React.createElement(
        React.Fragment,
        null,
        layer(props.variant, props.variantStrength, false),
        props.accent ? layer(props.accent, props.accentStrength, true) : null,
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
