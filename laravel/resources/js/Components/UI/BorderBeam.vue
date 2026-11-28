<script setup>
// Bordo luminoso animato: border-beam (MIT © Jakub Antalik). La libreria è solo
// React, quindi la montiamo come "isola" sopra il contenuto dello slot (stesso
// schema di ImageGenLoader): React e border-beam sono chunk lazy, scaricati in
// idle. Il beam è puro CSS (gradienti + maschere) e non intercetta i click.
// Tema scuro: beam "md" palette "colorful" come nell'esempio ufficiale, più vivo.
// Tema chiaro: "pulse-inner" (bagliore che respira dentro il bordo) palette "ice" a
// tinta fissa ≈ #38BDF8 (il multicolore su fondo chiaro era troppo), più il "respiro"
// CSS del bordo del campo. Come nella demo, il bordo del campo resta
// appena accennato quando il beam è acceso (vedi .beam-host in app.css).
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    active: { type: Boolean, default: false },
    variant: { type: String, default: 'colorful' }, // tema scuro
    lightVariant: { type: String, default: 'ice' }, // tema chiaro: colorful sembrava "Arlecchino"; ice ≈ brand #38BDF8
    lightSize: { type: String, default: 'pulse-inner' }, // tema chiaro: bagliore che respira dentro il bordo
    strength: { type: Number, default: 1 },
    radius: { type: Number, default: null }, // px; se assente, dal border-radius del contenuto
});

const host = ref(null);
const mount = ref(null);
let React = null;
let Beam = null;
let root = null;
let idleId = null;
let darkMq = null;
// Beam montato: il campo può rinunciare al suo anello di focus (lo sostituisce il beam).
const ready = ref(false);
// Alone esterno (pulse-outside): il livello del beam va DIETRO il campo, così lo
// sfondo pieno del campo copre la parte interna e resta solo l'alone fuori.
const outside = ref(false);
// Tema chiaro con un pulse: il bordo del campo "respira" in --sky (beamBreath in app.css).
const pulse = ref(false);

function radius() {
    if (props.radius != null) return props.radius;
    const el = host.value?.firstElementChild;
    return el ? parseFloat(getComputedStyle(el).borderTopLeftRadius) || 0 : 0;
}

function render() {
    if (!root) return;
    const dark = darkMq.matches;
    outside.value = !dark && props.lightSize === 'pulse-outside';
    pulse.value = !dark && props.lightSize.startsWith('pulse');
    root.render(React.createElement(
        Beam,
        {
            ...(dark
                ? {
                    // Scuro: beam che gira sul bordo, più vivo del default (su un campo
                    // largo e basso copre poco perimetro).
                    size: 'md',
                    colorVariant: props.variant,
                    brightness: 1.7,
                    saturation: 1.5,
                    glowSize: 1.3,
                }
                : {
                    // Chiaro: alone azzurro a tinta fissa; ai valori di default (alzati
                    // vira sul ciano e si allontana da #38BDF8).
                    size: props.lightSize,
                    colorVariant: props.lightVariant,
                    staticColors: true,
                    duration: 4, // stesso ritmo del respiro CSS (beamBreath in app.css)
                }),
            strength: props.strength,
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
        darkMq = window.matchMedia('(prefers-color-scheme: dark)');
        darkMq.addEventListener('change', render);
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
    darkMq?.removeEventListener('change', render);
    root?.unmount();
    root = null;
    ready.value = false;
});
</script>

<template>
    <div ref="host" class="beam-host" :class="{ 'has-beam': ready, 'is-outside': outside, 'is-pulse': pulse, 'is-active': active }">
        <slot />
        <div ref="mount" class="beam-mount" aria-hidden="true" />
    </div>
</template>
