<script setup>
import { computed, ref, onMounted } from 'vue';
import { CH_CONFIG, fmtNum } from '@/data/dashboardMock';
import ChannelIcon from '@/Components/ChannelIcon.vue';

// Distribuzione per canale su quattro metriche insieme, senza click: anelli
// concentrici con i colori dei canali — dall'interno pubblicazioni,
// visualizzazioni, reazioni, commenti. Ogni anello è la quota dei canali su
// quella metrica nel periodo; anello senza dati = solo traccia grigia.
// data: [{ id, posts, views, reactions, comments, … }] da DashboardMetrics (null = N/D).
const props = defineProps({ data: { type: Array, required: true } });

const CX = 90, CY = 90, STROKE = 11, SEG_GAP = 2;
const RINGS = [
    { key: 'posts', label: 'Pubbl.', title: 'Pubblicazioni', long: 'pubblicazioni', place: '1° anello (interno)', r: 32 },
    { key: 'views', label: 'Views', title: 'Visualizzazioni', long: 'visualizzazioni', place: '2° anello', r: 46 },
    { key: 'reactions', label: 'Reaz.', title: 'Reazioni', long: 'reazioni', place: '3° anello', r: 60 },
    { key: 'comments', label: 'Comm.', title: 'Commenti', long: 'commenti', place: '4° anello (esterno)', r: 74 },
];
// Icona «quale anello»: quattro cerchi concentrici, evidenziato quello della metrica.
const KEY_R = [3, 5.5, 8, 10.5];

const val = (d, key) => d[key] ?? 0;
const totals = computed(() => Object.fromEntries(RINGS.map((m) => [m.key, props.data.reduce((s, d) => s + val(d, m.key), 0)])));
const pct = (d, key) => (totals.value[key] > 0 ? (val(d, key) / totals.value[key]) * 100 : null);

// Quota piccola ma non nulla: «<1%» invece di un fuorviante «0%».
const pctLabel = (p) => (p > 0 && p < 1 ? '<1%' : `${Math.round(p)}%`);

const ready = ref(false);

const rings = computed(() => RINGS.map((m) => {
    const C = 2 * Math.PI * m.r;
    let acc = 0;
    const arcs = props.data
        .filter((d) => val(d, m.key) > 0)
        .sort((a, b) => val(b, m.key) - val(a, m.key))
        .map((d) => {
            const len = (val(d, m.key) / totals.value[m.key]) * C;
            const arc = {
                id: d.id,
                color: CH_CONFIG[d.id].color,
                visLen: Math.max(len - SEG_GAP, 0.5),
                offset: -acc,
                title: `${CH_CONFIG[d.id].label} · ${m.long} ${val(d, m.key).toLocaleString('it-IT')} · ${pct(d, m.key).toFixed(1)}%`,
            };
            acc += len;
            return arc;
        });
    return { ...m, C, arcs };
}));

// Legenda: canali con almeno un dato, ordinati per pubblicazioni.
const rows = computed(() => props.data
    .filter((d) => RINGS.some((m) => val(d, m.key) > 0))
    .sort((a, b) => val(b, 'posts') - val(a, 'posts') || val(b, 'views') - val(a, 'views'))
    .map((d) => ({
        id: d.id,
        label: CH_CONFIG[d.id].label,
        color: CH_CONFIG[d.id].color,
        cells: RINGS.map((m) => ({ key: m.key, value: val(d, m.key), pct: val(d, m.key) > 0 ? pct(d, m.key) : null })),
    })));

// Quota più alta di ogni colonna: evidenziata nel colore del canale.
const leaderOf = computed(() => Object.fromEntries(RINGS.map((m) => {
    const best = [...props.data].sort((a, b) => val(b, m.key) - val(a, m.key))[0];
    return [m.key, best && val(best, m.key) > 0 ? best.id : null];
})));

onMounted(() => {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduced) { ready.value = true; return; }
    requestAnimationFrame(() => requestAnimationFrame(() => { ready.value = true; }));
});
</script>

