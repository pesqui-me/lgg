// Le poste d'accueil sans internet. Il garde la liste du jour (rafraîchie toutes les 15 minutes) ;
// quand le réseau coupe, il répond au scan avec elle et met chaque passage en attente. Au retour
// du réseau, tout part seul, à son heure. La page doit rester ouverte : on ne recharge pas hors ligne.
const LIST = 'ng-desk-list';
const QUEUE = 'ng-desk-queue';
const REFRESH_MS = 15 * 60 * 1000;

let cfg = null;
let off = false;
let since = null;
let syncing = false;
let lastRefresh = 0;
let summary = null;

const read = (key, fallback) => {
    try {
        return JSON.parse(localStorage.getItem(key)) ?? fallback;
    } catch {
        return fallback;
    }
};
const write = (key, value) => {
    try {
        localStorage.setItem(key, JSON.stringify(value));
    } catch {
        // Stockage plein ou refusé : le poste continue, sans garder.
    }
};
const list = () => {
    const l = read(LIST, null);
    return l && cfg && l.branch === cfg.branch ? l : null;
};
const queue = () => read(QUEUE, []).filter((p) => cfg && p.branch === cfg.branch);

function emit() {
    const l = list();
    window.dispatchEvent(new CustomEvent('ng-desk-net', {
        detail: { off, since, pending: queue().length, listAt: l ? Date.parse(l.at) : null, rows: queue().slice(-8).reverse(), summary },
    }));
}

async function timed(url, options = {}, ms = 5000) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), ms);
    try {
        return await fetch(url, { credentials: 'same-origin', cache: 'no-store', ...options, signal: controller.signal });
    } finally {
        clearTimeout(timer);
    }
}

async function refresh() {
    if (off) return;
    try {
        const response = await timed(cfg.list, { headers: { Accept: 'application/json' } }, 30000);
        if (response.ok) {
            write(LIST, await response.json());
            lastRefresh = Date.now();
            emit();
        }
    } catch {
        // Le battement dira si le réseau est coupé.
    }
}

function goOffline() {
    if (off) return;
    off = true;
    since = Date.now();
    summary = null;
    emit();
}

async function flush() {
    const pending = queue();
    if (pending.length === 0 || syncing) return;
    syncing = true;
    try {
        const response = await timed(cfg.sync, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf || '' },
            body: JSON.stringify({ passages: pending.map(({ id, code, at, local, verdict }) => ({ id, code, at, local, verdict: verdict || null })) }),
        }, 30000);
        if (! response.ok) return;
        const data = await response.json();
        const results = data.results || {};
        write(QUEUE, read(QUEUE, []).filter((p) => ! (p.id in results)));
        summary = {
            at: Date.now(),
            sent: data.sent || 0,
            counted: data.counted || 0,
            check: data.check || 0,
            rows: pending.slice(-8).reverse().map((p) => ({ ...p, state: results[p.id]?.state || 'ok', line: results[p.id]?.line || p.line })),
        };
        // Les blocs de l'accueil (En salle, Entrées du jour) se redessinent avec ce qui est parti.
        window.Livewire?.dispatch('entry-changed');
    } catch {
        // Réessayé au prochain battement.
    } finally {
        syncing = false;
    }
}

async function beat() {
    let up = false;
    try {
        const response = await timed('/up', {}, 4000);
        up = response.status < 500;
    } catch {
        up = false;
    }
    if (! up) {
        goOffline();
    } else {
        if (off) {
            off = false;
            emit();
        }
        await flush();
        if (Date.now() - lastRefresh > REFRESH_MS) await refresh();
        emit();
    }
    setTimeout(beat, off ? 8000 : 20000);
}

async function sha16(text) {
    if (! window.crypto?.subtle) return null;
    const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
    return [...new Uint8Array(digest)].map((b) => b.toString(16).padStart(2, '0')).join('').slice(0, 16);
}

const uid = () => (window.crypto?.randomUUID ? crypto.randomUUID() : `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`);
const hhmm = (ms) => new Date(ms).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', timeZone: cfg?.tz || undefined });

function add(passage) {
    write(QUEUE, [...read(QUEUE, []), { id: uid(), branch: cfg.branch, at: Date.now(), ...passage }]);
    emit();
}

/** Un scan hors ligne : le verdict de la liste du jour, et le passage mis en attente. */
async function pass(raw, t) {
    const code = String(raw || '').trim();
    const upper = code.toUpperCase();
    const l = list();
    const rows = l?.rows || [];
    let row = rows.find((r) => r[0].includes(upper) || r[0].includes(upper.replace(/[\s-]+/g, '')));
    const link = code.match(/\/carte\/([a-z2-9]{26})/i);
    if (! row && link) {
        const hash = await sha16(link[1].toLowerCase());
        row = hash === null ? undefined : rows.find((r) => r[1] === hash);
    }
    if (! row) {
        add({ code, local: 'unknown', name: code, line: t.unknown });
        return { result: 'unknown', tone: 'no', name: code, line: t.unknown, state: t.wait };
    }

    const [codes, , name, , tone, verdict, line, enteredAt] = row;
    const key = codes[0];
    const now = Date.now();
    const mine = queue().filter((p) => p.key === key && (p.local === 'in' || p.local === 'out')).pop();
    const inAt = mine ? (mine.local === 'in' ? mine.at : null) : (enteredAt || null);
    if (inAt !== null) {
        const minutes = (now - inAt) / 60000;
        if (minutes < (l.repeat || 15)) {
            return { result: 'allowed', tone: 'ok', name, line: t.repeat.replace(':time', hhmm(inAt)), state: t.wait };
        }
        if (l.exit && minutes < (l.stay || 120)) {
            add({ code, key, local: 'out', name, line: t.out });
            return { result: 'exited', tone: 'ok', name, line: t.out, state: t.wait };
        }
    }
    if (tone === 'ok') {
        add({ code, key, local: 'in', name, line });
        return { result: 'allowed', tone: 'ok', name, line, state: t.wait };
    }
    add({ code, key, local: 'refused', verdict, name, line });
    return { result: 'refused', tone, name, line, state: t.wait };
}

window.ngDesk = {
    start(config) {
        if (cfg) {
            emit();
            return;
        }
        cfg = config;
        window.addEventListener('offline', goOffline);
        window.addEventListener('online', () => setTimeout(beat, 500));
        refresh().then(emit);
        setTimeout(beat, 20000);
    },
    active: () => cfg !== null,
    offline: () => off,
    failed: goOffline,
    pass,
    /** Une réponse du serveur qui tarde : au-delà, le poste passe hors ligne. */
    race(promise, ms = 6000) {
        return Promise.race([promise, new Promise((_, reject) => setTimeout(() => reject(new Error('timeout')), ms))]);
    },
    dismiss() {
        summary = null;
        emit();
    },
};
