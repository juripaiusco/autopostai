<script setup>
import { computed } from 'vue';
import Icon from '@/Components/Icon.vue';
import ChannelIcon from '@/Components/ChannelIcon.vue';

// Cella "Attività" (lista post, post recenti Dashboard): commenti social,
// insights dei social (visualizzazioni, persone raggiunte) e invio newsletter,
// una metrica per riga così restano leggibili anche con numeri grandi in una
// colonna stretta. newsletter = Post::newsletterProgress(),
// insights = Post::insightsSummary() (null se il worker non ha ancora letto).
const props = defineProps({
    comments: { type: Number, default: 0 },
    channels: { type: Array, default: () => [] },
    newsletter: { type: Object, default: null },
    insights: { type: Object, default: null },
});

const hasSocial = computed(() => props.channels.some((c) => c !== 'newsletter'));
const nl = computed(() => props.newsletter);
const smtp = computed(() => (nl.value && !nl.value.campaign ? nl.value : null));

// Il locale it non abbrevia le migliaia: 4.448 per intero, da 10.000 in su 12,4k / 1,2M.
// Il tooltip mantiene i numeri esatti.
function fmt(n) {
    const short = (v, unit) => `${v.toLocaleString('it-IT', { maximumFractionDigits: 1 })}${unit}`;
    if (n >= 1_000_000) return short(Math.floor(n / 100_000) / 10, 'M');
    if (n >= 10_000) return short(Math.floor(n / 100) / 10, 'k');
    return n.toLocaleString('it-IT');
}

const delivered = computed(() => (smtp.value ? Math.max(0, smtp.value.sent - smtp.value.bounced) : 0));
const openRate = computed(() => (delivered.value ? Math.round((smtp.value.opened / delivered.value) * 100) : 0));

const plural = (n, one, many) => `${n.toLocaleString('it-IT')} ${n === 1 ? one : many}`;

const CH_LABEL = { facebook: 'Facebook', instagram: 'Instagram', linkedin: 'LinkedIn', wordpress: 'Sito' };
const ins = computed(() => (props.insights?.views != null || props.insights?.reach != null ? props.insights : null));

// Tooltip insights: totali di social e sito (WordPress/GA4) letti, poi visualizzazioni per canale.
const insTitle = computed(() => {
    const i = ins.value;
    if (!i) return '';
    const parts = [];
    if (i.views != null) parts.push(plural(i.views, 'visualizzazione', 'visualizzazioni'));
    if (i.reach != null) parts.push(plural(i.reach, 'persona raggiunta', 'persone raggiunte'));
    if (i.reactions != null) parts.push(plural(i.reactions, 'reazione', 'reazioni'));
    if (i.shares != null) parts.push(plural(i.shares, 'condivisione', 'condivisioni'));
    const perChannel = Object.entries(i.channels ?? {})
        .filter(([, c]) => c.views != null)
        .map(([id, c]) => `${CH_LABEL[id] ?? id} ${c.views.toLocaleString('it-IT')}`);
    return parts.join(' · ') + (perChannel.length > 1 ? ` (views: ${perChannel.join(' · ')})` : '');
});

// Campagna Mailchimp/Brevo: report della piattaforma (insights.newsletter).
const camp = computed(() => (nl.value?.campaign ? props.insights?.newsletter ?? null : null));
const campRate = computed(() => (camp.value?.views != null && camp.value?.reach > 0
    ? Math.round((camp.value.views / camp.value.reach) * 100) : null));

