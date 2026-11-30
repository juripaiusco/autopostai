<script setup>
import { computed } from 'vue';
import ChannelIcon from '@/Components/ChannelIcon.vue';
import { CH_CONFIG } from '@/data/dashboardMock';

// Pannello "Metriche per canale": barre pubblicazioni + tabella dettaglio.
// data: [{ id, posts, comments, replies, opens, views, reach, views_per_post,
// followers, followers_delta }] da DashboardMetrics. opens solo per newsletter
// (aperture SMTP); views/reach/follower dagli insights social, null = N/D.
const props = defineProps({
    data: { type: Array, required: true },
    period: { type: String, default: '' },
});

const fmt = (n) => n.toLocaleString('it-IT');
const SOCIAL = ['facebook', 'instagram', 'linkedin'];
const signed = (n) => (n > 0 ? '+' : n < 0 ? '−' : '±') + fmt(Math.abs(n));

const maxPosts = computed(() => Math.max(...props.data.map((c) => c.posts)));

const rows = computed(() => props.data.map((c) => ({
    ...c,
    cfg: CH_CONFIG[c.id],
    pct: maxPosts.value > 0 ? (c.posts / maxPosts.value) * 100 : 0,
})));
</script>

<template>
    <div class="card dash-card card-clip channel-metrics">
        <div class="channel-metrics__head">
            <div class="channel-metrics__title">Metriche per canale</div>
            <div class="channel-metrics__sub">Pubblicazioni · visualizzazioni · follower · commenti · risposte AI<template v-if="period"> — {{ period }}</template></div>
        </div>

        <div class="channel-metrics__body">
            <!-- Barre views -->
            <div class="cm-bars">
                <div class="cm-bars__head">Pubblicazioni</div>
                <div v-for="ch in rows" :key="ch.id" class="cm-bar-row">
                    <span
                        class="cm-bar-icon"
                        :style="{ background: `color-mix(in srgb, ${ch.cfg.color} 12%, var(--bg-surface))`, color: ch.cfg.color }"
                    >
                        <ChannelIcon :id="ch.id" :size="14" />
                    </span>
                    <span class="cm-bar-label">{{ ch.cfg.label }}</span>
                    <div class="cm-bar-track">
                        <div class="cm-bar-fill" :style="{ width: `${ch.pct.toFixed(2)}%`, background: ch.cfg.color }" />
                    </div>
                    <span class="cm-bar-value">{{ fmt(ch.posts) }}</span>
                </div>
            </div>

            <!-- Tabella dettaglio -->
            <div class="cm-detail">
                <table>
                    <thead>
                        <tr>
                            <th>Canale</th>
                            <th title="Visualizzazioni">Views</th>
                            <th title="Persone raggiunte: somma per post, chi ha visto più post conta più volte">Raggiunti</th>
                            <th>Views / post</th>
                            <th title="Follower attuali e variazione nel periodo">Follower</th>
                            <th>Commenti</th>
                            <th title="Risposte AI">Risp. AI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="ch in rows" :key="ch.id">
                            <td>{{ ch.cfg.label }}</td>
                            <!-- Newsletter: niente commenti, al loro posto le aperture (solo SMTP) -->
                            <!-- Insights: solo social; WordPress/Newsletter non hanno API standard -->
                            <template v-if="SOCIAL.includes(ch.id)">
                                <td>
                                    <span v-if="ch.views !== null">{{ fmt(ch.views) }}</span>
                                    <span v-else class="cm-empty" title="Dato non ancora disponibile">—</span>
                                </td>
                                <td>
                                    <span v-if="ch.reach !== null">{{ fmt(ch.reach) }}</span>
                                    <span v-else class="cm-empty" title="Dato non ancora disponibile">—</span>
                                </td>
                                <td>
                                    <span v-if="ch.views_per_post !== null" class="cm-vpp">{{ fmt(ch.views_per_post) }}</span>
                                    <span v-else class="cm-empty">—</span>
                                </td>
                                <td>
                                    <template v-if="ch.followers !== null">
                                        {{ fmt(ch.followers) }}
                                        <span class="cm-delta" :class="{ 'cm-delta--up': ch.followers_delta > 0 }"
                                              title="Variazione nel periodo">{{ signed(ch.followers_delta) }}</span>
                                    </template>
                                    <span v-else class="cm-empty">—</span>
                                </td>
                            </template>
                            <td v-else colspan="4" class="cm-na">statistiche non disponibili</td>
                            <td v-if="ch.opens !== null" colspan="2">
                                <span v-if="ch.opens > 0">{{ fmt(ch.opens) }} aperture</span>
                                <span v-else class="cm-empty">—</span>
                                <span class="cm-empty" style="margin-left: 6px">(solo SMTP)</span>
                            </td>
                            <template v-else>
                                <td>
                                    <span v-if="ch.comments > 0">{{ fmt(ch.comments) }}</span>
                                    <span v-else class="cm-empty">—</span>
                                </td>
                                <td>
                                    <span v-if="ch.replies > 0">{{ fmt(ch.replies) }}</span>
                                    <span v-else class="cm-empty">—</span>
                                </td>
                            </template>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>

