<script setup>
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import { Calendar, months } from 'vanilla-calendar-pro';
import 'vanilla-calendar-pro/styles/layout.css';
import 'vanilla-calendar-pro/styles/months.css';
import 'vanilla-calendar-pro/styles/themes/light.css';
import Icon from '@/Components/Icon.vue';

// Selettore di periodo (preset + intervallo libero) su Vanilla Calendar Pro.
// v-model: { from, to } in YYYY-MM-DD (null = nessun limite). Emette solo a
// periodo completo: preset, secondo click sul calendario o "Applica".
// Colori: variabili --vc-* del tema "light" rimappate sui token di app.css
// (in fondo al file), quindi segue anche il tema scuro.
const props = defineProps({
    modelValue: { type: Object, default: () => ({ from: null, to: null }) },
    placeholder: { type: String, default: 'Tutte le date' },
    // false = niente preset sul futuro (liste di sole date passate, es. Notifiche).
    future: { type: Boolean, default: true },
});

const emit = defineEmits(['update:modelValue']);

const pad = (n) => String(n).padStart(2, '0');
const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const addDays = (d, n) => { const x = new Date(d); x.setDate(x.getDate() + n); return x; };
const parse = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };

function presets() {
    const today = new Date();
    const y = today.getFullYear();
    const m = today.getMonth();
    return [
        { id: 'today', label: 'Oggi', from: iso(today), to: iso(today) },
        { id: 'last7', label: 'Ultimi 7 giorni', from: iso(addDays(today, -6)), to: iso(today) },
        { id: 'last30', label: 'Ultimi 30 giorni', from: iso(addDays(today, -29)), to: iso(today) },
        { id: 'month', label: 'Questo mese', from: iso(new Date(y, m, 1)), to: iso(new Date(y, m + 1, 0)) },
        { id: 'prevMonth', label: 'Mese scorso', from: iso(new Date(y, m - 1, 1)), to: iso(new Date(y, m, 0)) },
        { id: 'year', label: "Quest'anno", from: iso(new Date(y, 0, 1)), to: iso(new Date(y, 11, 31)) },
        { id: 'next7', label: 'Prossimi 7 giorni', from: iso(today), to: iso(addDays(today, 6)), future: true },
    ].filter((p) => props.future || !p.future);
}

const from = computed(() => props.modelValue?.from || null);
const to = computed(() => props.modelValue?.to || null);
const hasValue = computed(() => Boolean(from.value || to.value));

const activePreset = computed(() => presets().find((p) => p.from === from.value && p.to === to.value) ?? null);

const fmtDay = new Intl.DateTimeFormat('it-IT', { day: 'numeric', month: 'short' });
const fmtDayYear = new Intl.DateTimeFormat('it-IT', { day: 'numeric', month: 'short', year: 'numeric' });

function formatRange(a, b) {
    if (a && b) {
        const da = parse(a);
        const db = parse(b);
        if (a === b) return fmtDayYear.format(da);
        const sameYear = da.getFullYear() === db.getFullYear();
        return `${(sameYear ? fmtDay : fmtDayYear).format(da)} – ${fmtDayYear.format(db)}`;
    }
    if (a) return `Dal ${fmtDayYear.format(parse(a))}`;
    if (b) return `Fino al ${fmtDayYear.format(parse(b))}`;
    return '';
}

const label = computed(() => activePreset.value?.label ?? (hasValue.value ? formatRange(from.value, to.value) : props.placeholder));

// --- Popover + calendario -------------------------------------------------
const open = ref(false);
const root = ref(null);
const calEl = ref(null);
const pending = ref([]); // date cliccate nel calendario, non ancora applicate
let calendar = null;

const pendingLabel = computed(() => {
    if (pending.value.length === 0) return 'Scegli il giorno di inizio';
    const [a, b] = pending.value;
    return b ? formatRange(a, b) : `Dal ${fmtDayYear.format(parse(a))} – scegli la fine`;
});

function edges(dates) {
    if (!dates?.length) return [];
    const sorted = [...dates].sort();
    return sorted.length === 1 ? [sorted[0]] : [sorted[0], sorted[sorted.length - 1]];
}

function mountCalendar() {
    const selected = from.value && to.value ? [from.value, to.value] : [];
    pending.value = edges(selected);
    const anchor = parse(from.value || to.value || iso(new Date()));
    const narrow = window.matchMedia('(max-width: 768px)').matches;

    calendar = new Calendar(calEl.value, {
        extensions: [months], // richiesta dall'opzione type (vista mesi/anni)
        type: narrow ? 'default' : 'multiple',
        displayMonthsCount: narrow ? 1 : 2,
        monthsToSwitch: 1,
        selectionDatesMode: 'multiple-ranged',
        enableEdgeDatesOnly: true,
        selectedDates: selected.length ? [`${selected[0]}:${selected[1]}`] : [],
        selectedMonth: anchor.getMonth(),
        selectedYear: anchor.getFullYear(),
        locale: 'it-IT',
        firstWeekday: 1,
        selectedWeekends: [],
        selectedTheme: 'light',
        onClickDate(self) {
            pending.value = edges(self.context.selectedDates);
            if (pending.value.length === 2) apply(pending.value[0], pending.value[1]);
        },
    });
    calendar.init();
}

