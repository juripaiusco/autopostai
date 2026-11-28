<script setup>
import { ref, computed } from 'vue';
import Icon from '@/Components/Icon.vue';
import ImageLightbox from '@/Components/Posts/ImageLightbox.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import ComboboxSelect from '@/Components/UI/ComboboxSelect.vue';
import OptionRow from '@/Components/UI/OptionRow.vue';
import ToggleSwitch from '@/Components/UI/ToggleSwitch.vue';
import ImageGenLoader from '@/Components/Posts/ImageGenLoader.vue';
import { hasCustomTemplate } from '@/lib/newsletterTemplate.js';

const props = defineProps({
    form: { type: Object, required: true },
    targetUserId: { type: [Number, String], default: null },
    imageModels: { type: Array, default: () => [] }, // [{ id, name, provider, description }]
    defaultImageModel: { type: String, default: null },
});

const emit = defineEmits(['set']);

const tab = ref('carica');

// HTML newsletter personalizzato: ogni immagine mostra il suo [image N] da copiare.
const showShortcodes = computed(() => hasCustomTemplate(props.form));
const copiedIndex = ref(null);
async function copyShortcode(index) {
    try {
        await navigator.clipboard.writeText(`[image ${index + 1}]`);
        copiedIndex.value = index;
        setTimeout(() => { if (copiedIndex.value === index) copiedIndex.value = null; }, 1500);
    } catch {
        // Clipboard non disponibile (http, permessi): lo shortcode resta leggibile.
    }
}
const fileInput = ref(null);

const TABS = [
    ['carica', 'Carica'],
    ['genera', 'Genera con AI'],
    ['archivio', 'Archivio'],
];

function selectTab(id) {
    tab.value = id;
    if (id === 'archivio') loadArchive();
}

const totalImages = computed(() => props.form.existingImages.length + props.form.newImages.length);
const allPreviews = computed(() => [
    ...props.form.existingImages.map((i) => i.url),
    ...props.form.newImages.map((i) => i.previewUrl),
]);
const lightboxIndex = ref(null);

