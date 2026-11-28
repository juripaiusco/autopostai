<script setup>
// Overlay a tutta pagina mostrato mentre l'AI genera il testo: blocca i click
// (la chiamata è sincrona, non c'è annulla) e mostra il Thinking orb al centro.
import ThinkingOrb from '@/Components/UI/ThinkingOrb.vue';

defineProps({
    show: { type: Boolean, default: false },
    message: { type: String, default: 'Sto scrivendo il post…' },
    sub: { type: String, default: '' },
});
</script>

<template>
    <Teleport to="body">
        <Transition name="gen-overlay">
            <div v-if="show" class="gen-overlay" role="status" aria-live="polite" aria-busy="true">
                <ThinkingOrb state="working" :size="120" :label="message" />
                <div>
                    <div class="gen-overlay-title">{{ message }}</div>
                    <div v-if="sub" class="gen-overlay-sub">{{ sub }}</div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
