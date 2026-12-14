// Carte de membre sur le téléphone du client : seulement le QR code à dessiner, page légère.
import { qrInto } from './qr';

for (const el of document.querySelectorAll('[data-ng-qr]')) {
    qrInto(el, el.dataset.ngQr).catch(() => el.replaceChildren());
}