<style scoped>
.channel-metrics__head {
    padding: 16px 20px;
    border-bottom: 1px solid var(--border);
}
.channel-metrics__title {
    font: 700 16px/1.3 var(--font-ui);
    color: var(--ink);
}
.channel-metrics__sub {
    font: 400 12px/1.4 var(--font-ui);
    color: var(--g500);
    margin-top: 2px;
}
.channel-metrics__body {
    display: grid;
    grid-template-columns: minmax(260px, 2fr) 3fr;
}
@media (max-width: 1000px) {
    .channel-metrics__body {
        grid-template-columns: 1fr;
    }
    .cm-bars {
        border-right: none;
        border-bottom: 1px solid var(--g100);
    }
}

/* Barre views */
.cm-bars {
    padding: 0 20px 14px;
    border-right: 1px solid var(--g100);
}
.cm-bars__head {
    font: 700 11px/1.3 var(--font-ui);
    letter-spacing: .05em;
    text-transform: uppercase;
    color: var(--g500);
    background: var(--g50);
    padding: 10px 20px;
    margin: 0 -20px;
}
.cm-bar-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 0;
}
.cm-bar-row:not(:last-child) {
    border-bottom: 1px solid var(--g100);
}
.cm-bar-icon {
    width: 28px;
    height: 28px;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.cm-bar-label {
    font: 600 13px/1.3 var(--font-ui);
    color: var(--ink);
    width: 84px;
    flex-shrink: 0;
}
.cm-bar-track {
    flex: 1;
    height: 6px;
    background: var(--g100);
    border-radius: 9999px;
    overflow: hidden;
}
.cm-bar-fill {
    height: 100%;
    border-radius: 9999px;
}
.cm-bar-value {
    font: 700 13px/1.3 var(--font-ui);
    color: var(--ink);
    width: 50px;
    text-align: right;
    flex-shrink: 0;
}

/* Tabella dettaglio */
.cm-detail {
    overflow-x: auto;
}
.cm-detail table {
    width: 100%;
    border-collapse: collapse;
}
.cm-detail thead th {
    font: 700 11px/1.3 var(--font-ui);
    letter-spacing: .05em;
    text-transform: uppercase;
    color: var(--g500);
    background: var(--g50);
    padding: 10px 12px;
    text-align: right;
    white-space: nowrap;
}
.cm-detail thead th:first-child {
    text-align: left;
    padding-left: 20px;
}
.cm-detail tbody tr {
    border-top: 1px solid var(--g100);
    transition: background .12s;
}
.cm-detail tbody tr:hover {
    background: var(--g50);
}
.cm-detail td {
    padding: 13px 12px;
    font: 500 13px/1.4 var(--font-ui);
    color: var(--g600);
    text-align: right;
    white-space: nowrap;
}
.cm-detail td:first-child {
    text-align: left;
    padding-left: 20px;
    font: 600 13px/1.4 var(--font-ui);
    color: var(--ink);
}
.cm-vpp {
    font-weight: 700;
    color: var(--ink);
}
.cm-empty {
    color: var(--g300);
}
.cm-na {
    text-align: center !important;
    color: var(--g300) !important;
    font-size: 12px !important;
}
.cm-delta {
    margin-left: 4px;
    font-size: 11.5px;
    font-weight: 600;
    color: var(--g500);
}
.cm-delta--up {
    color: var(--st-pub-fg);
}
</style>
