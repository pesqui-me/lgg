// Téléphone d'un collègue : prendre une seule photo et l'envoyer au poste d'accueil.
// Rien n'est gardé sur le téléphone : la photo ne vit que dans cette page, le temps de l'envoi.

import { analyse } from './photo-quality';

const root = document.getElementById('relay');
if (root && root.dataset.view === 'camera') start(root);

function start(root) {
    const texts = JSON.parse(document.getElementById('relay-texts').textContent);
    const $ = (selector) => root.querySelector(selector);
    const video = $('[data-video]');
    const maxSide = Number(root.dataset.maxSide);
    const minSide = Number(root.dataset.minSide);
    let seconds = Number(root.dataset.seconds);
    let view = 'camera';
    let stream = null;
    let facing = 'environment';
    let liveTimer = null;
    let shot = null;

    function show(next) {
        view = next;
        root.dataset.view = next;
        root.querySelectorAll('[data-show]').forEach((el) => {
            el.hidden = !el.dataset.show.split(' ').includes(next);
        });
        if (next !== 'camera') stopCamera();
        if (next === 'sent' || next === 'expired') shot = null;
    }

    function error(message = '') {
        const el = $('[data-error]');
        el.textContent = message;
        el.hidden = message === '';
    }

    // Le compte à rebours : le lien s'éteint au bout de 10 minutes.
    function tick() {
        const text = seconds >= 60 ? texts.expires_min.replace(':n', String(Math.ceil(seconds / 60))) : texts.expires_sec.replace(':n', String(seconds));
        $('[data-countdown-text]').textContent = text;
        if (seconds <= 0 && view !== 'sent' && view !== 'sending') show('expired');
        seconds = Math.max(0, seconds - 1);
    }
    tick();
    const clock = setInterval(() => {
        tick();
        if (view === 'sent' || view === 'expired') clearInterval(clock);
    }, 1000);

    async function startCamera() {
        stopCamera();
        if (!navigator.mediaDevices?.getUserMedia) return fallback();
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: facing }, width: { ideal: 1920 }, height: { ideal: 1440 } },
                audio: false,
            });
            if (view !== 'camera') return stopCamera();
            video.srcObject = stream;
            video.classList.toggle('-scale-x-100', facing === 'user');
            await video.play();
            $('[data-shoot]').disabled = false;
            liveTimer = setInterval(live, 700);
        } catch {
            fallback();
        }
    }

    function stopCamera() {
        clearInterval(liveTimer);
        liveTimer = null;
        stream?.getTracks().forEach((track) => track.stop());
        stream = null;
        video.srcObject = null;
        $('[data-shoot]').disabled = true;
    }

    function fallback() {
        stopCamera();
        $('[data-fallback]').hidden = false;
        $('[data-light]').classList.add('hidden');
    }

    function live() {
        if (!video.videoWidth) return;
        const q = analyse(video, video.videoWidth, video.videoHeight);
        const chip = $('[data-light]');
        chip.classList.remove('hidden');
        chip.classList.add('inline-flex');
        const bad = q.light !== 'ok' || q.sharp !== 'ok';
        $('[data-light-dot]').style.background = bad ? '#f4a340' : '#5fd08a';
        $('[data-light-text]').textContent = q.light === 'dark' ? texts.light_dark : q.light === 'bright' ? texts.light_bright : q.sharp === 'blurry' ? texts.blurry : texts.light_ok;
    }

    function canvasFrom(source, width, height) {
        const scale = Math.min(1, maxSide / Math.max(width, height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(width * scale);
        canvas.height = Math.round(height * scale);
        canvas.getContext('2d').drawImage(source, 0, 0, canvas.width, canvas.height);
        return canvas;
    }

    function take(canvas) {
        error();
        if (Math.min(canvas.width, canvas.height) < minSide) {
            error(texts.failed_small);
            return;
        }
        shot = canvas;
        const preview = $('[data-shot]');
        preview.width = canvas.width;
        preview.height = canvas.height;
        preview.getContext('2d').drawImage(canvas, 0, 0);

        const q = analyse(canvas, canvas.width, canvas.height);
        const good = q.light === 'ok' && q.sharp === 'ok';
        const kind = q.light === 'dark' ? 'dark' : q.light === 'bright' ? 'bright' : q.sharp === 'blurry' ? 'blurry' : 'good';
        const verdict = $('[data-verdict]');
        verdict.className = `flex gap-3 rounded-sm p-3.5 ${good ? 'bg-[#163a27] text-[#c9f0d8]' : 'bg-[#4a3412] text-[#ffe2b8]'}`;
        $('[data-verdict-title]').textContent = texts[`${kind}_title`];
        $('[data-verdict-body]').textContent = texts[`${kind}_body`];
        $('[data-verdict-icon]').textContent = good ? '✓' : '!';
        $('[data-send]').textContent = good ? texts.send : texts.send_anyway;
        show('check');
        $('[data-send]').focus();
    }

    function shoot() {
        if (!video.videoWidth) return;
        // L'aperçu de la caméra avant est en miroir ; la photo envoyée reste à l'endroit.
        take(canvasFrom(video, video.videoWidth, video.videoHeight));
    }

    async function pick(file) {
        if (!file) return;
        try {
            const bitmap = await createImageBitmap(file);
            const canvas = canvasFrom(bitmap, bitmap.width, bitmap.height);
            bitmap.close?.();
            take(canvas);
        } catch {
            error(texts.failed_unreadable);
        }
    }

    function send() {
        if (!shot) return;
        error();
        show('sending');
        shot.toBlob((blob) => {
            const form = new FormData();
            form.append('photo', blob, 'photo.jpg');
            const xhr = new XMLHttpRequest();
            xhr.open('POST', root.dataset.sendUrl);
            xhr.setRequestHeader('X-CSRF-TOKEN', root.dataset.csrf);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.upload.onprogress = (e) => {
                if (e.lengthComputable) $('[data-progress]').style.width = `${Math.round((e.loaded / e.total) * 100)}%`;
            };
            xhr.onload = () => {
                if (xhr.status === 200) return show('sent');
                if (xhr.status === 410) return show('expired');
                let message = texts.failed_send;
                try {
                    message = JSON.parse(xhr.responseText).message || message;
                } catch {
                    // Réponse illisible : message générique.
                }
                show('check');
                error(message);
            };
            xhr.onerror = () => {
                show('check');
                error(texts.failed_send);
            };
            xhr.send(form);
        }, 'image/jpeg', 0.88);
    }

    $('[data-shoot]').addEventListener('click', shoot);
    $('[data-switch]').addEventListener('click', () => {
        facing = facing === 'environment' ? 'user' : 'environment';
        startCamera();
    });
    $('[data-file]').addEventListener('change', (e) => {
        pick(e.target.files?.[0]);
        e.target.value = '';
    });
    $('[data-send]').addEventListener('click', send);
    $('[data-retake]').addEventListener('click', () => {
        shot = null;
        error();
        show('camera');
        startCamera();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) stopCamera();
        else if (view === 'camera') startCamera();
    });

    show('camera');
    startCamera();
}
