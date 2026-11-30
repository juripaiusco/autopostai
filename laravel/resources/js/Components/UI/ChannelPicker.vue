<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import Icon from '@/Components/Icon.vue';

// Filtro canale della Dashboard, gemello della variante card di
// DateRangePicker: bottone-widget + lista a tendina, scelta immediata.
const props = defineProps({
    // id del canale o null = tutti i canali.
    modelValue: { type: String, default: null },
    // [{ id, label, color }]
    options: { type: Array, required: true },
    allLabel: { type: String, default: 'Tutti i canali' },
});
const emit = defineEmits(['update:modelValue']);

const open = ref(false);
const root = ref(null);
const current = computed(() => props.options.find((o) => o.id === props.modelValue) ?? null);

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
    if (e.key === 'Escape') close();
}

function pick(id) {
    close();
    if (id !== props.modelValue) emit('update:modelValue', id);
}

onBeforeUnmount(close);
</script>

<template>
    <div ref="root" class="channel-picker">
        <button type="button" class="channel-picker__trigger" :aria-expanded="open" aria-haspopup="listbox"
            :aria-label="`Canale: ${current?.label ?? allLabel}`" @click="toggle">
            <span v-if="current" class="channel-picker__dot" :style="{ background: current.color }"></span>
            <Icon v-else name="funnel" :size="16" />
            <span>{{ current?.label ?? allLabel }}</span>
        </button>

        <div v-if="open" class="channel-picker__panel" role="listbox" aria-label="Scegli il canale">
            <button type="button" role="option" class="channel-picker__option"
                :class="{ 'channel-picker__option--active': !modelValue }" :aria-selected="!modelValue" @click="pick(null)">
                <Icon name="funnel" :size="14" />
                {{ allLabel }}
            </button>
            <button v-for="o in options" :key="o.id" type="button" role="option" class="channel-picker__option"
                :class="{ 'channel-picker__option--active': o.id === modelValue }" :aria-selected="o.id === modelValue" @click="pick(o.id)">
                <span class="channel-picker__dot" :style="{ background: o.color }"></span>
                {{ o.label }}
            </button>
        </div>
    </div>
</template>

<style>
/* Stesso aspetto di .date-range--card (DateRangePicker). */
.channel-picker{ position: relative; display: flex; align-items: center; padding: 10px 16px; background: var(--bg-surface); border: 1px solid transparent; border-radius: var(--radius-lg); box-shadow: var(--shadow-md); }
.channel-picker__trigger{ display: flex; align-items: center; gap: 10px; padding: 0; border: none; background: none; font-family: var(--font-ui); font-size: 14px; font-weight: 600; color: var(--ink); cursor: pointer; white-space: nowrap; }
.channel-picker__trigger svg{ color: var(--sky-strong); }
.channel-picker__trigger::after{ content: ''; width: 7px; height: 7px; margin: -3px 0 0 4px; border-right: 1.5px solid var(--g400); border-bottom: 1.5px solid var(--g400); transform: rotate(45deg); }
.channel-picker__dot{ width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }
.channel-picker__panel{ position: absolute; top: calc(100% + 6px); right: -1px; z-index: 40; display: flex; flex-direction: column; gap: 2px; min-width: 180px; padding: 10px; background: var(--bg-surface); border: 1px solid var(--g200); border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); }
.channel-picker__option{ display: flex; align-items: center; gap: 10px; padding: 7px 10px; border: none; border-radius: var(--radius); background: transparent; font-family: inherit; font-size: 13px; text-align: left; color: var(--g600); cursor: pointer; white-space: nowrap; }
.channel-picker__option svg{ color: var(--g400); }
.channel-picker__option:hover{ background: var(--g50); }
.channel-picker__option--active{ background: var(--sky-50); color: var(--sky-strong); font-weight: 600; }
.channel-picker__option--active svg{ color: var(--sky-strong); }
</style>
