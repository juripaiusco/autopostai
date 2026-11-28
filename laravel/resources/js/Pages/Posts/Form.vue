<script setup>
import { ref, reactive, computed, watch, nextTick } from 'vue';
import { Head, http, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/Layout/PageHeader.vue';
import StepBar from '@/Components/Posts/StepBar.vue';
import StepWrite from '@/Components/Posts/StepWrite.vue';
import StepMedia from '@/Components/Posts/StepMedia.vue';
import StepPublish from '@/Components/Posts/StepPublish.vue';
import { preloadPageWave, startPageWave } from '@/lib/pageWave.js';
import { normalizeContent } from '@/lib/postText.js';

const props = defineProps({
    mode: { type: String, default: 'create' }, // 'create' | 'edit'
    channelsMeta: { type: Object, default: () => ({}) }, // { [channelId]: { available, replyOn } }
    users: { type: Array, default: () => [] },
    post: { type: Object, default: null },
    // Copia appena creata da "Salva e aggiungi": abilita l'avviso di doppia pubblicazione.
    seriesCopy: { type: Boolean, default: false },
    imageModels: { type: Array, default: () => [] }, // [{ id, name, provider, description }]
    defaultImageModel: { type: String, default: null },
});

const userName = computed(() => usePage().props.auth?.user?.name ?? '');

// Errori di validazione del server dopo "Salva": prima non venivano mostrati e
// il salvataggio sembrava ignorato. Il wizard è a passi e un errore può
// riguardare un campo di un altro passo (es. immagini): riepilogo unico,
// visibile su ogni passo.
const errorMessages = computed(() => Object.values(usePage().props.errors ?? {}));

const CHANNELS_CFG = [
    { id: 'facebook', label: 'Facebook', limit: 63206 },
    { id: 'instagram', label: 'Instagram', limit: 2200 },
    { id: 'linkedin', label: 'LinkedIn', limit: 3000 },
    { id: 'wordpress', label: 'WordPress', limit: null },
    { id: 'newsletter', label: 'Newsletter', limit: null },
];

const selectedUser = computed(() => props.users.find((u) => u.id === form.user_id));

// Sempre tutti i 5 canali: quelli non abilitati sull'account restano visibili
// ma disattivati, cosi' si vede cosa gestisce FaPer3 anche se non e' collegato.
const activeChannelsMeta = computed(() => {
    if (props.mode === 'edit') return props.channelsMeta;
    if (props.users.length > 0) return selectedUser.value?.channelsMeta ?? {};
    return props.channelsMeta;
});

const channels = computed(() => CHANNELS_CFG.map((c) => ({
    ...c,
    available: !!activeChannelsMeta.value[c.id]?.available,
    replyOn: !!activeChannelsMeta.value[c.id]?.replyOn,
    provider: activeChannelsMeta.value[c.id]?.provider ?? null,
})));

function defaultChannelOptions(id) {
    if (id === 'wordpress') return { categories: [] };
    if (id === 'newsletter') return { list: null, tag_id: null };
    return { comments_enabled: false, auto_reply_enabled: false };
}

// Il post gia' salvato ha 'on'/'available' misti alle opzioni nel JSON grezzo:
// qui si tiene solo cio' che serve al form (i canali selezionati -> opzioni).
function channelsFromPost(rawChannels) {
    const result = {};
    for (const [id, data] of Object.entries(rawChannels ?? {})) {
        if (!data?.on) continue;
        const { on, ...opts } = data;
        result[id] = { ...defaultChannelOptions(id), ...opts };
    }
    return result;
}

function buildForm() {
    if (props.mode === 'edit' && props.post) {
        return {
            title: props.post.title ?? '',
            channels: channelsFromPost(props.post.channels),
            ai_prompt_post: props.post.ai_prompt_post ?? '',
            ai_prompt_comment: props.post.ai_prompt_comment ?? '',
            ai_content: props.post.ai_content ?? '',
            ai_content_format: props.post.ai_content_format ?? 'markdown',
            ai_content_social: props.post.ai_content_social ?? null,
            // null = template newsletter dell'account
            nl_template_custom: props.post.nl_template_custom ?? null,
            existingImages: (props.post.images ?? []).map((i) => ({ filename: i.filename, url: i.url })),
            newImages: [],
            img_ai_check_on: props.post.img_ai_check_on ?? false,
            published_at: props.post.published_at ?? '',
            preview_token_log_ids: [],
        };
    }

    return {
        title: '',
        user_id: null,
        channels: {},
        ai_prompt_post: '',
        ai_prompt_comment: '',
        ai_content: '',
        ai_content_format: 'markdown',
        ai_content_social: null,
        nl_template_custom: null,
        existingImages: [],
        newImages: [],
        img_ai_check_on: false,
        published_at: '',
        // Log dei token di ogni "Genera anteprima": al salvataggio il server li collega al post.
        preview_token_log_ids: [],
    };
}

const form = reactive(buildForm());

// "Salva e aggiungi" crea la copia 1 minuto dopo l'originale, sugli stessi
// canali: se esce entro un'ora e l'utente non la adatta, il contenuto viene
// pubblicato due volte. Calcolato sulla data del form: spostandola oltre
// l'ora l'avviso sparisce.
const seriesCopyWarning = computed(() => {
    if (!props.seriesCopy || !form.published_at) return null;
    const at = new Date(form.published_at);
    if (Number.isNaN(at.getTime()) || at.getTime() - Date.now() > 60 * 60 * 1000) return null;
    return at.toLocaleTimeString('it-IT', { hour: '2-digit', minute: '2-digit' });
});

const step = ref(0);
// Al passo Pubblica la libreria dell'onda di salvataggio si scarica in anticipo.
watch(step, (v) => { if (v === 2) preloadPageWave(); }, { immediate: true });
const saving = ref(false);

const STEP_LABELS = ['Scrivi', 'Media', 'Pubblica'];

function set(key, value) {
    form[key] = value;
}

function toggleChannel(id) {
    if (form.channels[id]) {
        delete form.channels[id];
    } else {
        form.channels[id] = defaultChannelOptions(id);
    }
}

function setChannelOption(id, field, value) {
    form.channels[id] = { ...form.channels[id], [field]: value };
}

if (props.mode === 'create' && props.users.length > 0) {
    watch(() => form.user_id, () => { form.channels = {}; });
}

const canAdvance = computed(() => {
    if (step.value === 0) {
        if (props.mode === 'create' && props.users.length > 0 && !form.user_id) return false;
        return Object.keys(form.channels).length > 0;
    }
    return true;
});

function next() {
    if (!canAdvance.value) return;
    step.value = Math.min(step.value + 1, STEP_LABELS.length - 1);
}

function back() {
    step.value = Math.max(step.value - 1, 0);
}

function goto(i) {
    step.value = i;
}

// Account per cui si sta scrivendo — serve per gli endpoint di fetch live
// (categorie WordPress, liste Newsletter), che leggono le credenziali di
// QUELL'account, non necessariamente di chi sta compilando il form.
const targetUserId = computed(() => {
    if (props.mode === 'edit') return props.post.ownerId;
    if (props.users.length > 0) return form.user_id;
    return usePage().props.auth?.user?.id ?? null;
});

function buildPayload(action) {
    const { existingImages, newImages, ...rest } = form;
    // Il passo "Pubblica" adegua già il testo ai canali, ma si può salvare
    // anche dopo aver cambiato i canali senza tornarci: qui l'ultima parola.
    const { content, format } = normalizeContent(rest.ai_content, rest.ai_content_format, Object.keys(rest.channels));

    return {
        ...rest,
        ai_content: content,
        ai_content_format: format,
        ai_content_social: rest.ai_content_social ?? '',
        // Senza newsletter fra i canali il template non vale (il server lo scarta comunque).
        nl_template_custom: rest.channels.newsletter ? (rest.nl_template_custom ?? '') : '',
        // In FormData un array vuoto non viene inviato: WordPress senza
        // categorie ({ categories: [] }) spariva e, se era l'unico canale,
        // il server rispondeva "canali obbligatorio". 'on' tiene sempre la
        // chiave del canale (PostChannels::build guarda solo la presenza).
        channels: Object.fromEntries(Object.entries(rest.channels).map(([id, opts]) => [id, { ...opts, on: true }])),
        action,
        images: newImages.map((i) => i.file),
        keep_images: JSON.stringify(existingImages.map((i) => i.filename)),
    };
}

function submit(action, sourceEl = null) {
    saving.value = true;
    const payload = buildPayload(action);
    // Transizione: si fotografa la pagina e la foto copre <main> mentre Inertia
    // carica la pagina nuova sotto; poi un'onda dal pulsante premuto la rivela.
    // La risposta aspetta solo la foto (pochi ms), mai l'animazione.
    const wavePromise = startPageWave(() => document.querySelector('main'), sourceEl)
        .catch(() => null);
    const releaseResponse = http.onResponse(async (response) => {
        await wavePromise;
        return response;
    });
    let revealed = false;
    const options = {
        forceFormData: true,
        // Inertia 3 su post/put tiene lo stato del componente di default:
        // "Salva e aggiungi" torna su questa stessa pagina (Modifica della
        // copia) e il form restava quello dell'originale. Lo stato si tiene
        // solo con errori di validazione, per non perdere quanto inserito.
        preserveState: 'errors',
        onSuccess: async () => {
            revealed = true;
            const wave = await wavePromise;
            await nextTick();
            requestAnimationFrame(() => wave?.reveal());
        },
        onFinish: async () => {
            releaseResponse();
            saving.value = false;
            // Errori di validazione o di rete: niente onda, la foto sfuma.
            if (!revealed) (await wavePromise)?.cancel();
        },
    };
    if (props.mode === 'edit') {
        router.put(route('posts.update', props.post.id), payload, options);
        return;
    }
    router.post(route('posts.store'), payload, options);
}
</script>

<template>
    <Head :title="mode === 'edit' ? 'Modifica post' : 'Nuovo post'" />

    <AppLayout :current="'posts'" :user="userName">
        <template #page-header>
            <PageHeader :crumbs="[{ label: 'Post', href: route('posts') }, { label: mode === 'edit' ? 'Modifica post' : 'Nuovo post', current: true }]" />
        </template>

        <div class="acc-content">
            <div class="card card-pad">
                <StepBar :current="step" :labels="STEP_LABELS" :free-nav="mode === 'edit'" @goto="goto" />

                <div v-if="seriesCopyWarning" class="pf-series-warn" role="alert">
                    <strong>Attenzione: rischio doppia pubblicazione.</strong>
                    Questa copia uscirà alle {{ seriesCopyWarning }}, tra meno di un'ora, sugli stessi canali del post originale.
                    Adatta canali e contenuto (o cambia data) prima che parta, altrimenti verrà pubblicata due volte.
                </div>

                <div v-if="errorMessages.length" class="pf-errors" role="alert">
                    <strong>Il post non è stato salvato:</strong>
                    <ul>
                        <li v-for="(message, i) in errorMessages" :key="i">{{ message }}</li>
                    </ul>
                </div>

                <Transition name="pf-step" mode="out-in">
                    <div class="pf-step-content" :key="step">
                        <StepWrite v-if="step === 0" :form="form" :channels="channels" :users="users"
                            :mode="mode" :owner="post?.owner ?? null" :target-user-id="targetUserId"
                            @set="set" @toggle-channel="toggleChannel" @set-channel-option="setChannelOption" />
                        <StepMedia v-else-if="step === 1" :form="form" :target-user-id="targetUserId"
                            :image-models="imageModels" :default-image-model="defaultImageModel" @set="set" />
                        <StepPublish v-else :form="form" :channels="channels" :saving="saving" :mode="mode"
                            :target-user-id="targetUserId"
                            @set="set" @back="back" @save="submit('save', $event)" @save-and-add="submit('save_and_add', $event)"
                            @publish-now="submit('publish_now', $event)" />
                    </div>
                </Transition>

                <div v-if="step < 2" class="pf-footer">
                    <button v-if="step > 0" type="button" class="btn btn-secondary" @click="back">← Indietro</button>
                    <div class="spacer"></div>
                    <button type="button" class="btn btn-dark" :disabled="!canAdvance" @click="next">Avanti →</button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
