// Borne libre-service : la caméra (ou une douchette USB) lit la carte, la borne demande le verdict
// à NOGYM et l'affiche en grand 4 secondes, avec un son, puis revient à l'attente. L'écran reste
// allumé (Wake Lock). Lecteur : celui du navigateur s'il lit nos codes, sinon ZXing servi par
// l'application (jamais depuis un CDN).

const body = document.body;
const endpoint = body.dataset.ngKiosk;
const timezone = body.dataset.timezone;
const $ = (sel) => document.querySelector(sel);
const idle = $('[data-ng-idle]');
const verdict = $('[data-ng-verdict]');
const video = $('[data-ng-video]');
const COLORS = { ok: ['#1f7a4d', '#fff'], warn: ['#f39000', '#1d1d1b'], no: ['#b3261e', '#fff'] };
const SHOW_MS = 4000;
const SAME_CODE_MS = 6000;

let busy = false;
let last = { code: '', at: 0 };
let hideTimer = null;

// Horloge de la salle.
const clock = $('[data-ng-clock]');
const tickClock = () => {
    clock.textContent = new Intl.DateTimeFormat(document.documentElement.lang || undefined, { hour: '2-digit', minute: '2-digit', timeZone: timezone }).format(new Date());
};
tickClock();
setInterval(tickClock, 10000);

// En ligne / hors ligne.
const netDot = $('[data-ng-net-dot]');
const netLabel = $('[data-ng-net-label]');
const setNet = (on) => {
    netDot.style.background = on ? '#3ecf8e' : '#f39000';
    netLabel.textContent = on ? netLabel.dataset.on : netLabel.dataset.off;
};
window.addEventListener('online', () => setNet(true));
window.addEventListener('offline', () => setNet(false));

// Son : deux notes montantes pour « entrez », une note grave pour « non ».
const beep = (tone) => {
    try {
        const ctx = (beep.ctx ??= new AudioContext());
        const notes = tone === 'ok' ? [880, 1320] : tone === 'warn' ? [660, 520] : [300, 220];
        notes.forEach((f, i) => {
            const o = ctx.createOscillator();
            const g = ctx.createGain();
            o.frequency.value = f;
            g.gain.value = 0.18;
            o.connect(g).connect(ctx.destination);
            const t = ctx.currentTime + i * 0.16;
            o.start(t);
            o.stop(t + 0.14);
        });
    } catch {
        // Pas de son : l'écran suffit.
    }
};

const show = (v) => {
    const [bg, ink] = COLORS[v.tone] ?? COLORS.no;
    verdict.style.background = bg;
    verdict.style.color = ink;
    $('[data-ng-kicker]').textContent = v.kicker ?? '';
    $('[data-ng-title]').textContent = v.title ?? '';
    $('[data-ng-line]').textContent = v.line ?? '';
    const extra = $('[data-ng-extra]');
    extra.textContent = v.extra ?? '';
    extra.hidden = !v.extra;
    const photo = $('[data-ng-photo]');
    $('[data-ng-photo-box]').hidden = !v.photo;
    if (v.photo) photo.src = v.photo;
    idle.hidden = true;
    verdict.hidden = false;
    beep(v.tone);
    clearTimeout(hideTimer);
    hideTimer = setTimeout(() => {
        verdict.hidden = true;
        idle.hidden = false;
        photo.removeAttribute('src');
    }, SHOW_MS);
};

const send = async (code) => {
    const now = Date.now();
    if (busy || !code || (code === last.code && now - last.at < SAME_CODE_MS)) return;
    busy = true;
    last = { code, at: now };
    try {
        const response = await fetch(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': $('meta[name=csrf-token]').content },
            body: JSON.stringify({ code }),
            credentials: 'same-origin',
        });
        // Session expirée (la nuit) ou tablette détachée : la page se recharge.
        if (response.status === 419 || response.status === 401) {
            location.reload();
            return;
        }
        if (!response.ok) throw new Error(String(response.status));
        setNet(true);
        show(await response.json());
    } catch {
        setNet(false);
        show({ tone: 'no', kicker: '', title: body.dataset.offline, line: body.dataset.offlineLine });
    } finally {
        setTimeout(() => (busy = false), 600);
    }
};

// Douchette USB : des touches rapides terminées par Entrée.
let typed = '';
let typedAt = 0;
window.addEventListener('keydown', (e) => {
    const now = Date.now();
    if (now - typedAt > 120) typed = '';
    typedAt = now;
    if (e.key === 'Enter') {
        if (typed.length >= 4) send(typed);
        typed = '';
    } else if (e.key.length === 1) {
        typed += e.key;
    }
});

// Caméra.
const FORMATS = ['qr_code', 'code_128', 'code_39', 'ean_13', 'ean_8', 'upc_a', 'itf', 'codabar'];
async function detector() {
    if ('BarcodeDetector' in window) {
        try {
            const supported = await window.BarcodeDetector.getSupportedFormats();
            const formats = FORMATS.filter((f) => supported.includes(f));
            if (formats.includes('qr_code') && formats.includes('code_128')) return new window.BarcodeDetector({ formats });
        } catch {
            // On passe au lecteur ZXing.
        }
    }
    const [{ BarcodeDetector, prepareZXingModule }, { default: wasmUrl }] = await Promise.all([
        import('barcode-detector/ponyfill'),
        import('zxing-wasm/reader/zxing_reader.wasm?url'),
    ]);
    prepareZXingModule({ overrides: { locateFile: (path, prefix) => (path.endsWith('.wasm') ? wasmUrl : prefix + path) } });

    return new BarcodeDetector({ formats: FORMATS });
}

(async () => {
    try {
        if (!navigator.mediaDevices?.getUserMedia) throw new Error('unsupported');
        // Une borne regarde le client : la caméra de face d'abord.
        const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'user' } }, audio: false });
        video.srcObject = stream;
        await video.play();
        const reader = await detector();
        const tick = async () => {
            if (!verdict.hidden || busy) return setTimeout(tick, 250);
            try {
                const code = (await reader.detect(video)).find((b) => b.rawValue)?.rawValue;
                if (code) await send(code);
            } catch {
                // Image pas encore prête.
            }
            setTimeout(tick, 150);
        };
        tick();
    } catch {
        $('[data-ng-camera-off]').hidden = false;
    }
})();

// L'écran reste allumé.
const keepAwake = async () => {
    try {
        await navigator.wakeLock?.request('screen');
    } catch {
        // Réglez la mise en veille de la tablette sur « jamais ».
    }
};
keepAwake();
document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && keepAwake());