<template>
    <p v-if="!rows.length" class="muted" style="font-size: 13px; margin: 0">Nessuna pubblicazione nel periodo.</p>
    <div v-else class="donut-layout">
        <!-- Sopra: donut e, accanto, cosa rappresenta ogni anello con il totale della metrica. -->
        <div class="donut-top">
            <svg viewBox="0 0 180 180" class="donut-svg" role="img"
                 aria-label="Distribuzione per canale: dall'interno pubblicazioni, visualizzazioni, reazioni, commenti">
                <g v-for="(ring, ri) in rings" :key="ring.key">
                    <circle :cx="CX" :cy="CY" :r="ring.r" fill="none" stroke="var(--g100)" :stroke-width="STROKE">
                        <title>{{ ring.long }}: nessun dato nel periodo</title>
                    </circle>
                    <circle
                        v-for="(arc, i) in ring.arcs"
                        :key="arc.id"
                        :cx="CX" :cy="CY" :r="ring.r"
                        fill="none"
                        :stroke="arc.color"
                        :stroke-width="STROKE"
                        :stroke-dasharray="ready ? `${arc.visLen} ${ring.C - arc.visLen}` : `0 ${ring.C}`"
                        :stroke-dashoffset="arc.offset"
                        :transform="`rotate(-90 ${CX} ${CY})`"
                        stroke-linecap="butt"
                        class="donut-arc"
                        :style="{ transition: `stroke-dasharray 620ms cubic-bezier(0.16, 1, 0.3, 1) ${ri * 120 + i * 70}ms` }"
                    >
                        <title>{{ arc.title }}</title>
                    </circle>
                </g>
                <text :x="CX" :y="CY + 2" text-anchor="middle" font-size="14" font-weight="700"
                      fill="var(--ink)" font-family="Figtree, sans-serif">{{ fmtNum(totals.posts) }}</text>
                <text :x="CX" :y="CY + 12" text-anchor="middle" font-size="7"
                      fill="var(--g400)" font-family="Figtree, sans-serif">pubbl.</text>
            </svg>

            <ul class="donut-keys">
                <li v-for="(m, mi) in RINGS" :key="m.key" class="donut-key" :title="m.place">
                    <svg viewBox="0 0 24 24" class="donut-key__icon" aria-hidden="true">
                        <circle v-for="(r, ki) in KEY_R" :key="ki" cx="12" cy="12" :r="r" fill="none"
                                :stroke="ki === mi ? 'var(--ink)' : 'var(--g300)'" :stroke-width="ki === mi ? 2 : 1.2" />
                    </svg>
                    <span class="donut-key__label">{{ m.title }}</span>
                    <span class="donut-key__value">{{ totals[m.key] > 0 ? totals[m.key].toLocaleString('it-IT') : '—' }}</span>
                </li>
            </ul>
        </div>

        <!-- Sotto: quota di ogni canale su ogni metrica (la più alta nel colore del canale). -->
        <div class="donut-table-wrap">
        <table class="donut-table">
            <thead>
                <tr>
                    <th><span class="donut-th__lead">Quota per canale</span></th>
                    <th v-for="(m, mi) in RINGS" :key="m.key" :title="`${m.title} — ${m.place}`">
                        <span class="donut-th">
                            <svg viewBox="0 0 24 24" class="donut-th__icon" aria-hidden="true">
                                <circle v-for="(r, ki) in KEY_R" :key="ki" cx="12" cy="12" :r="r" fill="none"
                                        :stroke="ki === mi ? 'currentColor' : 'var(--g300)'" :stroke-width="ki === mi ? 2.2 : 1.2" />
                            </svg>{{ m.label }}
                        </span>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in rows" :key="row.id">
                    <td><div class="donut-row__ch" :title="row.label">
                        <span class="donut-row__badge" :style="{ background: `color-mix(in srgb, ${row.color} 13%, var(--bg-surface))` }">
                            <ChannelIcon :id="row.id" :size="14" :style="{ color: row.color }" />
                        </span>
                        <span class="donut-row__name">{{ row.label }}</span>
                    </div></td>
                    <td v-for="c in row.cells" :key="c.key">
                        <span v-if="c.pct === null" class="donut-empty">—</span>
                        <!-- Quota e, sotto, il numero esatto: si verifica a colpo d'occhio. -->
                        <span v-else class="donut-cell">
                            <span :class="{ 'donut-lead': leaderOf[c.key] === row.id }"
                                  :style="leaderOf[c.key] === row.id ? { color: row.color } : null">{{ pctLabel(c.pct) }}</span>
                            <span class="donut-abs">{{ c.value.toLocaleString('it-IT') }}</span>
                        </span>
                    </td>
                </tr>
            </tbody>
        </table>
        </div>
    </div>
