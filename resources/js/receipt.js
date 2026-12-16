// Reçu imprimable : QR code du reçu en ligne, impression notée (original puis duplicatas),
// impression lancée d'office quand la caisse le demande (?imprimer=1).
import { qrInto } from './qr';

const page = document.querySelector('[data-receipt]');
const drawn = Promise.all(
    [...document.querySelectorAll('[data-ng-qr]')].map((el) => qrInto(el, el.dataset.ngQr).catch(() => el.replaceChildren())),
);
const printUrl = page?.dataset.printUrl;
let printed = page?.dataset.printed === '1';
const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

function showCopy(copy) {
    for (const el of document.querySelectorAll('[data-copy]')) el.hidden = !copy;
}

// Juste avant d'imprimer : l'original la première fois, un duplicata ensuite.
window.addEventListener('beforeprint', () => {
    showCopy(printed);
    if (printUrl) {
        fetch(printUrl, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' },
            credentials: 'same-origin',
            keepalive: true,
        }).catch(() => {});
        printed = true;
    }
});
window.addEventListener('afterprint', () => {
    if (!printUrl) return;
    showCopy(true);
    for (const el of document.querySelectorAll('[data-print-label]')) el.textContent = el.dataset.copyLabel;
});

for (const button of document.querySelectorAll('[data-print]')) button.addEventListener('click', () => window.print());

if (page?.dataset.auto === '1') {
    Promise.race([drawn, new Promise((resolve) => setTimeout(resolve, 2500))]).then(() => window.print());
}
