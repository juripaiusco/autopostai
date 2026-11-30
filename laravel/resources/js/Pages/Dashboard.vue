<script setup>
import { computed, ref } from 'vue';
import { Head, usePage, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import DashStatWidget from '@/Components/DashStatWidget.vue';
import DualAxisChart from '@/Components/DualAxisChart.vue';
import ChannelDonut from '@/Components/ChannelDonut.vue';
import PostsTable from '@/Components/PostsTable.vue';
import WidgetHeader from '@/Components/Layout/WidgetHeader.vue';
import TopChannelCard from '@/Components/Domain/TopChannelCard.vue';
import ChannelMetricsPanel from '@/Components/Domain/ChannelMetricsPanel.vue';
import DateRangePicker from '@/Components/UI/DateRangePicker.vue';
import ComboboxSelect from '@/Components/UI/ComboboxSelect.vue';
import { CH_CONFIG } from '@/data/dashboardMock';
import { rangeLabel } from '@/lib/dateRange';

// Metriche da App\Services\DashboardMetrics: dati interni + insights delle
// piattaforme (visualizzazioni, persone raggiunte, follower). Un valore null
// negli insights = non ancora letti dal worker, si mostra «—».
const props = defineProps({
    // metrics.period = periodo effettivo { from, to, days } (filtro in alto a destra).
    metrics: { type: Object, required: true },
    recentPosts: { type: Array, required: true },
});

const user = computed(() => usePage().props.auth?.user);
const userName = computed(() => user.value?.name ?? 'Mario Rossi');

// isAdmin/isManager/activeUser sono condivisi globalmente (HandleInertiaRequests)
// e già usati da AppLayout per il filtro sidebar + barra di contesto; qui
// servono solo per adattare l'header/i sottotitoli di questa pagina.
const isAdmin = computed(() => usePage().props.isAdmin);
const isManager = computed(() => usePage().props.isManager);
const activeUser = computed(() => usePage().props.activeUser);

const s = computed(() => props.metrics.stats);
// Area filtri in alto a destra: per ora solo il periodo. Preset adatti a un
// andamento (niente "oggi"/futuro), sempre valorizzato (non azzerabile).
const PERIOD_PRESETS = ['last7', 'last30', 'last90', 'month', 'prevMonth', 'year'];
const GRANULARITY = { day: 'per giorno', week: 'per settimana', month: 'per mese' };
const range = computed(() => ({ from: props.metrics.period.from, to: props.metrics.period.to }));
const periodLabel = computed(() => rangeLabel(range.value.from, range.value.to));
// Nei sottotitoli a metà frase: «… · ultimi 30 giorni».
const period = computed(() => periodLabel.value.charAt(0).toLowerCase() + periodLabel.value.slice(1));

// «Andamento comunicazione»: tutti i canali o uno solo. Le serie per canale
// arrivano già nella pagina (metrics.series_by_channel): cambio istantaneo.
const chartChannel = ref('all');
const CHART_CHANNELS = [
    { id: 'all', name: 'Tutti i canali' },
    ...Object.keys(props.metrics.series_by_channel ?? {}).map((id) => ({ id, name: CH_CONFIG[id]?.label ?? id })),
];
const chartSeries = computed(() => (chartChannel.value === 'all'
    ? props.metrics.series
    : props.metrics.series_by_channel?.[chartChannel.value] ?? props.metrics.series));
const chartChannelLabel = computed(() => CHART_CHANNELS.find((c) => c.id === chartChannel.value)?.name ?? 'Tutti i canali');
// La X del combobox svuota il valore: si torna a «Tutti i canali».
const setChartChannel = (id) => { chartChannel.value = id ?? 'all'; };

// Follower: istantanea, niente trend % — al suo posto la variazione nel periodo.
const followersSub = computed(() => {
    const f = s.value.followers;
    if (f.value === null) return 'in attesa dei dati dei social';
    const d = f.delta ?? 0;
    return `${d > 0 ? '+' : d < 0 ? '−' : '±'}${Math.abs(d).toLocaleString('it-IT')} nel periodo · social + newsletter`;
});

function setRange({ from, to }) {
    router.get(route('dashboard'), { from, to }, { preserveState: true, preserveScroll: true, replace: true });
}

</script>

<template>
    <Head title="Dashboard" />

    <AppLayout current="dashboard" :user="userName">
        <div class="dash-head">
            <div v-if="activeUser" style="display: flex; align-items: center; gap: 16px">
                <div class="scope-av" style="width: 54px; height: 54px; font-size: 21.6px; background: var(--sky-50); color: var(--sky-strong)">
                    {{ activeUser.name.split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase() }}
                </div>
                <div style="min-width: 0">
                    <h1 style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap">
                        {{ activeUser.name }}
                        <span v-if="activeUser.role === 'manager' || activeUser.role === 'amministratore'" class="scope-rb" :class="activeUser.role">
                            {{ activeUser.role === 'manager' ? 'Manager' : 'Admin' }}
                        </span>
                    </h1>
                    <p class="muted" style="margin: 6px 0 0">Dati utente · {{ activeUser.email }} · {{ period }}</p>
                </div>
            </div>
            <div v-else>
                <h1>Ciao, {{ userName.split(' ')[0] }} 👋</h1>
                <p class="muted">{{ isAdmin ? 'Riepilogo di tutti gli utenti' : isManager ? 'Riepilogo dei tuoi utenti' : 'Riepilogo' }} · {{ period }} · aggiornato adesso</p>
            </div>

            <!-- Area filtri dell'andamento: qui andranno anche i filtri futuri. -->
            <div class="dash-filters" aria-label="Filtri dashboard">
                <DateRangePicker :model-value="range" variant="card" :clearable="false" :future="false"
                    :presets="PERIOD_PRESETS" @update:model-value="setRange" />
            </div>
        </div>

        <!-- Riga 1: risultati (post, persone raggiunte, visualizzazioni, reazioni);
             riga 2: interazioni, uscite e audience (follower). -->
        <div class="stat-grid">
            <DashStatWidget :index="0" icon="calendar" label="Post pubblicati" :value="s.posts.value" sub="vs periodo precedente" :trend="s.posts.trend" color="var(--g500)" :spark-data="s.posts.spark" />
            <DashStatWidget :index="1" icon="users" label="Persone raggiunte" :value="s.reach.value"
                :sub="s.reach.value === null ? 'in attesa dei dati dei social' : 'somma per post'"
                :trend="s.reach.trend" color="var(--success)" :spark-data="s.reach.spark"
                title="Somma delle persone raggiunte da ogni post (newsletter: email consegnate): chi ha visto più post conta più volte" />
            <DashStatWidget :index="2" icon="eye" label="Visualizzazioni" :value="s.views.value"
                :sub="s.views.value === null ? 'in attesa dei dati dei social' : 'social + email aperte'"
                title="Visualizzazioni su Facebook, Instagram e LinkedIn più le email aperte della newsletter"
                :trend="s.views.trend" color="var(--sky)" :spark-data="s.views.spark" />
            <DashStatWidget :index="3" icon="heart" label="Reazioni" :value="s.reactions.value"
                :sub="s.reactions.value === null ? 'in attesa dei dati dei social' : 'reazioni e Mi piace sui social'"
                :trend="s.reactions.trend" color="var(--danger)" :spark-data="s.reactions.spark" />
            <DashStatWidget :index="4" icon="chat" label="Commenti ricevuti" :value="s.comments.value" sub="interazioni sui social" :trend="s.comments.trend" color="var(--primary)" :spark-data="s.comments.spark" />
            <DashStatWidget :index="5" icon="sparkles" label="Risposte AI" :value="s.replies.value" sub="inviate in automatico" :trend="s.replies.trend" color="var(--sky-strong)" :spark-data="s.replies.spark" />
            <DashStatWidget :index="6" icon="send" label="Uscite sui canali" :value="s.outputs.value" sub="post × canale" :trend="s.outputs.trend" color="var(--g500)" :spark-data="s.outputs.spark" />
            <DashStatWidget :index="7" icon="users" label="Follower" :value="s.followers.value"
                :sub="followersSub" color="var(--success)"
                title="Follower di Facebook, Instagram e LinkedIn più i contatti attivi della newsletter" />
        </div>

        <div class="card card-pad dash-card">
            <WidgetHeader title="Andamento comunicazione"
                :sub="`${chartChannelLabel} · ${GRANULARITY[metrics.granularity]} · ${period}`">
                <template #action>
                    <div class="dash-chart-channel">
                        <ComboboxSelect id="dash-chart-channel" :model-value="chartChannel" :options="CHART_CHANNELS"
                            :option-label="(o) => o?.name ?? ''" :filter-keys="['name']"
                            placeholder="Canale…" empty-text="Nessun canale" @update:model-value="setChartChannel" />
                    </div>
                </template>
            </WidgetHeader>
            <DualAxisChart :data="chartSeries" />
        </div>

        <div class="dash-grid">
            <div class="card card-pad card-col">
                <WidgetHeader title="Distribuzione per canale" :sub="`Pubblicazioni, visualizzazioni, reazioni e commenti per piattaforma · ${period}`" />
                <div class="donut-wrap">
                    <ChannelDonut :data="metrics.channels" />
                </div>
            </div>
            <div class="card card-pad card-col">
                <WidgetHeader title="Canali in evidenza" :sub="`Il canale che guida ogni metrica · ${period}`" />
                <TopChannelCard :data="metrics.channels" />
            </div>
        </div>

        <ChannelMetricsPanel :data="metrics.channels" :period="period" />

        <div class="card card-clip">
            <div class="card-pad card-pad--flush">
                <WidgetHeader
                    title="Ultimi post inviati"
                    :sub="activeUser ? `I post più recenti di ${activeUser.name}` : 'I 10 post più recenti su tutti i canali'"
                >
                    <template #action>
                        <button class="btn btn-light btn-sm" @click="router.visit(route('posts'))">
                            Vedi tutti <Icon name="arrowRight" :size="15" />
                        </button>
                    </template>
                </WidgetHeader>
            </div>
            <PostsTable :posts="recentPosts" />
        </div>
    </AppLayout>
</template>