function destroyCalendar() {
    calendar?.destroy();
    calendar = null;
}

async function toggle() {
    if (open.value) return close();
    open.value = true;
    // Listener prima del calendario: se il montaggio fallisce, clic fuori ed Esc chiudono comunque.
    document.addEventListener('mousedown', onOutside);
    document.addEventListener('keydown', onKey);
    await nextTick();
    mountCalendar();
}

function close() {
    open.value = false;
    destroyCalendar();
    document.removeEventListener('mousedown', onOutside);
    document.removeEventListener('keydown', onKey);
}

function onOutside(e) {
    if (root.value && !root.value.contains(e.target)) close();
}

function onKey(e) {
    if (e.key === 'Escape') close();
}

function apply(a, b) {
    emit('update:modelValue', { from: a, to: b ?? a });
    close();
}

function applyPending() {
    if (pending.value.length) apply(pending.value[0], pending.value[1]);
}

function clear() {
    emit('update:modelValue', { from: null, to: null });
    close();
}

onBeforeUnmount(close);
</script>

<template>
    <div ref="root" class="date-range" :class="{ 'date-range--active': hasValue }">
        <button type="button" class="date-range__trigger" :aria-expanded="open" aria-haspopup="dialog"
            :aria-label="`Periodo di pubblicazione: ${label}`" @click="toggle">
            <Icon name="calendar" :size="16" />
            <span class="date-range__label">{{ label }}</span>
        </button>
        <button v-if="hasValue" type="button" class="search-box__clear date-range__clear" aria-label="Rimuovi periodo" @click="clear">
            <Icon name="x" :size="14" />
        </button>

        <div v-if="open" class="date-range__panel" role="dialog" aria-label="Scegli il periodo">
            <div class="date-range__presets">
                <button v-for="p in presets()" :key="p.id" type="button" class="date-range__preset"
                    :class="{ 'date-range__preset--active': activePreset?.id === p.id }" @click="apply(p.from, p.to)">
                    {{ p.label }}
                </button>
                <button type="button" class="date-range__preset" :class="{ 'date-range__preset--active': !hasValue }" @click="clear">
                    Tutte le date
                </button>
            </div>
            <div class="date-range__body">
                <div ref="calEl" class="date-range__calendar"></div>
                <div class="date-range__footer">
                    <span class="date-range__hint">{{ pendingLabel }}</span>
                    <button type="button" class="btn btn-secondary btn-sm" @click="close">Annulla</button>
                    <button type="button" class="btn btn-primary btn-sm" :disabled="pending.length === 0" @click="applyPending">Applica</button>
                </div>
            </div>
        </div>
    </div>
</template>

<style>
.date-range{ position: relative; display: flex; align-items: center; gap: 8px; padding: 8px 12px; background: var(--bg-surface); border: 1px solid var(--g200); border-radius: var(--radius); color: var(--g400); }
.date-range__trigger{ display: flex; align-items: center; gap: 8px; padding: 0; border: none; background: none; font-family: var(--font-ui); font-size: 13.5px; color: var(--g600); cursor: pointer; white-space: nowrap; }
.date-range--active{ border-color: var(--sky-200); }
.date-range--active .date-range__trigger{ color: var(--sky-strong); font-weight: 600; }
.date-range__panel{ position: absolute; top: calc(100% + 6px); right: -1px; /* -1px: allineato al bordo esterno del bottone */ z-index: 40; display: flex; width: max-content; background: var(--bg-surface); border: 1px solid var(--g200); border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); }
.date-range__presets{ display: flex; flex-direction: column; gap: 2px; min-width: 160px; padding: 10px; border-right: 1px solid var(--g100); }
.date-range__preset{ padding: 7px 10px; border: none; border-radius: var(--radius); background: transparent; font-family: inherit; font-size: 13px; text-align: left; color: var(--g600); cursor: pointer; white-space: nowrap; }
.date-range__preset:hover{ background: var(--g50); }
.date-range__preset--active{ background: var(--sky-50); color: var(--sky-strong); font-weight: 600; }
.date-range__body{ display: flex; flex-direction: column; }
.date-range__footer{ display: flex; align-items: center; gap: 8px; padding: 10px 14px; border-top: 1px solid var(--g100); }
.date-range__hint{ margin-right: auto; font-size: 12.5px; color: var(--g500); }

