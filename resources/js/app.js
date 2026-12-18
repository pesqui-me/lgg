import './photo';
import './selfie';
import './document';
import './import';
import './offer';
import './desk-offline';
import { qrInto } from './qr';

// QR codes affichés par les pages (pré-inscription, affiche) : dessinés à la demande.
window.ngQrInto = (target, text) => qrInto(target, text).catch(() => target.replaceChildren());

// Dernière action de la personne (clic, touche, défilement) : sert au verrouillage
// automatique du poste d'accueil partagé. Les rafraîchissements automatiques n'en sont pas.
let lastInput = Date.now();
for (const type of ['pointerdown', 'keydown', 'wheel', 'touchstart']) {
    window.addEventListener(type, () => { lastInput = Date.now(); }, { passive: true, capture: true });
}
window.ngIdleSeconds = () => Math.floor((Date.now() - lastInput) / 1000);

// Chaque requête Livewire dit au serveur depuis combien de secondes la personne n'a rien fait.
const sendIdle = () => window.Livewire.hook('request', ({ options }) => {
    options.headers = { ...(options.headers || {}), 'X-Ng-Idle': String(window.ngIdleSeconds()) };
});
if (window.Livewire) {
    sendIdle();
} else {
    document.addEventListener('livewire:init', sendIdle);
}

// Touche de commande affichée dans les raccourcis : ⌘ sur Mac, iPhone et iPad, Ctrl ailleurs.
const isApple = /Mac|iPhone|iPad|iPod/.test(navigator.userAgentData?.platform || navigator.platform || navigator.userAgent);
window.ngModKey = () => (isApple ? '⌘' : 'Ctrl');

// Douchette : elle « tape » le code très vite puis Entrée. On reconnaît ce rythme sur tous les
// écrans ; le code part à la fiche de scan et ne reste pas dans le champ où il est tombé.
// Un champ marqué data-scan-field garde ce qu'on y scanne.
const SCAN_GAP_MS = 45;
const SCAN_MIN = 4;
let scanBuffer = '';
let scanLast = 0;
let scanTarget = null;
let scanValue = null;
window.addEventListener('keydown', (e) => {
    if (e.ctrlKey || e.metaKey || e.altKey || e.isComposing) return;
    const now = performance.now();
    if (now - scanLast > SCAN_GAP_MS) {
        scanBuffer = '';
        scanTarget = null;
    }
    scanLast = now;
    const target = e.target instanceof Element ? e.target : null;
    if (target && target.closest('[data-scan-field]')) {
        scanBuffer = '';
        return;
    }
    if (e.key === 'Enter') {
        if (scanBuffer.length >= SCAN_MIN) {
            e.preventDefault();
            e.stopImmediatePropagation();
            if (scanTarget && scanValue !== null && 'value' in scanTarget && scanTarget.value !== scanValue) {
                scanTarget.value = scanValue;
                scanTarget.dispatchEvent(new Event('input', { bubbles: true }));
            }
            window.dispatchEvent(new CustomEvent('ng-scan', { detail: { code: scanBuffer } }));
        }
        scanBuffer = '';
        scanTarget = null;
        return;
    }
    if (e.key.length === 1) {
        if (scanBuffer === '') {
            scanTarget = target;
            scanValue = target && typeof target.value === 'string' ? target.value : null;
        }
        scanBuffer += e.key;
    }
}, true);

// Son du verdict (et vibration sur téléphone) : deux notes claires si l'accès est autorisé,
// deux notes graves sinon. Généré à la volée, sans fichier son.
let audio = null;
window.ngBeep = (result) => {
    try {
        // Une sortie notée sonne comme une entrée : rien à faire pour l'accueil.
        const ok = result === 'allowed' || result === 'exited';
        navigator.vibrate?.(ok ? 60 : [90, 60, 90]);
        audio ??= new (window.AudioContext || window.webkitAudioContext)();
        if (audio.state === 'suspended') audio.resume();
        const notes = ok ? [[880, 0, 0.09], [1320, 0.1, 0.16]] : [[220, 0, 0.16], [165, 0.2, 0.3]];
        for (const [frequency, start, length] of notes) {
            const oscillator = audio.createOscillator();
            const gain = audio.createGain();
            oscillator.type = ok ? 'sine' : 'square';
            oscillator.frequency.value = frequency;
            const t = audio.currentTime + start;
            gain.gain.setValueAtTime(0.0001, t);
            gain.gain.exponentialRampToValueAtTime(ok ? 0.25 : 0.1, t + 0.01);
            gain.gain.exponentialRampToValueAtTime(0.0001, t + length);
            oscillator.connect(gain).connect(audio.destination);
            oscillator.start(t);
            oscillator.stop(t + length + 0.02);
        }
    } catch {
        // Pas de son possible : la fiche suffit.
    }
};

