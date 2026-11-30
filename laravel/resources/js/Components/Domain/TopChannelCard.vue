<script setup>
import { computed, ref, onMounted } from 'vue';
import Icon from '@/Components/Icon.vue';
import ChannelIcon from '@/Components/ChannelIcon.vue';
import { CH_CONFIG } from '@/data/dashboardMock';

// «Canali in evidenza»: per ogni metrica il canale che guida nel periodo, tutto
// visibile senza click — più pubblicazioni, visualizzazioni, reazioni, commenti —
// con valore, quota sul totale e, sotto, il secondo canale per confronto.
// data: [{ id, posts, views, reactions, comments, … }] da DashboardMetrics (null = N/D).
const props = defineProps({ data: { type: Array, required: true } });

const METRICS = [
    { key: 'posts', label: 'Più pubblicazioni', icon: 'calendar' },
    { key: 'views', label: 'Più visualizzazioni', icon: 'eye' },
    { key: 'reactions', label: 'Più reazioni', icon: 'heart' },
    { key: 'comments', label: 'Più commenti', icon: 'chat' },
];

const val = (d, key) => d[key] ?? 0;
const fmt = (n) => n.toLocaleString('it-IT');

const leaders = computed(() => METRICS.map((m) => {
    const ranked = props.data.filter((d) => val(d, m.key) > 0).sort((a, b) => val(b, m.key) - val(a, m.key));
    const total = ranked.reduce((s, d) => s + val(d, m.key), 0);
    const top = ranked[0];
    if (!top) return { ...m, empty: true };
    const second = ranked[1];
    return {
        ...m,
        id: top.id,
        cfg: CH_CONFIG[top.id],
        value: val(top, m.key),
        pct: (val(top, m.key) / total) * 100,
        second: second ? { label: CH_CONFIG[second.id].label, value: val(second, m.key) } : null,
    };
}));

const ready = ref(false);
onMounted(() => {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduced) { ready.value = true; return; }
    requestAnimationFrame(() => requestAnimationFrame(() => { ready.value = true; }));
});
</script>

<template>
    <div class="lead">
        <div v-for="(l, i) in leaders" :key="l.key" class="lead__row">
            <div class="lead__metric">
                <Icon :name="l.icon" :size="13" />
                {{ l.label }}
            </div>

            <div v-if="l.empty" class="lead__empty">Nessun dato nel periodo</div>
            <template v-else>
                <div class="lead__main">
                    <span class="lead__badge" :style="{ background: `color-mix(in srgb, ${l.cfg.color} 13%, var(--bg-surface))` }">
                        <ChannelIcon :id="l.id" :size="17" :style="{ color: l.cfg.color }" />
                    </span>
                    <span class="lead__name">{{ l.cfg.label }}</span>
                    <span class="lead__value">{{ fmt(l.value) }}</span>
                    <span class="lead__pct" :style="{ color: l.cfg.color }">{{ l.pct.toFixed(0) }}%</span>
                </div>
                <div class="lead__track">
                    <div class="lead__fill"
                         :style="{
                             background: l.cfg.color,
                             width: `${l.pct.toFixed(1)}%`,
                             transform: ready ? 'scaleX(1)' : 'scaleX(0)',
                             transition: `transform 620ms cubic-bezier(0.16, 1, 0.3, 1) ${i * 90 + 120}ms`,
                         }" />
                </div>
                <div class="lead__sub">
                    <template v-if="l.second">Secondo: {{ l.second.label }} · {{ fmt(l.second.value) }}</template>
                    <template v-else>Unico canale con dati</template>
                </div>
            </template>
        </div>
    </div>
</template>

<style scoped>
.lead {
    display: flex;
    flex-direction: column;
    gap: 11px;
    flex: 1;
    padding-top: 2px;
}

.lead__row {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.lead__row + .lead__row {
    border-top: 1px solid var(--g100);
    padding-top: 11px;
}

.lead__metric {
    display: flex;
    align-items: center;
    gap: 6px;
    font: 700 10.5px/1.3 var(--font-ui);
    letter-spacing: .04em;
    text-transform: uppercase;
    color: var(--g500);
}

.lead__main {
    display: flex;
    align-items: center;
    gap: 10px;
}

.lead__badge {
    width: 32px;
    height: 32px;
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.lead__name {
    flex: 1;
    min-width: 0;
    font-size: 14.5px;
    font-weight: 700;
    color: var(--ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.lead__value {
    font-size: 18px;
    font-weight: 800;
    color: var(--ink);
    font-variant-numeric: tabular-nums;
}

.lead__pct {
    min-width: 40px;
    text-align: right;
    font-size: 13px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.lead__track {
    height: 4px;
    background: var(--g100);
    border-radius: 9999px;
    overflow: hidden;
}

.lead__fill {
    height: 100%;
    border-radius: 9999px;
    transform-origin: left center;
}

.lead__sub {
    font-size: 11.5px;
    color: var(--g500);
}

.lead__empty {
    font-size: 13px;
    color: var(--g400);
    padding: 6px 0;
}
</style>
