// Selfie de la pré-inscription : l'appareil photo du téléphone, une image allégée à 1 200 px,
// un avis sur la lumière et la netteté, puis l'envoi. Rien n'est gardé sur le téléphone.

import { analyse } from './photo-quality';

const MAX_SIDE = 1200;
const MIN_SIDE = 160;

window.ngSelfie = () => ({
    preview: null,
    verdict: null,
    blob: null,
    busy: false,
    progress: 0,
    failed: null,

    async pick(event) {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (!file) return;
        this.failed = null;
        try {
            const bitmap = await createImageBitmap(file);
            const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(bitmap.width * scale);
            canvas.height = Math.round(bitmap.height * scale);
            canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            bitmap.close?.();
            if (Math.min(canvas.width, canvas.height) < MIN_SIDE) {
                this.failed = 'small';
                return;
            }
            const q = analyse(canvas, canvas.width, canvas.height);
            this.verdict = q.light === 'dark' ? 'dark' : q.light === 'bright' ? 'bright' : q.sharp === 'blurry' ? 'blurry' : 'good';
            this.blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.88));
            this.preview = canvas.toDataURL('image/jpeg', 0.8);
        } catch {
            this.failed = 'unreadable';
        }
    },

    send() {
        if (!this.blob || this.busy) return;
        this.busy = true;
        this.progress = 0;
        this.failed = null;
        this.$wire.$upload(
            'photo',
            new File([this.blob], 'selfie.jpg', { type: 'image/jpeg' }),
            async () => {
                try {
                    await this.$wire.$call('savePhoto');
                } finally {
                    this.busy = false;
                }
            },
            () => {
                this.busy = false;
                this.failed = 'upload';
            },
            (e) => {
                this.progress = e.detail.progress;
            },
        );
    },

    retake() {
        this.preview = null;
        this.verdict = null;
        this.blob = null;
        this.failed = null;
    },
});
