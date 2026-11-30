<script setup>
import { computed } from 'vue';
import Icon from '@/Components/Icon.vue';
import ChannelIcon from '@/Components/ChannelIcon.vue';
import StatusPill from '@/Components/StatusPill.vue';
import { CH_CONFIG } from '@/data/dashboardMock';
import { htmlToText } from '@/lib/postText.js';

const props = defineProps({
    channelId: { type: String, required: true },
    status: { type: String, required: true },
    publishedAt: { type: String, default: null },
    commentsCount: { type: Number, default: 0 },
    // post.channelEdit[canale]: { editable, content, format (html|text), pending, error }
    edit: { type: Object, default: null },
    // Solo canale newsletter: Post::newsletterProgress() (null se non uscita).
    newsletter: { type: Object, default: null },
    // Social, campagne newsletter e WordPress (Google Analytics 4):
    // post.insightsByChannel[canale] (worker insights_get) —
    // { views, reach, reactions, comments, shares, saves, clicks, fetched_at },
    // null = non ancora letto. Un campo null = la piattaforma non lo fornisce.
    insights: { type: Object, default: null },
});

const emit = defineEmits(['edit']);

const def = CH_CONFIG[props.channelId] ?? { label: props.channelId, color: '#6b7280' };

const excerpt = computed(() => {
    const text = props.edit?.format === 'html' ? htmlToText(props.edit.content) : (props.edit?.content ?? '');
    return text.length > 220 ? `${text.slice(0, 220)}…` : text;
});

// Perché il pulsante non c'è: la piattaforma non lo consente (Post::EDITABLE_AFTER_PUBLISH)
// oppure il post su questo canale non è ancora uscito.
const NOT_EDITABLE = {
    instagram: 'Instagram non permette di modificare un post già pubblicato.',
    newsletter: 'Newsletter già inviata: non si può modificare.',
    linkedin: 'Modifica da LinkedIn non ancora disponibile.',
};
const lockedReason = computed(() => (
    props.edit?.editable ? null : (NOT_EDITABLE[props.channelId] ?? 'Non ancora pubblicato su questo canale.')
));

const SOCIAL = ['facebook', 'instagram', 'linkedin'];
const fmt = (n) => (n === null || n === undefined ? null : n.toLocaleString('it-IT'));

// Social: insights della piattaforma; commenti dalla piattaforma se letti,
// altrimenti quelli raccolti dal monitoraggio. LinkedIn non dà i salvataggi
// ma i click: al loro posto. WordPress: visualizzazioni e lettori unici
// dell'articolo da Google Analytics 4 (se l'account ha la proprietà collegata).
// Newsletter smtp_custom: numeri da channels.newsletter (stats + recipients).
// Mailchimp/Brevo: report della campagna (consegnate, aperte, click) letto dal worker.
const metrics = computed(() => {
    const nl = props.newsletter;
    if (props.channelId === 'newsletter' && nl?.campaign) {
        // Campagna Mailchimp/Brevo: report letto dal worker (insights_get).
        const i = props.insights ?? {};
        const rate = (num, den) => (num != null && den > 0 ? `${Math.round((num / den) * 100)}%` : null);
        return [
            { lab: 'Consegnate', val: fmt(i.reach) },
            { lab: 'Aperte', val: fmt(i.views), title: 'Persone che hanno aperto l\'email' },
            { lab: 'Tasso apertura', val: rate(i.views, i.reach) },
            { lab: 'Click', val: fmt(i.clicks), title: 'Persone che hanno cliccato almeno un link' },
            { lab: 'Tasso di click', val: rate(i.clicks, i.reach) },
            { lab: 'Click su aperte', val: rate(i.clicks, i.views), title: 'Chi ha cliccato tra chi ha aperto' },
        ];
    }
    if (props.channelId === 'newsletter') {
        const smtp = nl && !nl.campaign;
        const delivered = smtp ? nl.sent - nl.bounced : null;
        return [
            { lab: 'Destinatari', val: smtp ? fmt(nl.total) : null },
            { lab: 'Inviate', val: smtp ? fmt(nl.sent) : null },
            { lab: 'Da inviare', val: smtp && nl.total !== null ? fmt(Math.max(0, nl.total - nl.sent)) : null },
            { lab: 'Aperte', val: smtp ? fmt(nl.opened) : null },
            { lab: 'Tasso apertura', val: smtp && delivered > 0 ? `${Math.round((nl.opened / delivered) * 100)}%` : null },
            { lab: 'Rimbalzate', val: smtp ? fmt(nl.bounced) : null },
        ];
    }
    if (props.channelId === 'wordpress') {
        const i = props.insights ?? {};
        return [
            { lab: 'Views', val: fmt(i.views), title: 'Visualizzazioni della pagina (Google Analytics)' },
            { lab: 'Lettori', val: fmt(i.reach), title: 'Utenti unici che hanno aperto l\'articolo (Google Analytics)' },
            {
                lab: 'Views / lettore',
                val: i.views != null && i.reach > 0 ? (i.views / i.reach).toLocaleString('it-IT', { maximumFractionDigits: 1 }) : null,
            },
        ];
    }
    const i = props.insights ?? {};
    return [
        { lab: 'Views', val: fmt(i.views) },
        { lab: 'Raggiunti', val: fmt(i.reach), title: 'Persone che hanno visto il post' },
        { lab: props.channelId === 'instagram' ? 'Mi piace' : 'Reazioni', val: fmt(i.reactions) },
        { lab: 'Commenti', val: fmt(i.comments ?? props.commentsCount) },
        { lab: 'Condivisioni', val: fmt(i.shares) },
        props.channelId === 'linkedin'
            ? { lab: 'Click', val: fmt(i.clicks) }
            : { lab: 'Salvataggi', val: fmt(i.saves) },
    ];
});

