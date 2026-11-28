// Transizione di pagina con distortion-waves (MIT © Jakub Antalik), solo core
// vanilla (WaveController, WebGL2).
//
//   1. startPageWave(): fotografa lo schermo (ogni parte del layout da sola,
//      vedi PARTS) e posa la foto sopra tutto in un livello fisso su <body>
//      (sopravvive al cambio pagina di Inertia): "fermo immagine" della pagina.
//   2. Inertia cambia pagina sotto la foto.
//   3. reveal(): fotografa la pagina nuova; l'onda sale dal pulsante premuto e
//      trasforma la vecchia foto nella nuova; a fine onda il livello sparisce e
//      resta la pagina vera (identica alla foto).
//   cancel(): niente onda (es. errori di validazione), la foto sfuma via.
//
// Senza WebGL2 / con reduced motion la libreria fa un crossfade da sola.

// Più rapida dei default della libreria (~3,6 s → ~1,3 s).
const FAST = { anticipation: 0.3, travel: 1.1, rimFade: 1.0, hairlineFade: 0.8, particleLife: 1.0 };
const SAFETY_MS = 8000; // il livello non resta mai appeso oltre questo
const FADE_MS = 200;

// Parti del layout fotografate una per una e ricomposte nella loro posizione a
// schermo, in ordine di disegno (sotto → sopra). Una foto unica di `.app` non
// basta: sidebar/topbar sticky e tabbar fixed finirebbero fuori posto e <main>
// scorre al suo interno. Se si aggiunge una barra fissa al layout, va messa qui.
const PARTS = ['main', '.page-header-slot', '.scope-ctx', '.topbar', '.sidebar', '.tabbar'];

let modPromise = null;

/** Scarica la libreria in anticipo (es. quando si arriva al passo Pubblica). */
export function preloadPageWave() {
    modPromise ??= import('distortion-waves').catch(() => null);
    return modPromise;
}

function visibleRect(el) {
    const r = el.getBoundingClientRect();
    const top = Math.max(r.top, 0);
    const left = Math.max(r.left, 0);
    return {
        top,
        left,
        width: Math.max(0, Math.min(r.right, window.innerWidth) - left),
        height: Math.max(0, Math.min(r.bottom, window.innerHeight) - top),
        offTop: top - r.top, // parte di <main> sopra lo schermo (mobile: scrolla la finestra)
        offLeft: left - r.left,
    };
}

function solidBackground(el) {
    for (let n = el; n; n = n.parentElement) {
        const bg = getComputedStyle(n).backgroundColor;
        if (bg && !/^(transparent|rgba\(.*,\s*0\))$/.test(bg)) return bg;
    }
    return getComputedStyle(document.body).backgroundColor || '#fff';
}

// Foto dell'area di `area` che sta dentro `clip` (stessa posizione a schermo).
async function picture(mod, area, clip, scale) {
    const r = area.getBoundingClientRect();
    const offTop = clip.top - r.top;
    const offLeft = clip.left - r.left;
    const shot = await mod.snapshot(area, {
        width: clip.width,
        height: clip.height,
        scale,
        background: solidBackground(area),
        force: (el) => {
            // Tailwind 4 resetta `* { border: 0 solid }`: la foto copierebbe lo
            // stile "solid" senza lo spessore 0 → un riquadro scuro attorno a
            // ogni elemento. Forziamo gli spessori calcolati.
            const c = getComputedStyle(el);
            const f = {
                'border-top-width': c.borderTopWidth,
                'border-right-width': c.borderRightWidth,
                'border-bottom-width': c.borderBottomWidth,
                'border-left-width': c.borderLeftWidth,
            };
            if (el === area) {
                // Radice sempre "in flusso" (anche se sticky/fixed come topbar e
                // tabbar), spostata se esce dallo schermo (mobile: scrolla la
                // finestra). Lo scroll interno di <main> la foto lo rispetta già.
                Object.assign(f, {
                    overflow: 'hidden', 'border-radius': '0', position: 'relative',
                    top: `${-offTop}px`, left: `${-offLeft}px`, right: 'auto', bottom: 'auto',
                });
            }
            return f;
        },
    });
    return shot.canvas;
}

