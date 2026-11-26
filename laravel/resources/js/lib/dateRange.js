// Periodi { from, to } in YYYY-MM-DD (null = nessun limite): preset ed
// etichette condivisi da DateRangePicker e dai chip dei filtri attivi.

const pad = (n) => String(n).padStart(2, '0');

export const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
export const parseDay = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };
const addDays = (d, n) => { const x = new Date(d); x.setDate(x.getDate() + n); return x; };

/**
 * Preset calcolati su oggi. future=false toglie quelli sul futuro.
 * ids (opzionale) sceglie quali mostrare; senza, quelli standard (non optional).
 */
export function rangePresets({ future = true, ids = null } = {}) {
    const today = new Date();
    const y = today.getFullYear();
    const m = today.getMonth();
    return [
        { id: 'today', label: 'Oggi', from: iso(today), to: iso(today) },
        { id: 'last7', label: 'Ultimi 7 giorni', from: iso(addDays(today, -6)), to: iso(today) },
        { id: 'last30', label: 'Ultimi 30 giorni', from: iso(addDays(today, -29)), to: iso(today) },
        { id: 'last90', label: 'Ultimi 90 giorni', from: iso(addDays(today, -89)), to: iso(today), optional: true },
        { id: 'month', label: 'Questo mese', from: iso(new Date(y, m, 1)), to: iso(new Date(y, m + 1, 0)) },
        { id: 'prevMonth', label: 'Mese scorso', from: iso(new Date(y, m - 1, 1)), to: iso(new Date(y, m, 0)) },
        { id: 'year', label: "Quest'anno", from: iso(new Date(y, 0, 1)), to: iso(new Date(y, 11, 31)) },
        { id: 'next7', label: 'Prossimi 7 giorni', from: iso(today), to: iso(addDays(today, 6)), future: true },
    ]
        .filter((p) => (ids ? ids.includes(p.id) : !p.optional))
        .filter((p) => future || !p.future);
}

const fmtDay = new Intl.DateTimeFormat('it-IT', { day: 'numeric', month: 'short' });
export const fmtDayYear = new Intl.DateTimeFormat('it-IT', { day: 'numeric', month: 'short', year: 'numeric' });

/** "3 nov – 18 nov 2026", "Dal 3 nov 2026", "Fino al …", '' se vuoto. */
export function formatRange(a, b) {
    if (a && b) {
        const da = parseDay(a);
        const db = parseDay(b);
        if (a === b) return fmtDayYear.format(da);
        const sameYear = da.getFullYear() === db.getFullYear();
        return `${(sameYear ? fmtDay : fmtDayYear).format(da)} – ${fmtDayYear.format(db)}`;
    }
    if (a) return `Dal ${fmtDayYear.format(parseDay(a))}`;
    if (b) return `Fino al ${fmtDayYear.format(parseDay(b))}`;
    return '';
}

/** Etichetta di un periodo: nome del preset (anche optional) se coincide, altrimenti le date. */
export function rangeLabel(from, to) {
    const all = rangePresets({ ids: ['today', 'last7', 'last30', 'last90', 'month', 'prevMonth', 'year', 'next7'] });
    const preset = all.find((p) => p.from === from && p.to === to);
    return preset?.label ?? formatRange(from, to);
}
