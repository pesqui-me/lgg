{{-- Scan partout : douchette (n'importe quel écran) ou caméra. Sur l'accueil du comptoir la fiche
     est posée dans la page ; ailleurs elle flotte en haut à droite, sans bloquer l'écran. --}}
<div x-data="{
        inline: @js($inline),
        open: @js($card !== null),
        pending: null,
        camera: false,
        starting: false,
        cameraError: '',
        manual: '',
        stop: null,
        // Sans internet (poste d'accueil) : l'état du réseau, la fiche vérifiée sur la liste du jour.
        net: { off: false, since: null, pending: 0, listAt: null, rows: [], summary: null },
        local: null,
        texts: @js($offline === null ? null : [
            'wait' => __('shell::shell.scan.offline.wait'),
            'unknown' => __('shell::shell.scan.offline.unknown'),
            'repeat' => __('shell::shell.scan.offline.repeat'),
            'out' => __('shell::shell.scan.offline.out'),
        ]),
        desk() { return this.inline && window.ngDesk && window.ngDesk.active() },
        hhmm(ms) { return ms ? new Date(ms).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', timeZone: @js($offline['tz'] ?? null) || undefined }) : '' },
        fill(text, values) { return Object.entries(values).reduce((s, [k, v]) => s.replaceAll(':' + k, v), text) },
        async offlinePass(code) {
            this.local = await window.ngDesk.pass(code, this.texts);
            this.open = true;
            window.ngBeep && window.ngBeep(this.local.result);
        },
        // Un seul récepteur par page : l'accueil du comptoir a le sien, posé dans la page.
        mine() { return this.inline || ! document.querySelector('[data-scan-inline]') },
        async receive(code) {
            code = String(code || '').trim();
            if (! code || ! this.mine()) return;
            if (this.desk() && window.ngDesk.offline()) return this.offlinePass(code);
            this.pending = code;
            this.open = true;
            this.local = null;
            try {
                const result = this.desk() ? await window.ngDesk.race($wire.scan(code)) : await $wire.scan(code);
                window.ngBeep && window.ngBeep(result);
            } catch (e) {
                // Le serveur ne répond pas : le poste passe hors ligne et répond avec la liste du jour.
                if (! this.desk()) throw e;
                window.ngDesk.failed();
                await this.offlinePass(code);
            } finally {
                this.pending = null;
            }
        },
        async startCamera() {
            if (! this.mine()) return;
            this.camera = true;
            this.cameraError = '';
            this.starting = true;
            await this.$nextTick();
            try {
                this.stop = await window.ngCameraScan(this.$refs.video, (code) => { this.stopCamera(); this.receive(code) });
            } catch (e) {
                this.cameraError = e && e.message === 'unsupported' ? @js(__('shell::shell.scan.camera.unsupported')) : @js(__('shell::shell.scan.camera.denied'));
            } finally {
                this.starting = false;
            }
        },
        stopCamera() {
            if (this.stop) { this.stop(); this.stop = null }
            this.camera = false;
        },
        typed() {
            const code = this.manual;
            this.manual = '';
            this.stopCamera();
            this.receive(code);
        },
        close() { this.open = false; $wire.close() },
     }"
     @if ($inline) data-scan-inline @endif
     @if ($offline !== null) x-init="window.ngDesk && window.ngDesk.start(@js($offline))" x-on:ng-desk-net.window="net = $event.detail" @endif
     x-on:ng-scan.window="receive($event.detail.code)"
     x-on:ng-scan-camera.window="startCamera()">

    @if ($inline)
        @if ($offline !== null)
            @include('shell::partials.scan-offline')
        @endif
        <section class="relative overflow-hidden rounded-md border border-line bg-surface" aria-label="{{ __('shell::shell.scan.region') }}" aria-live="polite">
            @if ($offline !== null)
                <div x-cloak x-show="local" class="border-l-[6px] p-4 sm:px-6" x-bind:class="local && local.tone === 'ok' ? 'border-success' : (local && local.tone === 'warn' ? 'border-warning' : 'border-danger')">
                    <p class="text-[12px] font-bold uppercase tracking-wide" x-bind:class="local && local.tone === 'ok' ? 'text-success' : (local && local.tone === 'warn' ? 'text-warning' : 'text-danger')"
                       x-text="local ? (local.result === 'allowed' ? @js(__('shell::shell.scan.offline.kinds.in')) : (local.result === 'exited' ? @js(__('shell::shell.scan.offline.kinds.out')) : (local.result === 'unknown' ? @js(__('shell::shell.scan.offline.kinds.unknown')) : @js(__('shell::shell.scan.offline.kinds.refused'))))) : ''"></p>
                    <p class="mt-0.5 text-[22px] font-extrabold leading-tight" x-text="local ? local.name : ''"></p>
                    <p class="text-[15px]" x-text="local ? local.line : ''"></p>
                    <p class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-warning-soft px-2.5 py-1 text-[12px] font-bold text-warning"><x-ui.icon name="wifi-off" :size="14" /><span x-text="local ? local.state : ''"></span></p>
                </div>
            @endif
            @if ($team !== [])
                <div x-show="! local">@include('shell::partials.scan-team', ['team' => $team])</div>
            @endif
            @if ($card !== null)
                <div x-show="! local">
                    @include('shell::partials.scan-card', ['card' => $card, 'earlier' => $earlier, 'at' => $at])
                </div>
            @elseif ($team === [])
                <div x-show="! local" class="flex flex-wrap items-center gap-x-4 gap-y-3 p-4 sm:px-6">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-sm bg-surface-sunken text-ink-muted" aria-hidden="true"><x-ui.icon name="scan-line" :size="22" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="font-bold">{{ __('shell::shell.scan.ready') }}</p>
                        <p class="text-sm text-ink-muted">{{ __('shell::shell.scan.ready_hint') }}</p>
                    </div>
                    <x-ui.button variant="secondary" x-on:click="startCamera()">
                        <x-ui.icon name="camera" :size="18" />{{ __('shell::shell.scan.camera.open') }}
                    </x-ui.button>
                </div>
            @endif
            <div x-cloak x-show="pending" x-transition.opacity.duration.100ms class="absolute inset-x-0 top-0 flex min-h-12 items-center gap-2.5 bg-surface-sunken px-4 font-bold sm:px-6">
                <span class="size-4 shrink-0 animate-spin rounded-full border-2 border-line border-t-brand" aria-hidden="true"></span>
                <span x-text="@js(__('shell::shell.scan.pending', ['code' => '__CODE__'])).replace('__CODE__', pending || '')"></span>
            </div>
        </section>
    @else
        <section x-cloak x-show="open && (pending || $wire.code || $wire.team.name)"
                 x-transition:enter="transition duration-150 ease-[var(--ease-out-ng)]" x-transition:enter-start="translate-y-1 opacity-0"
                 class="fixed inset-x-2 bottom-2 z-40 max-h-[calc(100dvh-1rem)] overflow-y-auto rounded-md border border-line bg-surface shadow-float sm:inset-x-auto sm:bottom-auto sm:right-4 sm:top-[4.5rem] sm:w-[440px] lg:top-20"
                 aria-label="{{ __('shell::shell.scan.region') }}" aria-live="polite">
            <button type="button" x-on:click="close()" class="ng-press absolute right-2 top-1.5 z-10 flex size-9 items-center justify-center rounded-sm text-current opacity-70 hover:opacity-100">
                <span class="sr-only">{{ __('shell::shell.scan.close') }}</span><x-ui.icon name="x" :size="18" />
            </button>
            @if ($team !== [])
                <div x-show="! pending" class="pr-12">@include('shell::partials.scan-team', ['team' => $team])</div>
            @endif
            @if ($card !== null)
                <div x-show="! pending" class="[&>[role=status]]:pr-12">
                    @include('shell::partials.scan-card', ['card' => $card, 'earlier' => [], 'compact' => true])
                </div>
            @endif
            <div x-show="pending" class="flex min-h-12 items-center gap-2.5 bg-surface-sunken px-4 pr-12 font-bold">
                <span class="size-4 shrink-0 animate-spin rounded-full border-2 border-line border-t-brand" aria-hidden="true"></span>
                <span x-text="@js(__('shell::shell.scan.pending', ['code' => '__CODE__'])).replace('__CODE__', pending || '')"></span>
            </div>
        </section>
    @endif

    {{-- Caméra : code-barres ou QR code, avec la saisie à la main en secours. --}}
    <div x-cloak x-show="camera" x-transition.opacity.duration.100ms
         class="fixed inset-0 z-[80] flex items-end justify-center bg-scrim p-2 sm:items-center sm:p-4">
        <div class="absolute inset-0" aria-hidden="true" x-on:click="stopCamera()"></div>
        <div role="dialog" aria-modal="true" aria-labelledby="scan-camera-title" x-trap.noscroll="camera" x-on:keydown.escape.stop="stopCamera()"
             class="relative w-full max-w-[520px] overflow-hidden rounded-md bg-surface shadow-float">
            <div class="flex items-center justify-between gap-3 border-b border-line px-5 py-3">
                <h2 id="scan-camera-title" class="text-[17px] font-[650]">{{ __('shell::shell.scan.camera.title') }}</h2>
                <button type="button" x-on:click="stopCamera()" class="ng-press flex size-11 items-center justify-center rounded-sm text-ink-muted hover:bg-surface-sunken hover:text-ink">
                    <span class="sr-only">{{ __('shell::shell.scan.close') }}</span><x-ui.icon name="x" />
                </button>
            </div>
            <div class="relative aspect-[4/3] bg-chrome">
                <video x-ref="video" playsinline muted class="size-full object-cover"></video>
                <div x-show="! cameraError" class="pointer-events-none absolute inset-[14%_12%] rounded-md border-2 border-brand shadow-[0_0_0_100vmax_rgba(0,0,0,.35)]" aria-hidden="true">
                    <span class="absolute inset-x-3 top-1/2 h-0.5 -translate-y-1/2 bg-brand/80 motion-safe:animate-pulse"></span>
                </div>
                <p x-show="starting" class="absolute inset-x-0 bottom-3 text-center text-sm font-semibold text-on-chrome">{{ __('shell::shell.scan.camera.starting') }}</p>
                <p x-show="cameraError" x-text="cameraError" class="absolute inset-0 flex items-center justify-center p-6 text-center font-semibold text-on-chrome"></p>
            </div>
            <p class="px-5 pt-3 text-sm text-ink-muted">{{ __('shell::shell.scan.camera.hint') }}</p>
            <form x-on:submit.prevent="typed()" class="flex gap-2 p-4 pt-3">
                <label for="scan-manual" class="sr-only">{{ __('shell::shell.scan.camera.manual') }}</label>
                <input id="scan-manual" x-model="manual" data-scan-field type="text" autocomplete="off" autocapitalize="characters" spellcheck="false"
                       placeholder="{{ __('shell::shell.scan.camera.manual') }}"
                       class="h-11 min-w-0 flex-1 rounded-sm border border-line-control bg-surface px-3.5 text-[15px] uppercase placeholder:normal-case placeholder:text-ink-muted focus:border-ink focus:outline-none focus:ring-2 focus:ring-focus/30">
                <x-ui.button type="submit">{{ __('shell::shell.scan.camera.submit') }}</x-ui.button>
            </form>
        </div>
    </div>
</div>
