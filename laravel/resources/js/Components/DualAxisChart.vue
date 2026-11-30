<script setup>
import { computed, ref, onMounted, watch } from 'vue';
import { bezierPath } from '@/data/chartHelpers';
import { fmtNum } from '@/data/dashboardMock';
import Icon from '@/Components/Icon.vue';

// data: [{ label, title?, posts, comments, views, reactions }] per giorno/
// settimana/mese del periodo scelto (tutti i canali o uno solo), da
// DashboardMetrics. label = asse X, title = tooltip.
// Serie insieme, due scale: visualizzazioni (migliaia) ad area sull'asse sx;
// pubblicazioni, commenti e reazioni (conteggi più piccoli) come linee
// sull'asse dx, che condividono. Senza visualizzazioni (insights non ancora
// letti, o canale che non le ha) l'asse sx torna alle pubblicazioni.
// La linea delle reazioni compare solo se ce ne sono.
const props = defineProps({
    data: { type: Array, required: true },
});

const hasViews = computed(() => props.data.some((d) => (d.views ?? 0) > 0));
const hasReactions = computed(() => props.data.some((d) => (d.reactions ?? 0) > 0));
const rv = (d) => d.reactions ?? 0;
const pv = (d) => (hasViews.value ? d.views ?? 0 : d.posts);

const W = 680, H = 230;
const PL = 58, PR = 52, PT = 18, PB = 32;
const IW = W - PL - PR;
const IH = H - PT - PB;

const svgEl = ref(null);
const clipRect = ref(null);
const hover = ref(null);
// Nuovi dati (es. cambio utente): l'indice in hover può non esistere più.
watch(() => props.data, () => { hover.value = null; });

const n = computed(() => props.data.length);
// Tetto dell'asse: margine sopra il massimo, arrotondato a un multiplo di 4
// così le 4 tacche sono intere e distinte (niente «2, 2, 1, 1» con valori
// piccoli, es. serie giornaliere). Minimo 4: con tutto a zero niente /0.
const niceTop = (max, headroom) => 4 * Math.max(1, Math.ceil((max * headroom) / 4));
const maxV = computed(() => niceTop(Math.max(0, ...props.data.map(pv)), 1.12));
// Asse dx: commenti, e con le visualizzazioni a sx anche le pubblicazioni.
const maxC = computed(() => niceTop(Math.max(0, ...props.data.map((d) => Math.max(d.comments, rv(d), hasViews.value ? d.posts : 0))), 1.18));

// Un solo punto (periodo di un giorno): al centro.
const xOf = (i) => (n.value > 1 ? PL + (i / (n.value - 1)) * IW : PL + IW / 2);

// Etichette asse X diradate con molti punti (es. 31 giorni): una ogni `step`,
// sempre la prima e l'ultima. Su schermi stretti ancora meno.
const maxLabels = typeof window !== 'undefined' && window.matchMedia('(max-width: 768px)').matches ? 6 : 12;
const labelStep = computed(() => Math.max(1, Math.ceil(n.value / maxLabels)));
const showLabel = (i) => i === 0 || i === n.value - 1 ? true : i % labelStep.value === 0 && n.value - 1 - i >= labelStep.value / 2;
const yV = (v) => PT + IH - (v / maxV.value) * IH;
const yC = (c) => PT + IH - (c / maxC.value) * IH;

const postsPts = computed(() => props.data.map((d, i) => [xOf(i), yV(pv(d))]));
const commentsPts = computed(() => props.data.map((d, i) => [xOf(i), yC(d.comments)]));
// Pubblicazioni sull'asse dx: solo quando a sx ci sono le visualizzazioni.
const postsRightPts = computed(() => props.data.map((d, i) => [xOf(i), yC(d.posts)]));
const postsRightLine = computed(() => bezierPath(postsRightPts.value));
const reactionsPts = computed(() => props.data.map((d, i) => [xOf(i), yC(rv(d))]));
const reactionsLine = computed(() => bezierPath(reactionsPts.value));
// Titolo asse dx: le serie che ci stanno sopra.
const rightAxisLabel = computed(() => [hasViews.value ? 'post' : null, 'comm.', hasReactions.value ? 'reaz.' : null].filter(Boolean).join(' · '));