const nlTitle = computed(() => {
    const n = nl.value;
    if (!n) return '';
    if (n.campaign) {
        const c = camp.value;
        if (!c) return 'Campagna newsletter inviata · dati della piattaforma in arrivo';
        const parts = ['Campagna newsletter inviata'];
        if (c.reach != null) parts.push(plural(c.reach, 'email consegnata', 'email consegnate'));
        if (c.views != null) parts.push(`${plural(c.views, 'aperta', 'aperte')}${campRate.value !== null ? ` (${campRate.value}%)` : ''}`);
        if (c.clicks != null) parts.push(plural(c.clicks, 'click', 'click'));
        return parts.join(' · ');
    }

    const head = n.sending
        ? (n.total !== null
            ? `Invio in corso: ${n.sent.toLocaleString('it-IT')} di ${n.total.toLocaleString('it-IT')} email`
            : `Invio in corso: ${plural(n.sent, 'email inviata', 'email inviate')}`)
        : plural(n.sent, 'email inviata', 'email inviate');
    const parts = [head, `${plural(n.opened, 'aperta', 'aperte')} (${openRate.value}%)`];
    if (n.bounced) parts.push(plural(n.bounced, 'rimbalzata', 'rimbalzate'));
    return parts.join(' · ');
});
</script>

<template>
    <div v-if="hasSocial || nl" class="activity" :title="[insTitle, nlTitle].filter(Boolean).join('\n') || null">
        <span v-if="hasSocial" class="activity__row" :title="plural(comments, 'commento', 'commenti')">
            <Icon name="chat" :size="13" class="activity__icon" />
            <span class="activity__val">{{ fmt(comments) }}</span>
        </span>

        <template v-if="ins">
            <span v-if="ins.views != null" class="activity__row">
                <Icon name="eye" :size="13" class="activity__icon" />
                <span class="activity__val">{{ fmt(ins.views) }}</span>
                <span class="activity__muted">views</span>
            </span>
            <span v-if="ins.reach != null" class="activity__row">
                <Icon name="users" :size="13" class="activity__icon" />
                <span class="activity__val">{{ fmt(ins.reach) }}</span>
                <span class="activity__muted">raggiunti</span>
            </span>
        </template>

        <template v-if="nl">
            <template v-if="nl.campaign">
                <span class="activity__row">
                    <ChannelIcon id="newsletter" :size="13" class="activity__icon" />
                    <span v-if="camp?.reach != null" class="activity__val">{{ fmt(camp.reach) }}</span>
                    <span class="activity__muted">{{ camp?.reach != null ? 'consegnate' : 'Inviata' }}</span>
                </span>
                <span v-if="camp?.views != null" class="activity__row">
                    <Icon name="eye" :size="13" class="activity__icon" />
                    <span class="activity__val">{{ fmt(camp.views) }}</span>
                    <span class="activity__muted">aperte<template v-if="campRate !== null"> · {{ campRate }}%</template></span>
                </span>
            </template>

            <template v-else>
                <span class="activity__row">
                    <ChannelIcon id="newsletter" :size="13" class="activity__icon" />
                    <span class="activity__val">{{ fmt(nl.sent) }}</span>
                    <span v-if="nl.total !== null" class="activity__muted">/ {{ fmt(nl.total) }}</span>
                </span>

                <span v-if="delivered > 0" class="activity__row">
                    <Icon name="eye" :size="13" class="activity__icon" />
                    <span class="activity__val">{{ fmt(nl.opened) }}</span>
                    <span class="activity__muted">aperte · {{ openRate }}%</span>
                </span>
            </template>
        </template>
    </div>
    <span v-else class="activity__muted">—</span>
</template>

<style scoped>
.activity{ display: inline-flex; flex-direction: column; align-items: flex-start; gap: 4px; width: 100%; min-width: 0; max-width: 150px; font-variant-numeric: tabular-nums; font-size: 13px; line-height: 1.2; }
.activity__row{ display: flex; align-items: center; gap: 5px; max-width: 100%; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.activity__icon{ color: var(--g400); flex-shrink: 0; }
.activity__val{ color: var(--fg1); font-weight: 600; }
.activity__muted{ color: var(--fg3); font-weight: 500; font-size: 12px; overflow: hidden; text-overflow: ellipsis; }

@media (max-width: 640px){
    .activity{ align-items: flex-end; margin-left: auto; }
}
</style>
