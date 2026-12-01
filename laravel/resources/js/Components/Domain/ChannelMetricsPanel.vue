<script setup>
import { computed, ref } from 'vue';
import ChannelIcon from '@/Components/ChannelIcon.vue';
import SortableTh from '@/Components/UI/SortableTh.vue';
import { CH_CONFIG } from '@/data/dashboardMock';

// Pannello "Metriche per canale": gli stessi KPI per tutti i canali, per
// confrontarli. data: [{ id, posts, comments, replies, views, reach, reactions,
// views_per_post, followers, followers_delta }] da DashboardMetrics.
// Newsletter (SMTP e campagne Mailchimp/Brevo) sugli stessi KPI: views = email
// aperte, raggiunti = email consegnate, follower = iscritti della lista o
// contatti attivi. WordPress: pagine viste e lettori unici da Google Analytics 4,
// niente reazioni né follower («—»).
// null = dato non disponibile («—»).
const props = defineProps({
    data: { type: Array, required: true },
    period: { type: String, default: '' },
});

const fmt = (n) => n.toLocaleString('it-IT');
const signed = (n) => (n > 0 ? '+' : n < 0 ? '−' : '±') + fmt(Math.abs(n));

// Tooltip delle celle newsletter: cosa significa il numero per le email.
const NL_HINT = {
    views: 'Email aperte (persone che hanno aperto)',
    reach: 'Email consegnate',
    followers: 'Iscritti della lista Mailchimp/Brevo o, per la newsletter FaPer3, contatti attivi',
};

// WordPress: dati dell'articolo da Google Analytics 4.
const WP_HINT = {
    views: 'Pagine viste degli articoli (Google Analytics)',
    reach: 'Lettori unici degli articoli, somma per articolo (Google Analytics)',
};
const HINTS = { newsletter: NL_HINT, wordpress: WP_HINT };

// Ordinamento client-side (pochi canali, dati già in pagina). Primo click su
// una colonna: decrescente (il canale migliore in alto); secondo: crescente;
// terzo: torna all'ordine originale. I valori mostrati come «—» (null, o 0
// per post/commenti/risposte) stanno sempre in fondo.
const sort = ref(null);
const dir = ref('desc');
const ZERO_IS_EMPTY = ['posts', 'comments', 'replies'];

function toggleSort(col) {
    if (sort.value !== col) {
        sort.value = col;
        dir.value = 'desc';
    } else if (dir.value === 'desc') {
        dir.value = 'asc';
    } else {
        sort.value = null;
        dir.value = 'desc';
    }
}

const isEmpty = (c, key) => c[key] === null || (ZERO_IS_EMPTY.includes(key) && c[key] <= 0);

const rows = computed(() => {
    const list = props.data.map((c) => ({
        ...c,
        cfg: CH_CONFIG[c.id],
        hint: (key) => HINTS[c.id]?.[key] ?? null,
    }));
    const key = sort.value;
    if (!key) return list;
    const sign = dir.value === 'asc' ? 1 : -1;
    // Array.prototype.sort è stabile: a parità resta l'ordine del server.
    return [...list].sort((a, b) => {
        const ea = isEmpty(a, key);
        const eb = isEmpty(b, key);
        if (ea || eb) return ea === eb ? 0 : ea ? 1 : -1;
        return (a[key] - b[key]) * sign;
    });
});
</script>

