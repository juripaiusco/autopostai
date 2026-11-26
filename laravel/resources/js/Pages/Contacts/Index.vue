<script setup>
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Icon from '@/Components/Icon.vue';
import StatusPill from '@/Components/StatusPill.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import PageHeader from '@/Components/Layout/PageHeader.vue';
import FilterTabs from '@/Components/UI/FilterTabs.vue';
import SearchInput from '@/Components/UI/SearchInput.vue';
import ComboboxSelect from '@/Components/UI/ComboboxSelect.vue';
import DateRangePicker from '@/Components/UI/DateRangePicker.vue';
import FilterMenu from '@/Components/UI/FilterMenu.vue';
import { rangeLabel } from '@/lib/dateRange';
import SortableTh from '@/Components/UI/SortableTh.vue';
import Pagination from '@/Components/UI/Pagination.vue';
import { useTableFilters } from '@/Composables/useTableFilters';

const props = defineProps({
    contacts: { type: Object, required: true },
    showAccount: { type: Boolean, required: true },
    availableTags: { type: Array, default: () => [] },
    filters: { type: Object, required: true },
    counts: { type: Object, required: true },
});

const userName = computed(() => usePage().props.auth?.user?.name ?? 'Mario Rossi');

const { search, reload, setFilter, handleSort, clearSearch } = useTableFilters({
    routeName: 'contacts',
    filters: () => props.filters,
});

const TABS = computed(() => [
    { id: 'tutti', label: 'Tutti', count: props.counts.tutti },
    { id: 'active', label: 'Attivi', count: props.counts.active },
    { id: 'unverified', label: 'Da verificare', count: props.counts.unverified },
    { id: 'bounced', label: 'Bounced', count: props.counts.bounced },
    { id: 'unsubscribed', label: 'Disiscritti', count: props.counts.unsubscribed },
]);

const tagOptions = computed(() => [
    { id: '', name: 'Tutti i tag' },
    ...props.availableTags.map((t) => ({ id: t, name: t })),
]);

function setTag(value) {
    reload({ tag: value, page: undefined });
}

// Periodo sulla data di creazione (colonna «Creato»): solo date passate.
const range = computed(() => ({ from: props.filters.from, to: props.filters.to }));

function setRange({ from, to }) {
    reload({ from: from || undefined, to: to || undefined, page: undefined });
}

// Filtri attivi → badge sul bottone «Filtri» e chip rimovibili sotto la barra.
const activeFilters = computed(() => {
    const f = props.filters;
    const list = [];
    if (f.filter && f.filter !== 'tutti') {
        list.push({ id: 'status', label: 'Stato', value: TABS.value.find((t) => t.id === f.filter)?.label ?? f.filter, clear: { filter: 'tutti' } });
    }
    if (f.tag) list.push({ id: 'tag', label: 'Tag', value: f.tag, clear: { tag: undefined } });
    if (f.from || f.to) list.push({ id: 'range', label: 'Creati', value: rangeLabel(f.from, f.to, { future: false }), clear: { from: undefined, to: undefined } });
    return list;
});

const hasQuery = computed(() => Boolean(props.filters.search) || activeFilters.value.length > 0);

function removeFilter(chip) {
    reload({ ...chip.clear, page: undefined });
}

function clearAll() {
    search.value = '';
    reload({ search: '', filter: 'tutti', tag: undefined, from: undefined, to: undefined, page: undefined });
}

const deleteTarget = ref(null);
const deleting = ref(false);
const deleteError = ref(null);
const colSpan = computed(() => (props.showAccount ? 7 : 6));
const listKey = computed(() => `${props.filters.filter}-${props.filters.search}-${props.filters.tag}-${props.filters.from}-${props.filters.to}-${props.filters.sort}-${props.filters.dir}-${props.contacts.current_page}`);

function openDelete(c) {
    deleteTarget.value = c;
    deleteError.value = null;
}

function cancelDelete() {
    if (deleting.value) return;
    deleteTarget.value = null;
    deleteError.value = null;
}

function confirmDelete(id) {
    deleting.value = true;
    deleteError.value = null;
    router.delete(route('contacts.destroy', id), {
        preserveScroll: true,
        onSuccess: () => { deleteTarget.value = null; },
        onError: () => { deleteError.value = 'Eliminazione non riuscita. Riprova.'; },
        onFinish: () => { deleting.value = false; },
    });
}
</script>

