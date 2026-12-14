// QR codes dessinés dans le navigateur avec le module d'écriture de zxing-wasm (ADR 0010).
// Le fichier .wasm est servi par l'application et chargé seulement au premier QR code.

let writer = null;

function loadWriter() {
    writer ??= Promise.all([import('zxing-wasm/writer'), import('zxing-wasm/writer/zxing_writer.wasm?url')]).then(([mod, { default: wasmUrl }]) => {
        mod.prepareZXingModule({
            overrides: { locateFile: (path, prefix) => (path.endsWith('.wasm') ? wasmUrl : prefix + path) },
        });
        return mod;
    });
    return writer;
}

/** Dessine le QR code de `text` dans `target` (SVG net, à la taille de son conteneur). */
export async function qrInto(target, text) {
    const { writeBarcode } = await loadWriter();
    const out = await writeBarcode(text, { format: 'QRCode', ecLevel: 'M', addQuietZones: true });
    if (out.error) throw new Error(out.error);
    const svg = new DOMParser().parseFromString(out.svg, 'image/svg+xml').documentElement;
    const width = svg.getAttribute('width');
    const height = svg.getAttribute('height');
    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
    svg.removeAttribute('width');
    svg.removeAttribute('height');
    svg.setAttribute('shape-rendering', 'crispEdges');
    svg.setAttribute('aria-hidden', 'true');
    svg.querySelector('desc')?.remove();
    target.replaceChildren(document.importNode(svg, true));
}