// Caméra : le lecteur du navigateur quand il sait lire nos codes (Chrome Android), sinon le
// lecteur ZXing chargé à la demande et servi par l'application (jamais depuis un CDN).
const SCAN_FORMATS = ['qr_code', 'code_128', 'code_39', 'ean_13', 'ean_8', 'upc_a', 'itf', 'codabar'];
async function barcodeDetector() {
    if ('BarcodeDetector' in window) {
        try {
            const supported = await window.BarcodeDetector.getSupportedFormats();
            const formats = SCAN_FORMATS.filter((f) => supported.includes(f));
            if (formats.includes('qr_code') && formats.includes('code_128')) {
                return new window.BarcodeDetector({ formats });
            }
        } catch {
            // On passe au lecteur ZXing.
        }
    }
    const [{ BarcodeDetector, prepareZXingModule }, { default: wasmUrl }] = await Promise.all([
        import('barcode-detector/ponyfill'),
        import('zxing-wasm/reader/zxing_reader.wasm?url'),
    ]);
    prepareZXingModule({
        overrides: { locateFile: (path, prefix) => (path.endsWith('.wasm') ? wasmUrl : prefix + path) },
    });

    return new BarcodeDetector({ formats: SCAN_FORMATS });
}

window.ngCameraScan = async (video, onCode) => {
    if (!navigator.mediaDevices?.getUserMedia) throw new Error('unsupported');
    const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
    let stopped = false;
    const stop = () => {
        stopped = true;
        stream.getTracks().forEach((track) => track.stop());
        video.srcObject = null;
    };
    try {
        video.srcObject = stream;
        await video.play();
        const detector = await barcodeDetector();
        const tick = async () => {
            if (stopped) return;
            try {
                const code = (await detector.detect(video)).find((b) => b.rawValue)?.rawValue;
                if (code && !stopped) {
                    stop();
                    onCode(code);
                    return;
                }
            } catch {
                // Image pas encore prête : on réessaie.
            }
            setTimeout(tick, 120);
        };
        tick();
    } catch (e) {
        stop();
        throw e;
    }

    return stop;
};

// « il y a 12 s » : les heures relatives (data-ago, en secondes Unix) se tiennent à jour seules.
const ago = (at) => {
    const seconds = Math.round(at - Date.now() / 1000);
    const format = new Intl.RelativeTimeFormat(document.documentElement.lang || undefined, { numeric: 'auto', style: 'short' });
    if (Math.abs(seconds) < 60) return format.format(seconds, 'second');
    if (Math.abs(seconds) < 3600) return format.format(Math.round(seconds / 60), 'minute');
    return format.format(Math.round(seconds / 3600), 'hour');
};
setInterval(() => {
    for (const el of document.querySelectorAll('[data-ago]')) el.textContent = ago(Number(el.dataset.ago));
}, 1000);

// Application installable : le service worker garde la page « hors connexion » et les fichiers
// de l'application, jamais les pages de gestion.
if ('serviceWorker' in navigator && (location.protocol === 'https:' || ['localhost', '127.0.0.1'].includes(location.hostname))) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}

// « Installer l'application » : Chrome, Edge et Android le proposent par un événement ; sur
// iPhone et iPad, on explique le geste (Partager › Sur l'écran d'accueil).
let installPrompt = null;
const standalone = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
const isIos = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    installPrompt = e;
    window.dispatchEvent(new CustomEvent('ng-installable'));
});
window.addEventListener('appinstalled', () => {
    installPrompt = null;
    window.dispatchEvent(new CustomEvent('ng-installable'));
});
window.ngInstallState = () => {
    if (standalone()) return 'installed';
    if (installPrompt) return 'prompt';
    return isIos ? 'ios' : 'none';
};
window.ngInstall = async () => {
    if (!installPrompt) return;
    installPrompt.prompt();
    await installPrompt.userChoice;
    installPrompt = null;
    window.dispatchEvent(new CustomEvent('ng-installable'));
};