<template>
    <Head title="Contatti" />

    <AppLayout :current="'contacts'" :user="userName">
        <template #page-header>
            <PageHeader :crumbs="[{ label: 'Contatti', current: true }]" />
        </template>

        <div class="list-toolbar">
            <a :href="route('contacts.create')" class="btn btn-dark">
                <Icon name="plus" :size="17" />Nuovo contatto
            </a>

            <SearchInput v-model="search" placeholder="Cerca email o nome…" @clear="clearSearch" />

            <FilterMenu :count="activeFilters.length">
                <div class="filter-menu__group">
                    <span class="filter-menu__label">Stato</span>
                    <FilterTabs :model-value="filters.filter" :tabs="TABS" @update:model-value="setFilter" />
                </div>
                <div v-if="availableTags.length" class="filter-menu__group">
                    <label class="filter-menu__label" for="ct-tag-filter">Tag</label>
                    <ComboboxSelect id="ct-tag-filter" :model-value="filters.tag ?? ''" :options="tagOptions"
                        :option-label="(o) => o?.name ?? ''" :filter-keys="['name']"
                        placeholder="Cerca tag…" empty-text="Nessun tag trovato"
                        @update:model-value="setTag" />
                </div>
                <div class="filter-menu__group">
                    <span class="filter-menu__label">Creati nel periodo</span>
                    <DateRangePicker :model-value="range" :future="false" @update:model-value="setRange" />
                </div>
            </FilterMenu>
        </div>

        <div v-if="activeFilters.length" class="filter-chips">
            <span v-for="chip in activeFilters" :key="chip.id" class="filter-chip">
                {{ chip.label }}: <b>{{ chip.value }}</b>
                <button type="button" class="filter-chip__remove" :aria-label="`Rimuovi filtro ${chip.label}`" @click="removeFilter(chip)">
                    <Icon name="x" :size="12" />
                </button>
            </span>
            <button type="button" class="list-footer__clear" @click="clearAll">Cancella tutto</button>
        </div>

        <div class="card table-wrap">
            <table class="table table--responsive-cards">
                <colgroup>
                    <col style="width: 18%">
                    <col style="width: 24%">
                    <col style="width: 18%">
                    <col style="width: 12%">
                    <col v-if="showAccount" style="width: 14%">
                    <col style="width: 10%">
                    <col style="width: 90px">
                </colgroup>
                <thead>
                    <tr>
                        <th>Nome</th>
                        <SortableTh label="Email" column="email" :sort="filters.sort" :dir="filters.dir" @sort="handleSort" />
                        <th>Tag</th>
                        <SortableTh label="Stato" column="status" :sort="filters.sort" :dir="filters.dir" @sort="handleSort" />
                        <th v-if="showAccount">Account</th>
                        <SortableTh label="Creato" column="created" :sort="filters.sort" :dir="filters.dir" @sort="handleSort" />
                        <th></th>
                    </tr>
                </thead>
                <Transition name="table-fade" mode="out-in">
                    <tbody v-if="contacts.data.length === 0" :key="`${listKey}-empty`">
                        <tr>
                            <td :colspan="colSpan" class="table-empty">
                                <Icon name="contacts" :size="32" class="table-empty__icon" />
                                <template v-if="hasQuery">
                                    <div class="table-empty__text">
                                        <template v-if="filters.search">Nessun risultato per «{{ filters.search }}»{{ activeFilters.length ? ' con questi filtri' : '' }}</template>
                                        <template v-else>Nessun contatto con questi filtri</template>
                                    </div>
                                    <button type="button" class="list-footer__clear" @click="clearAll">Cancella filtri</button>
                                </template>
                                <div v-else class="table-empty__text">Nessun contatto trovato</div>
                            </td>
                        </tr>
                    </tbody>
                    <tbody v-else :key="`${listKey}-rows`">
                        <tr v-for="c in contacts.data" :key="c.id"
                            class="tr-clickable"
                            @click="router.get(route('contacts.edit', c.id))">
                            <td data-label="Nome">{{ c.name ?? '—' }}</td>
                            <td data-label="Email">{{ c.email }}</td>
                            <td data-label="Tag">
                                <span v-if="c.tags.length === 0" class="text-xs muted">—</span>
                                <span v-for="t in c.tags" :key="t" class="ch-chip" style="width: auto; padding: 0 8px; border-radius: 999px; font-size: 11px; margin-right: 4px">{{ t }}</span>
                            </td>
                            <td data-label="Stato"><StatusPill :status="c.status" /></td>
                            <td v-if="showAccount" data-label="Account">{{ c.owner ?? '—' }}</td>
                            <td data-label="Creato">{{ c.createdAt }}</td>
                            <td data-label="">
                                <div class="row-actions">
                                    <a :href="route('contacts.edit', c.id)" class="icon-btn icon-btn--ghost" title="Modifica" :aria-label="`Modifica ${c.email}`" @click.stop>
                                        <Icon name="pencil" :size="15" />
                                    </a>
                                    <button class="icon-btn icon-btn--ghost icon-btn--danger" title="Elimina" :aria-label="`Elimina ${c.email}`" @click.stop="openDelete(c)">
                                        <Icon name="trash" :size="15" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </Transition>
            </table>

            <div v-if="contacts.data.length > 0" class="list-footer">
                <span class="list-footer__info">
                    {{ contacts.total }} {{ contacts.total === 1 ? 'contatto' : 'contatti' }}{{ hasQuery ? ' trovati' : '' }}
                </span>

                <Pagination :links="contacts.links" />

                <button v-if="hasQuery" class="list-footer__clear" @click="clearAll">
                    Cancella filtro
                </button>
            </div>
        </div>

        <ConfirmModal
            v-if="deleteTarget"
            title="Elimina contatto"
            confirm-label="Elimina"
            pending-label="Eliminazione…"
            danger
            :loading="deleting"
            :error="deleteError"
            @cancel="cancelDelete"
            @confirm="confirmDelete(deleteTarget.id)"
        >
            Sei sicuro di voler eliminare <b>{{ deleteTarget.email }}</b>?<br />
            <span class="modal-note">
                Il contatto viene rimosso dalla lista invii futuri (eliminazione reversibile).
            </span>
        </ConfirmModal>
    </AppLayout>
</template>
