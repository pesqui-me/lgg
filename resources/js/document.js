// Pièce jointe d'un client : photographiée (appareil photo arrière d'un téléphone ou d'une tablette,
// webcam du poste) ou importée (image ou PDF). Une photo est réduite dans le navigateur avant
// l'envoi (2 000 px au plus, JPEG) : rapide sur une connexion faible, et le serveur la refait de
// son côté. Rien n'est gardé dans le navigateur une fois la fenêtre fermée.

const MAX_SIDE = 2000;
const QUALITY = 0.85;
const MAX_BYTES = 10 * 1024 * 1024;

window.ngDocument = ({ model = 'file' } = {}) => {
    // Comme pour la photo du client : l'élément racine hors des données réactives, pas de $refs.
    let root = null;

    return {
        init() {
            root = this.$el;
        },

        ref(name) {
            return root?.querySelector(`[x-ref="${name}"]`) ?? null;
        },

        picked: null,
        busy: false,
        progress: 0,
        failed: null,
        dragging: false,
        camera: false,
        stream: null,
        cameraError: null,

        // Remis à zéro à chaque ouverture de la fenêtre.
        reset() {
            this.stopCamera();
            if (this.picked?.url) URL.revokeObjectURL(this.picked.url);
            this.picked = null;
            this.busy = false;
            this.progress = 0;
            this.failed = null;
            this.dragging = false;
        },

        // « Prendre en photo » : l'appareil photo du téléphone ou de la tablette, sinon la webcam
        // du poste ; sans caméra, le choix d'un fichier.
        photograph() {
            this.failed = null;
            const touch = window.matchMedia?.('(pointer: coarse)').matches;
            if (touch || !navigator.mediaDevices?.getUserMedia) {
                this.ref('capture')?.click();
                return;
            }
            this.startCamera();
        },

        browse() {
            this.failed = null;
            this.ref('browse')?.click();
        },

        chosen(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (file) this.take(file);
        },

        dropped(event) {
            this.dragging = false;
            const file = event.dataTransfer?.files?.[0];
            if (file) this.take(file);
        },

        async take(file) {
            this.failed = null;
            if (file.type === 'application/pdf' || /\.pdf$/i.test(file.name)) {
                if (file.size > MAX_BYTES) {
                    this.failed = 'too_big';
                    return;
                }
                this.show({ name: file.name, pdf: true, url: null, size: file.size });
                this.send(file);
                return;
            }
            if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
                this.failed = 'type';
                return;
            }
            try {
                const blob = await this.shrink(file);
                this.show({ name: file.name, pdf: false, url: URL.createObjectURL(blob), size: blob.size });
                this.send(new File([blob], 'document.jpg', { type: 'image/jpeg' }));
            } catch {
                this.failed = 'type';
            }
        },

        show(picked) {
            if (this.picked?.url) URL.revokeObjectURL(this.picked.url);
            this.picked = picked;
        },

        // Redessine l'image dans la bonne orientation, 2 000 px au plus de côté.
        async shrink(file) {
            const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
            const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(bitmap.width * scale);
            canvas.height = Math.round(bitmap.height * scale);
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            bitmap.close?.();
            return await new Promise((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('blob'))), 'image/jpeg', QUALITY));
        },

        send(file) {
            this.busy = true;
            this.progress = 0;
            this.$wire.$upload(
                model,
                file,
                () => {
                    this.busy = false;
                    this.progress = 100;
                },
                () => {
                    this.busy = false;
                    this.failed = 'upload';
                },
                (event) => {
                    this.progress = event.detail.progress;
                },
            );
        },

        async startCamera() {
            this.stopCamera();
            this.cameraError = null;
            this.camera = true;
            try {
                this.stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'environment', width: { ideal: 1920 }, height: { ideal: 1080 } },
                    audio: false,
                });
                if (!this.camera) {
                    this.stopCamera();
                    return;
                }
                await this.$nextTick();
                const video = this.ref('video');
                video.srcObject = this.stream;
                await video.play();
                this.ref('snap')?.focus();
            } catch (e) {
                this.stopCamera();
                this.camera = true;
                this.cameraError = e?.name === 'NotAllowedError' || e?.name === 'SecurityError' ? 'denied' : 'missing';
            }
        },

        snap() {
            const video = this.ref('video');
            if (!video?.videoWidth) return;
            const canvas = document.createElement('canvas');
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            canvas.getContext('2d').drawImage(video, 0, 0);
            this.stopCamera();
            canvas.toBlob((blob) => blob && this.take(new File([blob], 'document.jpg', { type: 'image/jpeg' })), 'image/jpeg', QUALITY);
        },

        stopCamera() {
            this.stream?.getTracks().forEach((track) => track.stop());
            this.stream = null;
            if (this.ref('video')) this.ref('video').srcObject = null;
            this.camera = false;
            this.cameraError = null;
        },

        // Taille lisible dans la langue de la page (« 1,2 Mo », « 340 kB »…).
        size(bytes) {
            const mega = bytes >= 1024 * 1024;
            return new Intl.NumberFormat(document.documentElement.lang || undefined, {
                style: 'unit',
                unit: mega ? 'megabyte' : 'kilobyte',
                maximumFractionDigits: mega ? 1 : 0,
            }).format(mega ? bytes / 1024 / 1024 : Math.max(1, bytes / 1024));
        },
    };
};