/* Vanilla Calendar Pro: tema "light" rimappato sui token (light + dark). */
.date-range [data-vc=calendar]{
    --vc-bg: var(--bg-surface);
    --vc-color: var(--fg1);
    --vc-header-color: var(--fg1);
    --vc-title-color: var(--fg1);
    --vc-title-color-hover: var(--sky-strong);
    --vc-title-color-disabled: var(--g300);
    --vc-week-day-color: var(--g500);
    --vc-week-day-color-hover: var(--g700);
    --vc-date-bg: var(--bg-surface);
    --vc-date-color: var(--fg1);
    --vc-date-bg-hover: var(--g100);
    --vc-date-today-bg: transparent;
    --vc-date-today-color: var(--sky-strong);
    --vc-date-today-outside-color: var(--g400);
    --vc-date-outside-color: var(--g400);
    --vc-date-disabled-color: var(--g300);
    --vc-date-hover-bg: var(--sky-50);
    --vc-date-hover-edge-bg: var(--sky-200);
    --vc-date-selected-bg: var(--sky-strong);
    --vc-date-selected-color: #fff;
    --vc-date-selected-outside-bg: var(--g200);
    --vc-date-selected-outside-color: var(--g600);
    --vc-date-range-middle-bg: var(--sky-100);
    --vc-date-range-middle-color: var(--sky-strong);
    --vc-date-range-middle-outside-bg: var(--g100);
    --vc-date-range-middle-outside-color: var(--g500);
    --vc-date-range-tooltip-bg: var(--bg-surface);
    --vc-date-range-tooltip-color: var(--g600);
    --vc-months-years-bg: var(--bg-surface);
    --vc-months-years-color: var(--g600);
    --vc-months-years-bg-hover: var(--g100);
    --vc-months-years-bg-selected: var(--sky-strong);
    --vc-months-years-color-selected: #fff;
    --vc-months-years-color-disabled: var(--g300);
    --vc-focus-outline-color: var(--sky);
    box-shadow: none;
    font-family: var(--font-ui);
}
.date-range [data-vc=calendar] .vc-date[data-vc-date-today] .vc-date__btn{ font-weight: 700; }
/* Freccia: SVG del tema ha fill fisso → la usiamo come maschera colorata da token. */
.date-range [data-vc=calendar] .vc-arrow:before{
    background-image: none;
    background-color: var(--g500);
    -webkit-mask: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'><path d='M12 16c-.3 0-.5-.1-.7-.3l-6-6c-.4-.4-.4-1 0-1.4s1-.4 1.4 0l5.3 5.3 5.3-5.3c.4-.4 1-.4 1.4 0s.4 1 0 1.4l-6 6c-.2.2-.4.3-.7.3'/></svg>") center / contain no-repeat;
            mask: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'><path d='M12 16c-.3 0-.5-.1-.7-.3l-6-6c-.4-.4-.4-1 0-1.4s1-.4 1.4 0l5.3 5.3 5.3-5.3c.4-.4 1-.4 1.4 0s.4 1 0 1.4l-6 6c-.2.2-.4.3-.7.3'/></svg>") center / contain no-repeat;
}

@media (max-width: 768px){
    /* Tendina sotto il bottone (a tutta larghezza su mobile). Niente fixed: un
       antenato con transform lo staccherebbe dal bottone. */
    .date-range__panel{ left: -1px; right: -1px; width: auto; flex-direction: column; }
    .date-range__presets{ flex-direction: row; flex-wrap: nowrap; gap: 6px; padding: 8px; overflow-x: auto; scrollbar-width: none; border-right: none; border-bottom: 1px solid var(--g100); }
    .date-range__presets::-webkit-scrollbar{ display: none; }
    .date-range__preset{ flex: 0 0 auto; padding: 5px 9px; font-size: 12.5px; border: 1px solid var(--g200); }
    .date-range__footer{ padding: 8px 10px; }
    .date-range__hint{ display: none; }
    .date-range__footer .btn{ flex: 1; }

    /* Calendario compatto */
    .date-range [data-vc=calendar]{ min-width: 0; padding: 8px 10px; }
    .date-range [data-vc=header]{ margin-bottom: .25rem; }
    .date-range [data-vc=month], .date-range [data-vc=year]{ font-size: 14px; line-height: 1.25rem; padding: 2px; }
    .date-range [data-vc=column]{ min-width: 0; }
    .date-range [data-vc=week]{ margin-bottom: 2px; }
    .date-range [data-vc-week-day], .date-range [data-vc-week-day-btn]{ min-height: 1.25rem; font-size: 11px; }
    .date-range [data-vc-date]{ padding-top: 1px; padding-bottom: 1px; }
    .date-range [data-vc-date-btn]{ min-height: 1.75rem; font-size: 12px; }
}
</style>