function csrfToken() {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * Immagine gia' ospitata lato server (nuova generazione o pescata
 * dall'archivio) -> scaricata come blob e accodata a newImages, cosi'
 * rientra nello stesso flusso di upload di un file scelto a mano.
 */
async function attachHostedImage({ url, filename }) {
    const blob = await (await fetch(url)).blob();
    const file = new File([blob], filename, { type: blob.type || 'image/png' });
    emit('set', 'newImages', [...props.form.newImages, { file, previewUrl: url }]);
}

/* ---------------- Carica ---------------- */
function addFiles(fileList) {
    const files = Array.from(fileList || []).filter((f) => f.type.startsWith('image/'));
    if (!files.length) return;
    const additions = files.map((file) => ({ file, previewUrl: URL.createObjectURL(file) }));
    emit('set', 'newImages', [...props.form.newImages, ...additions]);
}

function onDrop(e) {
    addFiles(e.dataTransfer?.files);
}

function onFileChange(e) {
    addFiles(e.target.files);
    e.target.value = '';
}

function removeExisting(index) {
    const arr = [...props.form.existingImages];
    arr.splice(index, 1);
    emit('set', 'existingImages', arr);
}

function removeNew(index) {
    const arr = [...props.form.newImages];
    const [removed] = arr.splice(index, 1);
    if (removed) URL.revokeObjectURL(removed.previewUrl);
    emit('set', 'newImages', arr);
}

/* ---------------- Genera con AI (job async + polling) ---------------- */
const genStep = ref(0); // 0=prompt 1=loading 2=result
const genPrompt = ref('');
const genResultUrl = ref(null);
const genResultFilename = ref(null);
const genFromArchive = ref(false); // true se il risultato mostrato viene dall'archivio (gia' aggiunto al post)
const genError = ref(null);
const genPendingUrl = ref(null); // immagine pronta, in attesa che l'animazione la riveli
const genFxFailed = ref(false); // animazione img-fx non disponibile → spinner classico
let pollTimer = null;

// Sempre il default all'apertura: la scelta non viene ricordata.
const genModel = ref(props.defaultImageModel);
const genModelName = computed(() => props.imageModels.find((m) => m.id === genModel.value)?.name ?? genModel.value);

function stopPolling() {
    clearTimeout(pollTimer);
    pollTimer = null;
}

async function pollJobStatus(jobId) {
    try {
        const res = await fetch(route('posts.image-status', [props.targetUserId, jobId]), { headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error('status failed');
        const json = await res.json();

        if (json.status === 'completed') {
            genResultUrl.value = json.url;
            genResultFilename.value = json.filename;
            genFromArchive.value = false;
            archiveLoaded.value = false; // il prossimo tab Archivio rifa' il fetch e la mostra
            // Con l'animazione: si passa al risultato quando l'immagine è "rivelata".
            if (genFxFailed.value) genStep.value = 2;
            else genPendingUrl.value = json.url;
            return;
        }
        if (json.status === 'failed') {
            genError.value = "Generazione non riuscita, riprova.";
            genStep.value = 0;
            return;
        }
        pollTimer = setTimeout(() => pollJobStatus(jobId), 3000);
    } catch (e) {
        genError.value = "Generazione non riuscita, riprova.";
        genStep.value = 0;
    }
}

async function handleGenerate() {
    if (!genPrompt.value.trim() || !genModel.value) return;
    genStep.value = 1;
    genError.value = null;
    genPendingUrl.value = null;
    stopPolling();
    try {
        const res = await fetch(route('posts.image-generate', props.targetUserId), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': csrfToken(), Accept: 'application/json' },
            body: JSON.stringify({ prompt: genPrompt.value, model: genModel.value }),
        });
        const json = await res.json();
        if (!res.ok) {
            genError.value = json.message ?? "Generazione non riuscita, riprova.";
            genStep.value = 0;
            return;
        }
        pollJobStatus(json.job_id);
    } catch (e) {
        genError.value = "Generazione non riuscita, riprova.";
        genStep.value = 0;
    }
}

async function saveAndUse() {
    if (!genResultUrl.value || !genResultFilename.value) return;
    await attachHostedImage({ url: genResultUrl.value, filename: genResultFilename.value });
    resetGenState();
    tab.value = 'carica';
}

function onGenFxFailed() {
    genFxFailed.value = true;
    if (genPendingUrl.value) genStep.value = 2; // il job era già finito
}

function resetGenState() {
    stopPolling();
    genStep.value = 0;
    genPendingUrl.value = null;
    genPrompt.value = '';
    genResultUrl.value = null;
    genResultFilename.value = null;
    genFromArchive.value = false;
}

function regenerate() {
    stopPolling();
    genStep.value = 0;
    genPendingUrl.value = null;
    genResultUrl.value = null;
    genResultFilename.value = null;
    genFromArchive.value = false;
}

/* ---------------- Archivio ---------------- */
const archiveImages = ref([]);
const archiveLoading = ref(false);
const archiveLoaded = ref(false);
const archiveError = ref(null);

async function loadArchive() {
    if (archiveLoaded.value || archiveLoading.value) return;
    archiveLoading.value = true;
    archiveError.value = null;
    try {
        const res = await fetch(route('posts.image-archive', props.targetUserId), { headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error('fetch failed');
        const json = await res.json();
        archiveImages.value = json.images;
        archiveLoaded.value = true;
    } catch (e) {
        archiveError.value = "Impossibile caricare l'archivio.";
    } finally {
        archiveLoading.value = false;
    }
}

async function pickFromArchive(img) {
    await attachHostedImage({ url: img.url, filename: img.filename });
    genPrompt.value = img.prompt ?? '';
    genResultUrl.value = img.url;
    genResultFilename.value = img.filename;
    genFromArchive.value = true;
    genStep.value = 2;
}

const deletingImage = ref(null);
const deletingLoading = ref(false);
const deleteError = ref(null);

function askDeleteArchive(img) {
    deletingImage.value = img;
    deleteError.value = null;
}

async function confirmDeleteArchive() {
    if (!deletingImage.value) return;
    deletingLoading.value = true;
    deleteError.value = null;
    try {
        const res = await fetch(route('posts.image-archive.destroy', [props.targetUserId, deletingImage.value.filename]), {
            method: 'DELETE',
            headers: { 'X-XSRF-TOKEN': csrfToken(), Accept: 'application/json' },
        });
        if (!res.ok) throw new Error('delete failed');
        archiveImages.value = archiveImages.value.filter((i) => i.filename !== deletingImage.value.filename);
        deletingImage.value = null;
    } catch (e) {
        deleteError.value = "Eliminazione non riuscita. Riprova.";
    } finally {
        deletingLoading.value = false;
    }
}
</script>

<template>
    <div>
        <div class="pf-media-wrap">
            <div class="pf-media-left">
                <div class="pf-tabs" role="tablist">
                    <button v-for="[id, label] in TABS" :key="id" type="button"
                        class="pf-tab" :class="{ 'pf-tab--active': tab === id }"
                        role="tab" :id="'pf-tab-' + id" :aria-selected="tab === id" :aria-controls="'pf-panel-' + id"
                        @click="selectTab(id)">{{ label }}</button>
                </div>

                <div class="pf-media-panel" role="tabpanel" :id="'pf-panel-' + tab" :aria-labelledby="'pf-tab-' + tab">
                <!-- Carica -->
                <div v-if="tab === 'carica'">
                    <div class="pf-dropzone" role="button" tabindex="0" aria-label="Carica immagini"
                        @dragover.prevent @drop.prevent="onDrop" @click="fileInput?.click()"
                        @keydown.enter.prevent="fileInput?.click()" @keydown.space.prevent="fileInput?.click()">
                        <Icon name="image" :size="46" />
                        <div class="pf-dropzone-title">Trascina qui le immagini</div>
                        <div class="pf-dropzone-sub">oppure <b>sfoglia i file</b></div>
                        <div class="pf-dropzone-hint">JPG, PNG, WebP — max 10 MB ciascuna, puoi selezionarne più di una</div>
                        <input ref="fileInput" type="file" accept="image/*" multiple style="display:none" @change="onFileChange" tabindex="-1" />
                    </div>
                    <div class="pf-note">
                        <Icon name="clock" :size="15" />
                        Il supporto <strong>video</strong> (Reels, Stories) è in arrivo.
                    </div>
                </div>

                <!-- Genera con AI -->
                <div v-else-if="tab === 'genera'">
                    <div v-if="genStep === 0">
                        <div class="acc-field" style="margin-bottom:0">
                            <label class="acc-row-label" for="post-img-prompt">Prompt immagine</label>
                            <span class="acc-row-help">Descrivi l'immagine che vuoi generare. Più sei specifico, meglio sarà il risultato.</span>
                            <textarea id="post-img-prompt" class="control" rows="4" v-model="genPrompt"
                                placeholder="Es. Una pizza margherita appena sfornata, luce calda e rustica, fotografia professionale" />
                        </div>
                        <div v-if="genError" class="pf-gen-error">{{ genError }}</div>
                        <div class="pf-gen-meta">
                            <div class="pf-gen-model">
                                <label class="sr-only" for="post-img-model">Modello</label>
                                <div class="pf-gen-model-select">
                                    <ComboboxSelect id="post-img-model" v-model="genModel" :options="imageModels" drop-up
                                        placeholder="Seleziona il modello" empty-text="Nessun modello trovato"
                                        :option-label="(o) => (o ? `${o.name} (${o.provider})` : '')"
                                        :filter-keys="['name', 'id', 'provider', 'description']">
                                        <template #option="{ option }">
                                            <div>{{ option.name }} <span class="pf-gen-model-provider">· {{ option.provider }}</span></div>
                                            <div class="pf-gen-model-desc">{{ option.description }}</div>
                                        </template>
                                    </ComboboxSelect>
                                </div>
                            </div>
                            <button type="button" class="btn btn-dark" :disabled="!genPrompt.trim() || !genModel" @click="handleGenerate">
                                <Icon name="sparkles" :size="16" />Genera immagine
                            </button>
                        </div>
                    </div>

                    <div v-else-if="genStep === 1" class="pf-gen-loading" :class="{ 'pf-gen-loading--fx': !genFxFailed }">
                        <div v-if="genFxFailed" class="pf-spinner"></div>
                        <ImageGenLoader v-else :image-url="genPendingUrl" :size="200" @revealed="genStep = 2" @failed="onGenFxFailed" />
                        <div class="pf-gen-loading-title">{{ genPendingUrl ? 'Ci siamo…' : 'Generazione in corso…' }}</div>
                        <div class="pf-gen-loading-sub">"{{ genPrompt }}"</div>
                        <div class="pf-gen-loading-sub">Modello: {{ genModelName }}</div>
                    </div>

                    <div v-else-if="genStep === 2 && genResultUrl" class="pf-fade-in">
                        <img :src="genResultUrl" alt="Immagine generata dall'AI" class="pf-gen-result-img" />
                        <div v-if="genPrompt" class="pf-gen-result-prompt">"{{ genPrompt }}"</div>
                        <div v-else class="pf-gen-result-prompt pf-gen-result-prompt--empty">Prompt non disponibile per questa immagine.</div>
                        <div class="pf-gen-actions">
                            <div v-if="genFromArchive" class="pf-gen-added-badge">
                                <Icon name="check" :size="15" />Già aggiunta al post
                            </div>
                            <button v-else type="button" class="btn btn-dark" style="flex:1" @click="saveAndUse">
                                <Icon name="bookmark" :size="16" />Salva e usa nel post
                            </button>
                            <button type="button" class="btn btn-secondary" @click="regenerate">Rifai</button>
                        </div>
                    </div>
                </div>

                <!-- Archivio -->
                <div v-else-if="tab === 'archivio'">
                    <div v-if="archiveLoading" class="pf-gen-loading">
                        <div class="pf-spinner"></div>
                        <div class="pf-gen-loading-title">Carico l'archivio…</div>
                    </div>
                    <div v-else-if="archiveError" class="pf-archive-empty">
                        <Icon name="image" :size="36" />
                        <div class="pf-archive-empty-text">{{ archiveError }}</div>
                    </div>
                    <div v-else-if="archiveImages.length === 0" class="pf-archive-empty">
                        <Icon name="image" :size="36" />
                        <div class="pf-archive-empty-text">Nessuna immagine generata ancora.</div>
                    </div>
                    <div v-else class="pf-archive-grid">
                        <div v-for="img in archiveImages" :key="img.filename" class="pf-archive-item" role="button" tabindex="0"
                            :aria-label="img.prompt ? `Usa immagine: ${img.prompt}` : 'Usa immagine'"
                            @click="pickFromArchive(img)" @keydown.enter.prevent="pickFromArchive(img)" @keydown.space.prevent="pickFromArchive(img)">
                            <img :src="img.url" :alt="img.prompt ?? 'Immagine generata'" loading="lazy" />
                            <button type="button" class="pf-archive-item-remove" aria-label="Elimina immagine dall'archivio"
                                @click.stop="askDeleteArchive(img)" @keydown.stop>×</button>
                        </div>
                    </div>
                </div>
                </div>
            </div>

            <!-- Immagini selezionate per il post -->
            <div class="pf-media-right">
                <div class="pf-media-right-title">Immagini selezionate</div>
                <div v-if="totalImages > 0" class="pf-media-grid">
                    <div v-for="(img, i) in form.existingImages" :key="'existing-' + img.filename" class="pf-media-grid-item">
                        <img :src="img.url" :alt="'Immagine ' + (i + 1)" role="button" tabindex="0" loading="lazy"
                            :aria-label="'Apri anteprima immagine ' + (i + 1)"
                            @click="lightboxIndex = i" @keydown.enter.prevent="lightboxIndex = i" @keydown.space.prevent="lightboxIndex = i" />
                        <button type="button" class="pf-media-grid-remove" aria-label="Rimuovi immagine" @click="removeExisting(i)">×</button>
                        <button v-if="showShortcodes" type="button" class="pf-media-shortcode" title="Copia lo shortcode per l'HTML della newsletter"
                            @click="copyShortcode(i)">{{ copiedIndex === i ? 'Copiato!' : `[image ${i + 1}]` }}</button>
                    </div>
                    <div v-for="(img, i) in form.newImages" :key="'new-' + i" class="pf-media-grid-item">
                        <img :src="img.previewUrl" :alt="'Nuova immagine ' + (i + 1)" role="button" tabindex="0" loading="lazy"
                            :aria-label="'Apri anteprima nuova immagine ' + (i + 1)"
                            @click="lightboxIndex = form.existingImages.length + i" @keydown.enter.prevent="lightboxIndex = form.existingImages.length + i" @keydown.space.prevent="lightboxIndex = form.existingImages.length + i" />
                        <button type="button" class="pf-media-grid-remove" aria-label="Rimuovi immagine" @click="removeNew(i)">×</button>
                        <button v-if="showShortcodes" type="button" class="pf-media-shortcode" title="Copia lo shortcode per l'HTML della newsletter"
                            @click="copyShortcode(form.existingImages.length + i)">{{ copiedIndex === form.existingImages.length + i ? 'Copiato!' : `[image ${form.existingImages.length + i + 1}]` }}</button>
                    </div>
                </div>
                <div v-else class="pf-media-empty">
                    <Icon name="image" :size="30" />
                    <div>Le immagini che aggiungi appariranno qui</div>
                </div>

                <!-- Come il check di v1: l'immagine va all'LLM solo se richiesto, da qualunque fonte arrivi -->
                <div v-if="totalImages > 0" class="pf-media-ai-check">
                    <OptionRow title="L'AI guarda l'immagine"
                        :help="'Attivalo se nel prompt chiedi all\'AI di ispirarsi all\'immagine: la usa per scrivere il testo e rispondere ai commenti.' + (totalImages > 1 ? ' Con più immagini guarda solo la prima.' : '')">
                        <template #control>
                            <ToggleSwitch :model-value="form.img_ai_check_on" @update:model-value="emit('set', 'img_ai_check_on', $event)" />
                        </template>
                    </OptionRow>
                </div>
            </div>
        </div>

        <ImageLightbox v-if="lightboxIndex !== null" :images="allPreviews" :index="lightboxIndex" @close="lightboxIndex = null" />

        <ConfirmModal v-if="deletingImage" title="Eliminare questa immagine dall'archivio?" danger
            confirm-label="Elimina" pending-label="Elimino…" :loading="deletingLoading" :error="deleteError"
            @confirm="confirmDeleteArchive" @cancel="deletingImage = null">
            L'immagine verrà eliminata definitivamente dall'archivio. Questa azione non può essere annullata.
        </ConfirmModal>
    </div>
</template>