<template>
    <div class="card dash-card card-clip channel-metrics">
        <div class="channel-metrics__head">
            <div class="channel-metrics__title">Metriche per canale</div>
            <div class="channel-metrics__sub">Gli stessi indicatori per ogni canale, per confrontarli<template v-if="period"> — {{ period }}</template></div>
        </div>

        <div class="cm-detail">
            <table>
                <thead>
                    <tr>
                        <th>Canale</th>
                        <SortableTh label="Post" column="posts" :sort="sort" :dir="dir" align="right" @sort="toggleSort" />
                        <SortableTh label="Views" column="views" :sort="sort" :dir="dir" align="right" @sort="toggleSort"
                                    title="Visualizzazioni (newsletter: email aperte; WordPress: pagine viste da Google Analytics)" />
                        <SortableTh label="Raggiunti" column="reach" :sort="sort" :dir="dir" align="right" @sort="toggleSort"
                                    title="Persone raggiunte, somma per post (newsletter: email consegnate; WordPress: lettori unici)" />
                        <SortableTh label="Views / post" column="views_per_post" :sort="sort" :dir="dir" align="right" @sort="toggleSort" />
                        <SortableTh label="Reazioni" column="reactions" :sort="sort" :dir="dir" align="right" @sort="toggleSort"
                                    title="Reazioni / Mi piace" />
                        <SortableTh label="Follower" column="followers" :sort="sort" :dir="dir" align="right" @sort="toggleSort"
                                    title="Follower attuali e variazione nel periodo (newsletter: contatti attivi)" />
                        <SortableTh label="Commenti" column="comments" :sort="sort" :dir="dir" align="right" @sort="toggleSort" />
                        <SortableTh label="Risp. AI" column="replies" :sort="sort" :dir="dir" align="right" @sort="toggleSort"
                                    title="Risposte AI" />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="ch in rows" :key="ch.id">
                        <td>
                            <div class="cm-ch">
                                <span class="cm-ch__icon" :style="{ background: `color-mix(in srgb, ${ch.cfg.color} 12%, var(--bg-surface))`, color: ch.cfg.color }">
                                    <ChannelIcon :id="ch.id" :size="14" />
                                </span>
                                {{ ch.cfg.label }}
                            </div>
                        </td>
                        <td>
                            <span v-if="ch.posts > 0">{{ fmt(ch.posts) }}</span>
                            <span v-else class="cm-empty">—</span>
                        </td>
                        <td :title="ch.hint('views')">
                            <span v-if="ch.views !== null">{{ fmt(ch.views) }}</span>
                            <span v-else class="cm-empty">—</span>
                        </td>
                        <td :title="ch.hint('reach')">
                            <span v-if="ch.reach !== null">{{ fmt(ch.reach) }}</span>
                            <span v-else class="cm-empty">—</span>
                        </td>
                        <td>
                            <span v-if="ch.views_per_post !== null" class="cm-strong">{{ fmt(ch.views_per_post) }}</span>
                            <span v-else class="cm-empty">—</span>
                        </td>
                        <td>
                            <span v-if="ch.reactions !== null">{{ fmt(ch.reactions) }}</span>
                            <span v-else class="cm-empty">—</span>
                        </td>
                        <td :title="ch.hint('followers')">
                            <template v-if="ch.followers !== null">
                                {{ fmt(ch.followers) }}
                                <span class="cm-delta" :class="{ 'cm-delta--up': ch.followers_delta > 0 }"
                                      title="Variazione nel periodo">{{ signed(ch.followers_delta) }}</span>
                            </template>
                            <span v-else class="cm-empty">—</span>
                        </td>
                        <td>
                            <span v-if="ch.comments > 0">{{ fmt(ch.comments) }}</span>
                            <span v-else class="cm-empty">—</span>
                        </td>
                        <td>
                            <span v-if="ch.replies > 0">{{ fmt(ch.replies) }}</span>
                            <span v-else class="cm-empty">—</span>
                        </td>
                    </tr>
                </tbody>
            </table>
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

.cm-detail {
    overflow-x: auto;
}
.cm-detail table {
    width: 100%;
    min-width: 760px;
    border-collapse: collapse;
    font-variant-numeric: tabular-nums;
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
    padding: 11px 12px;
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
.cm-detail td:last-child,
.cm-detail th:last-child {
    padding-right: 20px;
}
.cm-ch {
    display: flex;
    align-items: center;
    gap: 10px;
}
.cm-ch__icon {
    width: 28px;
    height: 28px;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.cm-strong {
    font-weight: 700;
    color: var(--ink);
}
.cm-empty {
    color: var(--g300);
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