const sending = computed(() => props.newsletter?.sending ?? false);
const pct = computed(() => {
    const nl = props.newsletter;
    return nl?.total ? Math.min(100, Math.round((nl.sent / nl.total) * 100)) : 0;
});
const foot = computed(() => {
    const nl = props.newsletter;
    if (nl && !nl.campaign) {
        if (!nl.sending) return 'Invio completato';
        return nl.total !== null ? `Invio in corso · ${fmt(nl.sent)} di ${fmt(nl.total)}` : 'Invio in corso';
    }
    if (props.channelId === 'wordpress') {
        return props.insights?.fetched_at
            ? `Dati di Google Analytics aggiornati il ${formatDate(props.insights.fetched_at)}`
            : 'Statistiche da Google Analytics: arrivano se la proprietà GA4 è collegata all\'account';
    }
    if (SOCIAL.includes(props.channelId) || nl?.campaign) {
        return props.insights?.fetched_at
            ? `Dati della piattaforma aggiornati il ${formatDate(props.insights.fetched_at)}`
            : 'Dati della piattaforma in arrivo: si aggiornano nel corso della giornata';
    }
    return 'Andamento non disponibile';
});

function formatDate(value) {
    if (!value) return '—';
    return new Date(value).toLocaleDateString('it-IT', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}
</script>

<template>
    <div class="card ps-ch-card">
        <div class="ps-ch-card__head">
            <span class="ps-ch-card__badge" :style="{ background: `color-mix(in srgb, ${def.color} 12%, var(--bg-surface))`, color: def.color }">
                <ChannelIcon :id="channelId" :size="18" />
            </span>
            <div class="ps-ch-card__head-text">
                <div class="ps-ch-card__head-row">
                    <span class="ps-ch-card__label">{{ def.label }}</span>
                    <StatusPill :status="status" :sending="sending" />
                </div>
                <div class="ps-ch-card__date">Pubblicato {{ formatDate(publishedAt) }}</div>
            </div>
        </div>

        <div v-if="excerpt" class="ps-ch-card__excerpt" :style="{ borderLeftColor: def.color }">
            {{ excerpt }}
        </div>

        <div class="ps-ch-card__metrics">
            <div v-for="m in metrics" :key="m.lab" class="ps-ch-card__metric" :title="m.title ?? null">
                <div class="ps-ch-card__metric-lab">{{ m.lab }}</div>
                <div class="ps-ch-card__metric-val" :class="{ 'is-nd': m.val === null }">
                    {{ m.val ?? 'N/D' }}
                </div>
            </div>
        </div>

        <div class="ps-ch-card__edit">
            <p v-if="lockedReason" class="ps-ch-card__edit-note">{{ lockedReason }}</p>
            <template v-else>
                <p v-if="edit.pending" class="ps-ch-card__edit-note">Aggiornamento in corso…</p>
                <p v-else-if="edit.error" class="ps-ch-card__edit-note is-error" :title="edit.error">
                    Ultimo aggiornamento non riuscito: {{ edit.error }}
                </p>
                <button type="button" class="btn btn-light btn-sm" :disabled="edit.pending" @click="emit('edit')">
                    <Icon name="pencil" :size="14" /> Modifica post
                </button>
            </template>
        </div>

        <div class="ps-ch-card__foot">
            <span v-if="sending && newsletter?.total" class="ps-ch-card__bar" role="progressbar"
                  :aria-valuenow="pct" aria-valuemin="0" aria-valuemax="100" :aria-label="foot">
                <span class="ps-ch-card__bar-fill" :style="{ transform: `scaleX(${pct / 100})` }"></span>
            </span>
            {{ foot }}
        </div>
    </div>
</template>
