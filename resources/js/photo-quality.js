// Contrôle d'une photo de visage : lumière (moyenne de la luminance) et netteté (variance du
// laplacien), mesurées sur une image réduite. Sert au poste d'accueil et au téléphone d'un collègue.

// Seuils mesurés sur une image réduite à 160 px de large. Ce sont des avertissements, jamais
// des refus : l'équipe peut toujours garder la photo.
const DARK = 70;
const BRIGHT = 215;
const BLURRY = 40;

/** Lumière (moyenne de la luminance) et netteté (variance du laplacien) d'une image. */
export function analyse(source, width, height) {
    if (!width || !height) return { light: null, sharp: null };
    const w = 160;
    const h = Math.max(1, Math.round((w * height) / width));
    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(source, 0, 0, w, h);
    const data = ctx.getImageData(0, 0, w, h).data;
    const grey = new Float32Array(w * h);
    let sum = 0;
    for (let i = 0, p = 0; i < data.length; i += 4, p++) {
        const y = 0.2126 * data[i] + 0.7152 * data[i + 1] + 0.0722 * data[i + 2];
        grey[p] = y;
        sum += y;
    }
    const mean = sum / (w * h);
    let n = 0;
    let avg = 0;
    let m2 = 0;
    for (let y = 1; y < h - 1; y++) {
        for (let x = 1; x < w - 1; x++) {
            const p = y * w + x;
            const l = 4 * grey[p] - grey[p - 1] - grey[p + 1] - grey[p - w] - grey[p + w];
            n++;
            const delta = l - avg;
            avg += delta / n;
            m2 += delta * (l - avg);
        }
    }
    const variance = n > 0 ? m2 / n : 0;

    return {
        light: mean < DARK ? 'dark' : mean > BRIGHT ? 'bright' : 'ok',
        sharp: variance < BLURRY ? 'blurry' : 'ok',
    };
}
