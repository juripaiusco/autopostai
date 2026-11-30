<script setup>
import ChipPicker from '@/Components/UI/ChipPicker.vue';
import FieldRow from '@/Components/UI/FieldRow.vue';
import SecretField from '@/Components/UI/SecretField.vue';
import ConnectionBadge from '@/Components/UI/ConnectionBadge.vue';
import Icon from '@/Components/Icon.vue';
import { ref } from 'vue';

const props = defineProps({
    // { url, username, password(Hint|Clear), categoryId, connected, categories, ga4PropertyId, ga4ServiceAccount }
    modelValue: { type: Object, required: true },
});

const emit = defineEmits(['update', 'fetch-categories']);

// Email del service account FaPer3 da aggiungere in GA4 come Visualizzatore.
const copied = ref(false);
function copyServiceAccount() {
    try { navigator.clipboard?.writeText(props.modelValue.ga4ServiceAccount || ''); } catch {}
    copied.value = true;
    setTimeout(() => { copied.value = false; }, 1400);
}
</script>

<template>
    <div>
        <FieldRow id="acc-wp-url" label="URL del sito" help="L'indirizzo del tuo sito WordPress.">
            <input id="acc-wp-url" class="control" type="url" :value="modelValue.url" placeholder="https://iltuosito.it"
                @input="emit('update', 'url', $event.target.value)" />
        </FieldRow>
        <div class="acc-grid-2">
            <FieldRow id="acc-wp-username" label="Username" help="Utente con permessi di pubblicazione.">
                <input id="acc-wp-username" class="control" type="text" :value="modelValue.username" placeholder="admin"
                    @input="emit('update', 'username', $event.target.value)" />
            </FieldRow>
            <FieldRow id="acc-wp-password" label="Application Password" help="Usa una password applicativa, non quella di accesso.">
                <SecretField id="acc-wp-password" :model-value="modelValue.password" placeholder="xxxx xxxx xxxx xxxx"
                    :saved-hint="modelValue.passwordHint" :cleared="!!modelValue.passwordClear"
                    @update:model-value="emit('update', 'password', $event)" @clear="emit('update', 'passwordClear', $event)" />
            </FieldRow>
        </div>

        <div v-if="modelValue.categories?.length" class="acc-field">
            <label class="acc-row-label">Categoria</label>
            <span class="acc-row-help">Scegli la categoria del sito in cui salvare gli articoli.</span>
            <ChipPicker :options="modelValue.categories" :model-value="modelValue.categoryId"
                count-label="articoli" aria-label="Categoria WordPress"
                @update:model-value="emit('update', 'categoryId', $event)" />
        </div>
        <FieldRow v-else id="acc-wp-category" label="Categoria ID" help="L'ID della categoria in cui salvare gli articoli. Si popola come elenco dopo aver caricato le categorie.">
            <input id="acc-wp-category" class="control" type="text" :value="modelValue.categoryId" placeholder="es. 8"
                @input="emit('update', 'categoryId', $event.target.value)" />
        </FieldRow>

        <div class="acc-verify-row">
            <ConnectionBadge :state="modelValue.connected ? 'ok' : 'off'" />
            <span class="acc-hint-inline">Le chiavi sono uniche, non duplicarle.</span>
            <button type="button" class="acc-verify" style="margin-left:auto" @click="emit('fetch-categories')">
                <Icon name="link" :size="15" />
                {{ modelValue.categories?.length ? 'Aggiorna categorie' : 'Carica categorie' }}
            </button>
        </div>

        <div class="acc-divider" style="margin-top:22px" />

        <FieldRow id="acc-wp-ga4" label="Statistiche da Google Analytics 4"
            help="Facoltativo. Con l'ID della proprietà GA4 del sito, FaPer3 mostra visualizzazioni e lettori di ogni articolo. Si contano solo le pagine degli articoli pubblicati, anche se la proprietà misura altri siti.">
            <input id="acc-wp-ga4" class="control" type="text" inputmode="numeric" :value="modelValue.ga4PropertyId"
                placeholder="ID proprietà, es. 386884164"
                @input="emit('update', 'ga4PropertyId', $event.target.value)" />
        </FieldRow>
        <div v-if="modelValue.ga4ServiceAccount" class="acc-field">
            <label class="acc-row-label" for="acc-wp-ga4-sa">Accesso da concedere in Google Analytics</label>
            <span class="acc-row-help">
                In GA4: Amministrazione → Gestione accessi proprietà → «+» → aggiungi questo indirizzo con ruolo
                <strong>Visualizzatore</strong>. L'ID proprietà è in Amministrazione → Dettagli proprietà.
            </span>
            <div class="acc-secret">
                <input id="acc-wp-ga4-sa" class="control" type="text" readonly :value="modelValue.ga4ServiceAccount" />
                <button type="button" class="acc-iconbtn" title="Copia" aria-label="Copia indirizzo" @click="copyServiceAccount">
                    <Icon :name="copied ? 'check' : 'copy'" :size="17" />
                </button>
            </div>
        </div>
    </div>
</template>