const postsLine = computed(() => bezierPath(postsPts.value));
const commentsLine = computed(() => bezierPath(commentsPts.value));
const areaPath = computed(() => `${postsLine.value} L${xOf(n.value - 1)},${PT + IH} L${PL},${PT + IH} Z`);

const vTicks = computed(() => [0, 0.25, 0.5, 0.75, 1].map((f) => ({
    y: PT + IH * (1 - f),
    labelV: fmtNum(Math.round(maxV.value * f)),
    labelC: Math.round(maxC.value * f),
})));

onMounted(() => {
    const el = clipRect.value;
    if (!el) return;

    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduced) { el.setAttribute('width', IW); return; }

    const duration = 920;
    const delay = 280;

    setTimeout(() => {
        const start = performance.now();
        const tick = (now) => {
            const t = Math.min((now - start) / duration, 1);
            const eased = t === 1 ? 1 : 1 - Math.pow(2, -10 * t);
            el.setAttribute('width', IW * eased);
            if (t < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    }, delay);
});

function handleMouseMove(e) {
    const rect = svgEl.value.getBoundingClientRect();
    const mx = (e.clientX - rect.left) * (W / rect.width);
    const nearest = props.data.reduce((best, d, i) => {
        const dist = Math.abs(xOf(i) - mx);
        return dist < best.dist ? { dist, i } : best;
    }, { dist: Infinity, i: 0 });
    hover.value = nearest.i;
}

const hd = computed(() => (hover.value !== null ? props.data[hover.value] : null));
const tooltipLeft = computed(() => Math.min(Math.max((xOf(hover.value) / W) * 100, 10), 80) + '%');
</script>

<template>
    <div style="position: relative">

        <!-- Legend: icon-badge language consistent with stat cards -->
        <div class="chart-legend">
            <div class="chart-legend-item">
                <div class="stat-icon-badge" style="background: color-mix(in srgb, var(--sky) 14%, var(--bg-surface)); width: 26px; height: 26px">
                    <Icon :name="hasViews ? 'eye' : 'calendar'" :size="14" style="color: var(--sky)" />
                </div>
                <span class="chart-legend-label">{{ hasViews ? 'Visualizzazioni' : 'Pubblicazioni' }}</span>
                <span class="chart-legend-axis">asse sx</span>
            </div>
            <div v-if="hasViews" class="chart-legend-item">
                <div class="stat-icon-badge" style="background: color-mix(in srgb, var(--g500) 14%, var(--bg-surface)); width: 26px; height: 26px">
                    <Icon name="calendar" :size="14" style="color: var(--g500)" />
                </div>
                <span class="chart-legend-label">Pubblicazioni</span>
                <span class="chart-legend-axis">asse dx</span>
            </div>
            <div class="chart-legend-item">
                <div class="stat-icon-badge" style="background: color-mix(in srgb, var(--primary) 14%, var(--bg-surface)); width: 26px; height: 26px">
                    <Icon name="chat" :size="14" style="color: var(--primary)" />
                </div>
                <span class="chart-legend-label">Commenti</span>
                <span class="chart-legend-axis">asse dx</span>
            </div>
            <div v-if="hasReactions" class="chart-legend-item">
                <div class="stat-icon-badge" style="background: color-mix(in srgb, var(--danger) 14%, var(--bg-surface)); width: 26px; height: 26px">
                    <Icon name="heart" :size="14" style="color: var(--danger)" />
                </div>
                <span class="chart-legend-label">Reazioni</span>
                <span class="chart-legend-axis">asse dx</span>
            </div>
        </div>

        <svg ref="svgEl" :viewBox="`0 0 ${W} ${H}`"
             style="width: 100%; height: auto; display: block; cursor: crosshair"
             @mousemove="handleMouseMove" @mouseleave="hover = null">
            <defs>
                <linearGradient id="dualFill" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="var(--sky)" stop-opacity="0.22" />
                    <stop offset="100%" stop-color="var(--sky)" stop-opacity="0.02" />
                </linearGradient>
                <clipPath id="chartReveal">
                    <rect ref="clipRect" :x="PL" y="0" width="0" :height="H" />
                </clipPath>
            </defs>

            <!-- Grid + axis labels: always visible -->
            <line v-for="(t, i) in vTicks" :key="'grid' + i"
                  :x1="PL" :x2="W - PR" :y1="t.y" :y2="t.y"
                  stroke="var(--g100)" stroke-width="1" />
            <text v-for="(t, i) in vTicks" :key="'lv' + i"
                  :x="PL - 8" :y="t.y + 4" text-anchor="end"
                  font-size="10.5" fill="var(--g400)">{{ t.labelV }}</text>
            <text v-for="(t, i) in vTicks" :key="'lc' + i"
                  :x="W - PR + 8" :y="t.y + 4" text-anchor="start"
                  font-size="10.5" fill="color-mix(in srgb, var(--primary) 60%, var(--g400))">{{ t.labelC }}</text>
            <text :x="PL - 8" :y="PT - 6" text-anchor="end"
                  font-size="9.5" fill="var(--sky-strong)" font-weight="600">{{ hasViews ? 'views' : 'post' }}</text>
            <!-- Titolo asse dx allineato al bordo: «post · comm.» non entra nel margine. -->
            <text :x="W - 2" :y="PT - 6" text-anchor="end"
                  font-size="9.5" fill="var(--primary)" font-weight="600">{{ rightAxisLabel }}</text>
            <template v-for="(d, i) in data" :key="'m' + i">
                <text v-if="showLabel(i)" :x="xOf(i)" :y="H - 8" text-anchor="middle"
                      font-size="11" fill="var(--g400)">{{ d.label }}</text>
            </template>

            <!-- Chart data: clip-revealed left to right -->
            <path :d="areaPath" fill="url(#dualFill)" clip-path="url(#chartReveal)" />
            <path :d="postsLine" fill="none" stroke="var(--sky)" stroke-width="2.5"
                  stroke-linecap="round" stroke-linejoin="round" clip-path="url(#chartReveal)" />
            <path v-if="hasViews" :d="postsRightLine" fill="none" stroke="var(--g500)" stroke-width="2"
                  stroke-linecap="round" stroke-linejoin="round" clip-path="url(#chartReveal)" />
            <path v-if="hasReactions" :d="reactionsLine" fill="none" stroke="var(--danger)" stroke-width="2"
                  stroke-linecap="round" stroke-linejoin="round" clip-path="url(#chartReveal)" />
            <path :d="commentsLine" fill="none" stroke="var(--primary)" stroke-width="2"
                  stroke-linecap="round" stroke-linejoin="round"
                  stroke-dasharray="5 3" clip-path="url(#chartReveal)" />

            <!-- Un solo punto (periodo di un giorno): le linee non si vedono, mostra i punti. -->
            <template v-if="n === 1">
                <circle :cx="postsPts[0][0]" :cy="postsPts[0][1]" r="4.5" fill="var(--sky)" />
                <circle :cx="commentsPts[0][0]" :cy="commentsPts[0][1]" r="4" fill="var(--primary)" />
                <circle v-if="hasViews" :cx="postsRightPts[0][0]" :cy="postsRightPts[0][1]" r="4" fill="var(--g500)" />
                <circle v-if="hasReactions" :cx="reactionsPts[0][0]" :cy="reactionsPts[0][1]" r="4" fill="var(--danger)" />
            </template>

            <template v-if="hover !== null">
                <line :x1="xOf(hover)" :x2="xOf(hover)" :y1="PT" :y2="PT + IH"
                      stroke="var(--g200)" stroke-width="1" stroke-dasharray="4 3" />
                <circle :cx="postsPts[hover][0]" :cy="postsPts[hover][1]"
                        r="4.5" fill="var(--bg-surface)" stroke="var(--sky)" stroke-width="2.5" />
                <circle :cx="commentsPts[hover][0]" :cy="commentsPts[hover][1]"
                        r="4" fill="var(--bg-surface)" stroke="var(--primary)" stroke-width="2" />
                <circle v-if="hasViews" :cx="postsRightPts[hover][0]" :cy="postsRightPts[hover][1]"
                        r="4" fill="var(--bg-surface)" stroke="var(--g500)" stroke-width="2" />
                <circle v-if="hasReactions" :cx="reactionsPts[hover][0]" :cy="reactionsPts[hover][1]"
                        r="4" fill="var(--bg-surface)" stroke="var(--danger)" stroke-width="2" />
            </template>
        </svg>

        <div v-if="hd" class="dual-tooltip" :style="{ left: tooltipLeft }">
            <div class="dual-tooltip__month">{{ hd.title ?? hd.label }}</div>
            <div class="dual-tooltip__row">
                <Icon name="calendar" :size="12" style="color: #7dd3fc; flex-shrink: 0" />
                <span style="color: #94a3b8">Pubblicazioni</span>
                <b style="color: #fff; margin-left: auto">{{ hd.posts.toLocaleString('it-IT') }}</b>
            </div>
            <div v-if="hasViews" class="dual-tooltip__row">
                <Icon name="eye" :size="12" style="color: #7dd3fc; flex-shrink: 0" />
                <span style="color: #94a3b8">Visualizzazioni</span>
                <b style="color: #fff; margin-left: auto">{{ hd.views.toLocaleString('it-IT') }}</b>
            </div>
            <div class="dual-tooltip__row">
                <Icon name="chat" :size="12" style="color: #93c5fd; flex-shrink: 0" />
                <span style="color: #94a3b8">Commenti</span>
                <b style="color: #fff; margin-left: auto">{{ hd.comments }}</b>
            </div>
            <div v-if="hasReactions" class="dual-tooltip__row">
                <Icon name="heart" :size="12" style="color: #fda4af; flex-shrink: 0" />
                <span style="color: #94a3b8">Reazioni</span>
                <b style="color: #fff; margin-left: auto">{{ rv(hd).toLocaleString('it-IT') }}</b>
            </div>
        </div>
    </div>
</template>

<style scoped>
/* Legend */
.chart-legend {
    display: flex;
    flex-wrap: wrap; /* tre voci: su mobile vanno a capo */
    gap: 10px 20px;
    margin-bottom: 14px;
}

.chart-legend-item {
    display: flex;
    align-items: center;
    gap: 8px;
}

.chart-legend-label {
    font-size: 13px;
    font-weight: 600;
    color: var(--ink);
}

.chart-legend-axis {
    font-size: 11px;
    color: var(--g400);
    white-space: nowrap;
}

/* Tooltip */
.dual-tooltip {
    position: absolute;
    top: 36px;
    transform: translateX(-50%);
    background: var(--bg-tooltip);
    color: #fff;
    border-radius: 8px;
    padding: 9px 13px;
    font-size: 12px;
    line-height: 1.5;
    pointer-events: none;
    white-space: nowrap;
    z-index: 5;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.3);
}

.dual-tooltip__month {
    font-weight: 700;
    margin-bottom: 6px;
    color: #fff;
}

.dual-tooltip__row {
    display: flex;
    align-items: center;
    gap: 6px;
}

.dual-tooltip__row + .dual-tooltip__row {
    margin-top: 3px;
}
</style>
