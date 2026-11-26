<script setup>
import { onBeforeUnmount, ref } from 'vue';
import Icon from '@/Components/Icon.vue';

// Bottone «Filtri» con pannello a tendina: raccoglie i filtri di una lista
// (contenuto via slot) per tenere la barra minimale. Nessuna logica di
// filtro qui. I popover annidati (DateRangePicker, ComboboxSelect) vivono
// dentro il root, quindi un clic al loro interno non chiude il pannello.
defineProps({
    // Numero di filtri attivi (badge sul bottone).
    count: { type: Number, default: 0 },
    label: { type: String, default: 'Filtri' },
});

const open = ref(false);
const root = ref(null);

function toggle() {
    open.value ? close() : show();
}

function show() {
    open.value = true;
    document.addEventListener('mousedown', onOutside);
    document.addEventListener('keydown', onKey);
}

function close() {
    open.value = false;
    document.removeEventListener('mousedown', onOutside);
    document.removeEventListener('keydown', onKey);
}

function onOutside(e) {
    if (root.value && !root.value.contains(e.target)) close();
}

function onKey(e) {
    // Esc dentro un popover annidato aperto lo chiude lui; qui solo se il
    // focus non è in un pannello figlio (calendario/tendina).
    if (e.key === 'Escape' && !e.target.closest?.('.date-range__panel')) close();
}

onBeforeUnmount(close);
</script>

<template>
    <div ref="root" class="filter-menu" :class="{ 'filter-menu--active': count > 0 }">
        <button type="button" class="filter-menu__trigger" :aria-expanded="open" aria-haspopup="dialog" @click="toggle">
            <Icon name="funnel" :size="16" />
            <span>{{ label }}</span>
            <span v-if="count > 0" class="filter-menu__count">{{ count }}</span>
        </button>

        <div v-if="open" class="filter-menu__panel" role="dialog" :aria-label="label">
            <slot :close="close" />
        </div>
    </div>
</template>
