// Import de clients (Réglages › Importer des clients) : l'import avance par paquets, le navigateur
// rappelle le serveur jusqu'à la fin (barre de progression, aucun délai dépassé sur un hébergement
// mutualisé). Les photos en lot sont réduites ici avant l'envoi, trois à la fois.

const PHOTO_SIDE = 800;
const PHOTO_QUALITY = 0.88;
const PARALLEL = 3;

// L'adresse du paquet est lue sur l'élément racine à chaque lancement : elle n'existe qu'une fois
// le fichier vérifié, après l'ouverture de la page. Le composant est pris au départ, sur la racine :
// les aides magiques ($wire, $root) suivent l'élément cliqué, que le rendu retire pendant l'import,
// et un $wire lu à la fin ne joindrait plus le serveur.
window.ngImport = () => ({
    dragging: false,
    running: false,
    failed: false,
    done: 0,
    total: 0,

    async run() {
        if (this.running) return;
        this.running = true;
        this.failed = false;
        const root = this.$root;
        const wire = window.Livewire.find(root.getAttribute('wire:id'));
        try {
            const { stepUrl, csrf } = root.dataset;
            for (;;) {
                const response = await fetch(stepUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                });
                if (!response.ok) throw new Error(`HTTP ${response.status}`);
                const progress = await response.json();
                this.done = progress.done;
                this.total = progress.total;
                if (progress.finished) break;
            }
            this.running = false;
            await wire.finished();
        } catch (error) {
            this.running = false;
            this.failed = true;
        }
    },
});

async function shrink(file) {
    const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    const scale = Math.min(1, PHOTO_SIDE / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close?.();

    return new Promise((resolve, reject) => canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('blob'))), 'image/jpeg', PHOTO_QUALITY));
}

window.ngImportPhotos = ({ url, csrf }) => ({
    replace: false,
    busy: false,
    total: 0,
    done: 0,
    placed: 0,
    kept: 0,
    unknown: [],
    broken: [],

    pick() {
        this.$root.querySelector('input[type=file]')?.click();
    },

    reset() {
        Object.assign(this, { total: 0, done: 0, placed: 0, kept: 0, unknown: [], broken: [] });
    },

    async start(list) {
        const files = [...list].filter((f) => /^image\//.test(f.type) || /\.(jpe?g|png|webp)$/i.test(f.name));
        if (files.length === 0) return;
        this.reset();
        this.busy = true;
        this.total = files.length;
        const queue = files.slice();
        const worker = async () => {
            while (queue.length > 0) {
                await this.send(queue.shift());
                this.done++;
            }
        };
        await Promise.all(Array.from({ length: Math.min(PARALLEL, files.length) }, worker));
        this.busy = false;
    },

    async send(file) {
        try {
            const body = new FormData();
            body.append('photo', await shrink(file), 'photo.jpg');
            body.append('name', file.name);
            body.append('replace', this.replace ? '1' : '0');
            const response = await fetch(url, {
                method: 'POST',
                body,
                credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
            });
            const result = response.ok ? await response.json() : { ok: false, reason: 'photo_invalid' };
            if (result.ok) this.placed++;
            else if (result.reason === 'photo_exists') this.kept++;
            else if (result.reason === 'photo_no_match') this.unknown.push(file.name);
            else this.broken.push(file.name);
        } catch (error) {
            this.broken.push(file.name);
        }
    },
});
