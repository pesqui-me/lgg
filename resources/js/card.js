// Carte de membre sur le téléphone du client : le QR code à dessiner, page légère.
// Le QR change toutes les 30 secondes (codes des prochaines heures dans #ng-live, calés sur l'heure
// du serveur) : une capture d'écran envoyée à un ami ne passe pas au scan.
import { qrInto } from './qr';

const qrs = [...document.querySelectorAll('[data-ng-qr]')];
const data = document.getElementById('ng-live');

if (data === null) {
    for (const el of qrs) {
        qrInto(el, el.dataset.ngQr).catch(() => el.replaceChildren());
    }
} else {
    const live = JSON.parse(data.textContent);
    // Écart entre l'horloge du téléphone et celle du serveur, mesuré au chargement de la page.
    const offset = live.now - Date.now();
    let shown = null;
    const tick = () => {
        const seconds = Math.floor((Date.now() + offset) / 1000);
        const window = Math.floor(seconds / live.period);
        const index = window - live.start;
        const ok = index >= 0 && index < live.sigs.length;
        const left = live.period - (seconds % live.period);
        for (const el of document.querySelectorAll('[data-ng-live-left]')) {
            el.textContent = ok ? el.dataset.ngLiveLeft.replace(':s', String(left)) : el.dataset.ngLiveReload;
        }
        if (!ok || window === shown) return;
        shown = window;
        const text = `${live.url}?q=${window}.${live.sigs[index]}`;
        for (const el of qrs) {
            el.dataset.ngQr = text;
            qrInto(el, text).catch(() => el.replaceChildren());
        }
    };
    tick();
    setInterval(tick, 1000);
}