// Foto dello schermo intero: fondo dell'app + ogni parte visibile al suo posto.
async function screenPicture(mod, scale) {
    const w = window.innerWidth;
    const h = window.innerHeight;
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(w * scale);
    canvas.height = Math.round(h * scale);
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = solidBackground(document.querySelector('.app') ?? document.body);
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    const parts = PARTS.flatMap((sel) => [...document.querySelectorAll(sel)])
        .filter((el) => {
            // Su mobile la sidebar chiusa occupa lo schermo ma è trasparente.
            const c = getComputedStyle(el);
            return c.display !== 'none' && c.visibility !== 'hidden' && Number(c.opacity) > 0;
        })
        .map((el) => ({ el, clip: visibleRect(el) }))
        .filter(({ clip }) => clip.width >= 1 && clip.height >= 1);
    if (!parts.length) throw new Error('nessuna parte visibile');

    // In parallelo; una parte che non si riesce a fotografare resta "fondo".
    const shots = await Promise.all(parts.map(({ el, clip }) => picture(mod, el, clip, scale).catch(() => null)));
    if (shots.every((s) => !s)) throw new Error('foto non riuscita');
    shots.forEach((shot, i) => {
        if (!shot) return;
        const { clip } = parts[i];
        ctx.drawImage(shot, Math.round(clip.left * scale), Math.round(clip.top * scale));
    });
    return canvas;
}

/**
 * @param {HTMLElement|null} sourceEl  il pulsante premuto (punto di partenza dell'onda)
 * @returns {Promise<{ reveal: () => Promise<void>, cancel: () => void } | null>}
 *          null se la libreria non c'è o l'area non è visibile: si salva e basta.
 */
export async function startPageWave(sourceEl) {
    const mod = await preloadPageWave();
    if (!mod) return null;
    const scale = Math.min(2, window.devicePixelRatio || 1);

    let before;
    try {
        before = await screenPicture(mod, scale);
    } catch {
        return null;
    }

    const src = sourceEl?.getBoundingClientRect();
    const source = src ? { x: src.left, y: src.top, w: src.width, h: src.height } : undefined;

    // Livello fisso a tutto schermo con la foto: copre la pagina mentre Inertia la cambia sotto.
    const root = document.createElement('div');
    root.className = 'page-wave';
    root.setAttribute('aria-hidden', 'true');
    const content = document.createElement('div');
    content.className = 'page-wave-layer';
    before.className = 'page-wave-picture';
    content.appendChild(before);
    root.appendChild(content);
    document.body.appendChild(root);

    let controller = null;
    let removed = false;
    let finished;
    const done = new Promise((resolve) => { finished = resolve; });
    const remove = () => {
        if (removed) return;
        removed = true;
        clearTimeout(safety);
        controller?.destroy();
        root.remove();
        finished();
    };
    const fadeOut = () => {
        if (removed) return;
        root.classList.add('is-leaving');
        setTimeout(remove, FADE_MS);
    };
    const safety = setTimeout(remove, SAFETY_MS);

    return {
        async reveal() {
            if (removed) return done;
            try {
                const after = await screenPicture(mod, scale);
                if (removed) return done;

                const revealed = document.createElement('div');
                revealed.className = 'page-wave-layer';
                root.appendChild(revealed);

                const options = {
                    type: 'vertical',
                    palette: getComputedStyle(document.documentElement).getPropertyValue('--sky').trim() || '#38bdf8',
                    waveStyle: FAST,
                    source,
                    prewarm: false,
                    live: false,
                    revealed: false,
                    capture: (req) => (req.slot === 'content' ? before : after),
                    onFinish: (isRevealed) => { if (isRevealed) remove(); },
                };
                controller = new mod.WaveController(root, content, revealed);
                controller.update(options);
                await controller.prepare();
                if (removed) return done;
                controller.update({ ...options, revealed: true });
            } catch {
                fadeOut();
            }
            return done;
        },
        cancel: fadeOut,
    };
}