</template>

<style scoped>
.donut-layout {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 22px;
    flex: 1;
    min-width: 0;
}

.donut-top {
    display: flex;
    align-items: center;
    gap: 32px;
}

.donut-svg {
    width: 220px;
    height: 220px;
    flex-shrink: 0;
    display: block;
}

.donut-arc {
    cursor: default;
}

.donut-keys {
    flex: 1;
    min-width: 0;
    margin: 0;
    padding: 0;
    list-style: none;
}

.donut-key {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 0;
}

.donut-key + .donut-key {
    border-top: 1px solid var(--g100);
}

.donut-key__icon {
    width: 22px;
    height: 22px;
    flex-shrink: 0;
}

.donut-key__label {
    flex: 1;
    font-size: 13px;
    color: var(--g600);
}

.donut-key__value {
    font-size: 15px;
    font-weight: 700;
    color: var(--ink);
    font-variant-numeric: tabular-nums;
}

.donut-table-wrap {
    overflow-x: auto;
    min-width: 0;
}

.donut-table {
    width: 100%;
    border-collapse: collapse;
    font-variant-numeric: tabular-nums;
}

.donut-table th {
    font: 700 10.5px/1.3 var(--font-ui);
    letter-spacing: .04em;
    text-transform: uppercase;
    color: var(--g500);
    text-align: right;
    padding: 9px 0 9px 10px;
    background: var(--g50);
    white-space: nowrap;
}

.donut-table th:first-child {
    text-align: left;
    padding-left: 10px;
    border-radius: var(--radius-sm) 0 0 var(--radius-sm);
}

.donut-table th:last-child {
    padding-right: 10px;
    border-radius: 0 var(--radius-sm) var(--radius-sm) 0;
}

.donut-th {
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.donut-th__icon {
    width: 14px;
    height: 14px;
}

.donut-table td {
    font-size: 13px;
    color: var(--g600);
    text-align: right;
    padding: 8px 0 8px 10px;
    border-bottom: 1px solid var(--g100);
    white-space: nowrap;
}

.donut-table tr:last-child td {
    border-bottom: none;
}

.donut-table td:first-child {
    text-align: left;
    padding-left: 10px;
}

.donut-table td:last-child {
    padding-right: 10px;
}

.donut-row__ch {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
}

.donut-row__badge {
    width: 24px;
    height: 24px;
    border-radius: 7px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.donut-row__name {
    font-weight: 500;
    color: var(--ink);
    overflow: hidden;
    text-overflow: ellipsis;
}

.donut-lead {
    font-weight: 700;
}

.donut-cell {
    display: inline-flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 1px;
    line-height: 1.2;
}

.donut-abs {
    font-size: 11px;
    color: var(--g500);
}

.donut-empty {
    color: var(--g300);
}

@media (max-width: 520px) {
    .donut-top {
        flex-direction: column;
        gap: 14px;
    }
    .donut-svg {
        width: 176px;
        height: 176px;
    }
    .donut-table th,
    .donut-table td {
        padding-left: 8px;
    }
    /* Su mobile le quattro quote devono entrare senza scorrere: canale solo
       come icona (nome nel tooltip), niente icone-anello nelle intestazioni
       (sono già nella legenda sopra). */
    .donut-th__lead,
    .donut-th__icon,
    .donut-row__name {
        display: none;
    }
    .donut-keys {
        width: 100%;
    }
}
</style>
