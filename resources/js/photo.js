// Photo d'un client au poste d'accueil : webcam ou fichier, contrôle de la lumière et de la
// netteté, recadrage carré, puis envoi d'une image légère (400 × 400, JPEG) au serveur, qui la
// refait de son côté. Rien n'est gardé dans le navigateur une fois la fenêtre fermée.

import { analyse } from './photo-quality';
import { qrInto } from './qr';

const OUT = 400;
const CROP_W = 800;
const CROP_H = 600;
const FRAME = 480;
const FX = (CROP_W - FRAME) / 2;
const FY = (CROP_H - FRAME) / 2;

// Le poste demande la photo au téléphone d'un collègue et regarde toutes les 2 s si elle est arrivée.
const RELAY_POLL_MS = 2000;

window.ngPhoto = ({ model, after = null, initial = null, who = () => ['', ''] }) => {
    // L'élément racine est gardé hors des données réactives. On n'utilise pas $refs : appelé depuis
    // un bouton qu'un x-if vient de retirer (Continuer, Reprendre…), $refs ne trouve plus rien.
    let root = null;

    return {
        init() {
            root = this.$el;
        },

        ref(name) {
            return root?.querySelector(`[x-ref="${name}"]`) ?? null;
        },

        isOpen: false,
        tab: 'webcam',
        step: 'source',
        preview: initial,
        stream: null,
        cameras: [],
        cameraId: null,
        mirror: true,
        cameraError: null,
        live: { light: null, sharp: null },
        shot: null,
        origin: 'webcam',
        quality: { light: 'ok', sharp: 'ok' },
        zoom: 1,
        view: { s: 1, x: 0, y: 0 },
        drag: null,
        busy: false,
        progress: 0,
        failed: null,
        timer: null,
        relay: null,
        relayState: null,
        relaySeconds: 0,
        relayTimers: [],
        relayBusy: false,

        get good() {
            return this.quality.light === 'ok' && this.quality.sharp === 'ok';
        },

        stepState(n) {
            const at = { source: 1, check: 2, crop: 3 }[this.step];
            return at === n ? 'now' : at > n ? 'done' : 'next';
        },

        open(tab = 'webcam') {
            this.isOpen = true;
            this.failed = null;
            this.go(tab);
        },

        close() {
            this.stopCamera();
            this.stopRelay();
            this.isOpen = false;
            this.shot = null;
            this.step = 'source';
        },

        go(tab) {
            this.tab = tab;
            this.step = 'source';
            this.shot = null;
            if (tab === 'webcam') {
                this.startCamera();
            } else {
                this.stopCamera();
            }
            if (tab === 'phone') {
                this.startRelay();
            } else {
                this.stopRelay();
            }
        },

        // Téléphone d'un collègue : un lien de 10 minutes, montré en QR code.
        relayEndpoint(suffix = '') {
            return this.ref('dialog').dataset.relayUrl + suffix;
        },

        async startRelay() {
            this.stopRelay();
            this.relayState = 'loading';
            const [firstName, lastName] = who();
            try {
                const response = await fetch(this.relayEndpoint(), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.ref('dialog').dataset.csrf },
                    body: JSON.stringify({ first_name: firstName ?? '', last_name: lastName ?? '' }),
                });
                if (!response.ok) throw new Error(String(response.status));
                const relay = await response.json();
                if (!this.isOpen || this.tab !== 'phone') {
                    this.forgetRelay(relay.id);
                    return;
                }
                this.relay = relay;
                this.relaySeconds = relay.seconds;
                await qrInto(this.ref('qr'), relay.url);
                this.relayState = 'waiting';
                this.relayTimers = [
                    setInterval(() => {
                        this.relaySeconds = Math.max(0, this.relaySeconds - 1);
                        if (this.relaySeconds === 0) this.relayOver();
                    }, 1000),
                    setInterval(() => this.pollRelay(), RELAY_POLL_MS),
                ];
            } catch {
                this.relayState = 'error';
            }
        },

        async pollRelay() {
            if (!this.relay || this.relayBusy) return;
            this.relayBusy = true;
            try {
                const response = await fetch(this.relayEndpoint('/' + this.relay.id), { headers: { Accept: 'application/json' } });
                if (response.status === 404) {
                    this.relayOver();
                    return;
                }
                if (!response.ok) return;
                const status = await response.json();
                this.relaySeconds = status.seconds;
                if (status.state === 'received') {
                    await this.collectRelay();
                } else if (status.state !== 'waiting') {
                    this.relayOver();
                }
            } catch {
                // Réseau coupé un instant : on réessaie au prochain tour.
            } finally {
                this.relayBusy = false;
            }
        },

        async collectRelay() {
            const id = this.relay.id;
            this.clearRelayTimers();
            this.relayState = 'arriving';
            try {
                const response = await fetch(this.relayEndpoint('/' + id + '/image'));
                if (!response.ok) throw new Error(String(response.status));
                const bitmap = await createImageBitmap(await response.blob());
                const canvas = document.createElement('canvas');
                canvas.width = bitmap.width;
                canvas.height = bitmap.height;
                canvas.getContext('2d').drawImage(bitmap, 0, 0);
                bitmap.close?.();
                this.relay = null;
                this.relayState = null;
                this.take(canvas, 'phone');
            } catch {
                this.relayOver();
            }
        },

        relayOver() {
            this.clearRelayTimers();
            this.relay = null;
            this.relayState = 'expired';
        },

        clearRelayTimers() {
            this.relayTimers.forEach(clearInterval);
            this.relayTimers = [];
        },

        stopRelay() {
            this.clearRelayTimers();
            if (this.relay) this.forgetRelay(this.relay.id);
            this.relay = null;
            this.relayState = null;
            this.ref('qr')?.replaceChildren();
        },

        // Le lien s'éteint dès qu'on n'en a plus besoin : la photo non récupérée est effacée.
        forgetRelay(id) {
            fetch(this.relayEndpoint('/' + id), {
                method: 'DELETE',
                keepalive: true,
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': this.ref('dialog').dataset.csrf },
            }).catch(() => {});
        },

        // « :min » et « :sec » d'une phrase traduite, remplacés par le temps qui reste.
        relayClock(sentence) {
            return sentence.replace(':min', String(Math.floor(this.relaySeconds / 60))).replace(':sec', String(this.relaySeconds % 60).padStart(2, '0'));
        },

        async startCamera() {
            this.stopCamera();
            this.cameraError = null;
            if (!navigator.mediaDevices?.getUserMedia) {
                this.cameraError = 'unsupported';
                return;
            }
            try {
                const video = { width: { ideal: 1280 }, height: { ideal: 960 } };
                if (this.cameraId) {
                    video.deviceId = { exact: this.cameraId };
                } else {
                    video.facingMode = 'user';
                }
                this.stream = await navigator.mediaDevices.getUserMedia({ video, audio: false });
                if (!this.isOpen || this.tab !== 'webcam') {
                    this.stopCamera();
                    return;
                }
                await this.$nextTick();
                const el = this.ref('video');
                el.srcObject = this.stream;
                await el.play();
                this.focusPrimary();
                const devices = await navigator.mediaDevices.enumerateDevices();
                this.cameras = devices
                    .filter((d) => d.kind === 'videoinput')
                    .map((d, i) => ({ id: d.deviceId, label: d.label || String(i + 1) }));
                this.cameraId ??= this.stream.getVideoTracks()[0]?.getSettings().deviceId ?? null;
                this.timer = setInterval(() => {
                    if (el.videoWidth) this.live = analyse(el, el.videoWidth, el.videoHeight);
                }, 700);
            } catch (e) {
                this.stopCamera();
                this.cameraError = e?.name === 'NotAllowedError' || e?.name === 'SecurityError' ? 'denied' : 'missing';
            }
        },

        stopCamera() {
            clearInterval(this.timer);
            this.timer = null;
            this.stream?.getTracks().forEach((track) => track.stop());
            this.stream = null;
            if (this.ref('video')) this.ref('video').srcObject = null;
            this.live = { light: null, sharp: null };
        },

        switchCamera(id) {
            this.cameraId = id;
            this.startCamera();
        },

        shoot() {
            const el = this.ref('video');
            if (!el?.videoWidth) return;
            const canvas = document.createElement('canvas');
            canvas.width = el.videoWidth;
            canvas.height = el.videoHeight;
            canvas.getContext('2d').drawImage(el, 0, 0);
            this.stopCamera();
            this.take(canvas, 'webcam');
        },

        async pick(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file) return;
            try {
                const bitmap = await createImageBitmap(file);
                const scale = Math.min(1, 1600 / Math.max(bitmap.width, bitmap.height));
                const canvas = document.createElement('canvas');
                canvas.width = Math.round(bitmap.width * scale);
                canvas.height = Math.round(bitmap.height * scale);
                canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                bitmap.close?.();
                if (Math.min(canvas.width, canvas.height) < 160) {
                    this.failed = 'small';
                    return;
                }
                this.take(canvas, 'file');
            } catch {
                this.failed = 'unreadable';
            }
        },

        take(canvas, origin) {
            this.shot = canvas;
            this.origin = origin;
            this.failed = null;
            this.quality = analyse(canvas, canvas.width, canvas.height);
            this.step = 'check';
            this.$nextTick(() => this.paintShot());
            this.focusPrimary();
        },

        paintShot() {
            const c = this.ref('shot');
            if (!c || !this.shot) return;
            c.width = this.shot.width;
            c.height = this.shot.height;
            c.getContext('2d').drawImage(this.shot, 0, 0);
        },

        retake() {
            this.shot = null;
            this.step = 'source';
            if (this.tab === 'webcam') this.startCamera();
            if (this.tab === 'phone') this.startRelay();
        },

        keep() {
            this.step = 'crop';
            this.zoom = 1;
            this.fit();
            this.$nextTick(() => this.paintCrop());
            this.focusPrimary();
        },

        back() {
            this.step = 'check';
            this.$nextTick(() => this.paintShot());
            this.focusPrimary();
        },

        // Le bouton principal de l'étape prend le focus : Espace déclenche, Entrée valide.
        focusPrimary() {
            this.$nextTick(() => {
                const button = [...(this.ref('dialog')?.querySelectorAll('[data-photo-primary]') ?? [])]
                    .find((el) => el.offsetParent !== null && !el.disabled);
                button?.focus({ preventScroll: true });
            });
        },

        minScale() {
            return FRAME / Math.min(this.shot.width, this.shot.height);
        },

        fit() {
            const s = this.minScale() * this.zoom;
            this.view = { s, x: CROP_W / 2 - (this.shot.width * s) / 2, y: CROP_H / 2 - (this.shot.height * s) / 2 };
            this.clamp();
        },

        // Le cadre carré reste toujours rempli par la photo.
        clamp() {
            const v = this.view;
            const w = this.shot.width * v.s;
            const h = this.shot.height * v.s;
            v.x = Math.min(FX, Math.max(FX + FRAME - w, v.x));
            v.y = Math.min(FY, Math.max(FY + FRAME - h, v.y));
        },

        setZoom(value) {
            const z = Number(value);
            const v = this.view;
            const cx = FX + FRAME / 2;
            const cy = FY + FRAME / 2;
            const s = this.minScale() * z;
            v.x = cx - ((cx - v.x) * s) / v.s;
            v.y = cy - ((cy - v.y) * s) / v.s;
            v.s = s;
            this.zoom = z;
            this.clamp();
            this.paintCrop();
        },

        dragStart(e) {
            this.drag = { x: e.clientX, y: e.clientY, vx: this.view.x, vy: this.view.y, k: CROP_W / this.ref('crop').clientWidth };
            e.currentTarget.setPointerCapture?.(e.pointerId);
        },

        dragMove(e) {
            if (!this.drag) return;
            const d = this.drag;
            this.view.x = d.vx + (e.clientX - d.x) * d.k;
            this.view.y = d.vy + (e.clientY - d.y) * d.k;
            this.clamp();
            this.paintCrop();
        },

        dragEnd() {
            this.drag = null;
        },

        nudge(dx, dy) {
            this.view.x += dx;
            this.view.y += dy;
            this.clamp();
            this.paintCrop();
        },

        paintCrop() {
            const c = this.ref('crop');
            if (!c || !this.shot) return;
            c.width = CROP_W;
            c.height = CROP_H;
            const g = c.getContext('2d');
            const v = this.view;
            g.fillStyle = '#111';
            g.fillRect(0, 0, CROP_W, CROP_H);
            g.drawImage(this.shot, v.x, v.y, this.shot.width * v.s, this.shot.height * v.s);
            g.fillStyle = 'rgba(17,17,17,.6)';
            g.beginPath();
            g.rect(0, 0, CROP_W, CROP_H);
            g.rect(FX, FY, FRAME, FRAME);
            g.fill('evenodd');
            g.strokeStyle = 'rgba(255,255,255,.35)';
            g.lineWidth = 1;
            g.beginPath();
            for (const k of [1, 2]) {
                g.moveTo(FX + (FRAME * k) / 3, FY);
                g.lineTo(FX + (FRAME * k) / 3, FY + FRAME);
                g.moveTo(FX, FY + (FRAME * k) / 3);
                g.lineTo(FX + FRAME, FY + (FRAME * k) / 3);
            }
            g.stroke();
            g.strokeStyle = '#fff';
            g.lineWidth = 3;
            g.strokeRect(FX, FY, FRAME, FRAME);
            const out = this.output();
            for (const ref of ['thumb', 'dot']) {
                const t = this.ref(ref);
                if (!t) continue;
                t.getContext('2d').drawImage(out, 0, 0, t.width, t.height);
            }
        },

        output() {
            const v = this.view;
            const out = document.createElement('canvas');
            out.width = OUT;
            out.height = OUT;
            out.getContext('2d').drawImage(this.shot, (FX - v.x) / v.s, (FY - v.y) / v.s, FRAME / v.s, FRAME / v.s, 0, 0, OUT, OUT);
            return out;
        },

        save() {
            if (this.busy) return;
            const out = this.output();
            const url = out.toDataURL('image/jpeg', 0.85);
            this.busy = true;
            this.progress = 0;
            this.failed = null;
            out.toBlob((blob) => {
                const file = new File([blob], 'photo.jpg', { type: 'image/jpeg' });
                this.$wire.$upload(
                    model,
                    file,
                    async () => {
                        try {
                            if (after) await this.$wire.$call(after);
                            this.preview = url;
                            this.close();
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
            }, 'image/jpeg', 0.85);
        },

        clear() {
            this.preview = null;
        },
    };
};
