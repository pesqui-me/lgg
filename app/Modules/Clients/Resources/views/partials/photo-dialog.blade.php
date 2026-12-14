{{--
    Fenêtre de prise de photo. À placer dans un élément x-data="ngPhoto({...})" (resources/js/photo.js).
    $title : titre de la fenêtre. Le contenu est ignoré par Livewire : la caméra et les dessins
    restent en place pendant que le composant se met à jour.
--}}
@php($t = fn (string $key): string => __('clients::clients.photo.'.$key))
<div wire:ignore>
    <div x-show="isOpen" x-cloak x-transition.opacity.duration.150ms
         class="fixed inset-0 z-50 flex items-center justify-center bg-scrim p-3 sm:p-6"
         x-on:keydown.escape.window="isOpen && close()"
         x-on:keydown.space.window="if (isOpen && step === 'source' && tab === 'webcam' && stream && !['INPUT', 'SELECT', 'TEXTAREA', 'BUTTON'].includes($event.target.tagName)) { $event.preventDefault(); shoot(); }">
        <section x-ref="dialog" role="dialog" aria-modal="true" aria-labelledby="photo-title" x-trap.noscroll="isOpen"
                 data-relay-url="{{ route('clients.relay.open') }}" data-csrf="{{ csrf_token() }}"
                 class="flex max-h-[calc(100dvh-24px)] w-full max-w-[1060px] flex-col overflow-y-auto rounded-md bg-surface shadow-sheet sm:max-h-[calc(100dvh-48px)]">

            <header class="flex flex-wrap items-center gap-x-5 gap-y-3 py-4 pl-5 pr-3 sm:pl-6">
                <div class="min-w-0 flex-1 basis-64">
                    <h2 id="photo-title" class="text-[26px] font-extrabold leading-tight tracking-tight ng-condensed">{{ $title }}</h2>
                    <p class="mt-0.5 flex items-center gap-1.5 text-[13px] text-ink-muted"><x-ui.icon name="lock" :size="14" />{{ $t('private') }}</p>
                </div>
                <ol aria-label="{{ $t('steps_label') }}" class="flex gap-4">
                    @foreach (['take', 'check', 'crop'] as $i => $step)
                        <li class="flex items-center gap-2 text-[13px] font-semibold"
                            :class="{ 'text-ink': stepState({{ $i + 1 }}) === 'now', 'text-success': stepState({{ $i + 1 }}) === 'done', 'text-ink-muted': stepState({{ $i + 1 }}) === 'next' }"
                            :aria-current="stepState({{ $i + 1 }}) === 'now' ? 'step' : null">
                            <span class="flex size-6 items-center justify-center rounded-full border-2 text-xs font-bold"
                                  :class="{ 'border-brand bg-brand text-on-brand': stepState({{ $i + 1 }}) === 'now', 'border-success bg-success text-ink-inverse': stepState({{ $i + 1 }}) === 'done', 'border-line': stepState({{ $i + 1 }}) === 'next' }">{{ $i + 1 }}</span>
                            {{ $t('steps.'.$step) }}
                        </li>
                    @endforeach
                </ol>
                <button type="button" x-on:click="close()" class="ng-press flex size-11 items-center justify-center rounded-full hover:bg-surface-sunken">
                    <span class="sr-only">{{ $t('close') }}</span><x-ui.icon name="x" :size="22" />
                </button>
            </header>

            <div x-show="step !== 'crop'" role="tablist" aria-label="{{ $t('tabs_label') }}" class="flex gap-1 overflow-x-auto border-b border-line px-3 sm:px-4">
                <button type="button" role="tab" x-on:click="go('webcam')" :aria-selected="tab === 'webcam'"
                        class="flex h-11 shrink-0 items-center gap-2 border-b-[3px] px-4 text-[15px] font-semibold text-ink-muted hover:text-ink aria-selected:border-brand aria-selected:font-extrabold aria-selected:text-ink border-transparent">
                    <x-ui.icon name="camera" :size="18" />{{ $t('tabs.webcam') }}
                </button>
                <button type="button" role="tab" x-on:click="go('phone')" :aria-selected="tab === 'phone'"
                        class="flex h-11 shrink-0 items-center gap-2 border-b-[3px] px-4 text-[15px] font-semibold text-ink-muted hover:text-ink aria-selected:border-brand aria-selected:font-extrabold aria-selected:text-ink border-transparent">
                    <x-ui.icon name="smartphone" :size="18" />{{ $t('tabs.phone') }}
                </button>
                <button type="button" role="tab" x-on:click="go('file')" :aria-selected="tab === 'file'"
                        class="flex h-11 shrink-0 items-center gap-2 border-b-[3px] px-4 text-[15px] font-semibold text-ink-muted hover:text-ink aria-selected:border-brand aria-selected:font-extrabold aria-selected:text-ink border-transparent">
                    <x-ui.icon name="upload" :size="18" />{{ $t('tabs.file') }}
                </button>
            </div>

            <div class="flex flex-wrap gap-x-6 gap-y-5 p-5 sm:p-6">
                {{-- L'image : caméra en direct, fichier, photo prise ou cadre de recadrage. --}}
                <div class="min-w-0 flex-[999_1_480px]">
                    <div x-show="step === 'source' && tab === 'webcam'" class="relative aspect-[4/3] overflow-hidden rounded-sm bg-[#111]">
                        <video x-ref="video" playsinline muted class="absolute inset-0 size-full object-cover" :class="mirror && '-scale-x-100'"></video>
                        <template x-if="!cameraError">
                            <div>
                                <svg viewBox="0 0 400 300" aria-hidden="true" class="pointer-events-none absolute inset-0 size-full"><ellipse cx="200" cy="140" rx="80" ry="106" fill="none" stroke="rgba(244,242,236,.85)" stroke-width="2.5" stroke-dasharray="9 7"/></svg>
                                <span class="absolute left-3 top-3 inline-flex h-[30px] items-center gap-2 rounded-full bg-black/60 px-3 text-[13px] font-bold text-white"><span class="size-2 animate-pulse rounded-full bg-[#ff5a4e]"></span>{{ $t('live') }}</span>
                                <label x-show="cameras.length > 1" class="absolute right-3 top-3 inline-flex h-9 items-center gap-1.5 rounded-full bg-black/60 pl-3 pr-1 text-[13px] font-semibold text-white">
                                    <x-ui.icon name="camera" :size="16" /><span class="sr-only">{{ $t('camera') }}</span>
                                    <select x-on:change="switchCamera($event.target.value)" class="h-8 max-w-44 truncate rounded-full bg-transparent pr-2 text-white [&>option]:text-ink">
                                        <template x-for="c in cameras" :key="c.id"><option :value="c.id" :selected="c.id === cameraId" x-text="c.label"></option></template>
                                    </select>
                                </label>
                                <p class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/60 to-transparent px-4 pb-3 pt-7 text-center text-sm font-semibold text-white">{{ $t('guide') }}</p>
                            </div>
                        </template>
                        <template x-if="cameraError">
                            <div class="absolute inset-0 flex flex-col items-center justify-center gap-4 bg-surface-sunken p-6 text-center">
                                <x-ui.icon name="camera" :size="36" class="text-ink-muted" />
                                <p class="max-w-md text-[15px] font-semibold" x-show="cameraError === 'denied'">{{ $t('camera_denied') }}</p>
                                <p class="max-w-md text-[15px] font-semibold" x-show="cameraError === 'missing'">{{ $t('camera_missing') }}</p>
                                <p class="max-w-md text-[15px] font-semibold" x-show="cameraError === 'unsupported'">{{ $t('camera_unsupported') }}</p>
                                <div class="flex flex-wrap justify-center gap-2">
                                    <x-ui.button variant="secondary" x-on:click="startCamera()">{{ $t('retry') }}</x-ui.button>
                                    <x-ui.button variant="dark" x-on:click="go('file')"><x-ui.icon name="upload" :size="18" />{{ $t('tabs.file') }}</x-ui.button>
                                </div>
                            </div>
                        </template>
                    </div>

                    {{-- Téléphone d'un collègue : QR code d'un lien de 10 minutes, la photo arrive toute seule. --}}
                    <div x-show="step === 'source' && tab === 'phone'" class="flex aspect-[4/3] flex-col items-center justify-center gap-3 rounded-sm border border-line bg-ground p-5 text-center">
                        <div class="relative size-[min(56%,250px)] rounded-sm bg-white p-1.5 shadow-sm ring-1 ring-line">
                            <div x-ref="qr" role="img" aria-label="{{ $t('phone.qr_label') }}" class="size-full transition-opacity [&>svg]:size-full" :class="relayState === 'waiting' ? 'opacity-100' : 'opacity-10'"></div>
                            <div x-show="relayState === 'loading' || relayState === 'arriving'" class="absolute inset-0 flex items-center justify-center text-ink-muted">
                                <x-ui.icon name="loader-circle" :size="40" class="animate-spin" />
                            </div>
                            <div x-show="relayState === 'expired' || relayState === 'error'" class="absolute inset-0 flex flex-col items-center justify-center gap-3 p-4">
                                <x-ui.icon name="clock" :size="32" class="text-ink-muted" />
                                <x-ui.button variant="dark" x-on:click="startRelay()"><x-ui.icon name="refresh-cw" :size="18" />{{ $t('phone.renew') }}</x-ui.button>
                            </div>
                        </div>
                        <template x-if="relayState === 'waiting' || relayState === 'loading'">
                            <div class="grid gap-1">
                                <p class="flex items-center justify-center gap-2 text-[17px] font-extrabold"><span class="size-2.5 animate-pulse rounded-full bg-brand" aria-hidden="true"></span>{{ $t('phone.waiting') }}</p>
                                <p class="text-sm text-ink-muted" x-show="relay" x-text="relayClock(@js($t('phone.valid')))"></p>
                                <p class="text-sm font-semibold" x-show="relay?.label" x-text="@js($t('phone.for')).replace(':name', relay?.label ?? '')"></p>
                            </div>
                        </template>
                        <p x-show="relayState === 'arriving'" role="status" class="text-[17px] font-extrabold">{{ $t('phone.arriving') }}</p>
                        <div x-show="relayState === 'expired'" role="status" class="grid gap-1">
                            <p class="text-[17px] font-extrabold">{{ $t('phone.expired') }}</p>
                            <p class="text-sm text-ink-muted">{{ $t('phone.expired_body') }}</p>
                        </div>
                        <p x-show="relayState === 'error'" role="alert" class="max-w-sm text-sm font-semibold text-danger">{{ $t('phone.error') }}</p>
                    </div>

                    <div x-show="step === 'source' && tab === 'file'"
                         x-on:dragover.prevent x-on:drop.prevent="pick({ target: { files: $event.dataTransfer.files } })"
                         class="flex aspect-[4/3] flex-col items-center justify-center gap-3 rounded-sm border-2 border-dashed border-line-control bg-ground p-5 text-center">
                        <span class="flex size-16 items-center justify-center rounded-full bg-brand-soft text-brand-ink"><x-ui.icon name="upload" :size="28" /></span>
                        <p class="text-[19px] font-extrabold">{{ $t('drop') }}</p>
                        <p class="text-sm text-ink-muted">{{ $t('or') }}</p>
                        <label class="ng-press inline-flex h-12 cursor-pointer items-center rounded-sm bg-chrome px-5 text-[15px] font-bold text-on-chrome hover:bg-[#3a3a37] focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-focus">
                            {{ $t('choose') }}
                            <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" x-on:change="pick($event)">
                        </label>
                        <p class="text-[13px] text-ink-muted">{{ $t('file_hint') }}</p>
                    </div>

                    <div x-show="step === 'check'" class="relative aspect-[4/3] overflow-hidden rounded-sm bg-[#111]">
                        <canvas x-ref="shot" class="absolute inset-0 size-full object-contain" aria-label="{{ $t('shot') }}" role="img"></canvas>
                        <span class="absolute left-3 top-3 inline-flex h-[30px] items-center rounded-full bg-black/60 px-3 text-[13px] font-bold text-white" x-text="origin === 'file' ? @js($t('shot_file')) : origin === 'phone' ? @js($t('shot_phone')) : @js($t('shot'))"></span>
                    </div>

                    <div x-show="step === 'crop'">
                        <canvas x-ref="crop" tabindex="0" role="img" aria-label="{{ $t('crop_label') }}"
                                class="aspect-[4/3] w-full cursor-move touch-none rounded-sm bg-[#111]"
                                x-on:pointerdown="dragStart($event)" x-on:pointermove="dragMove($event)" x-on:pointerup="dragEnd()" x-on:pointercancel="dragEnd()"
                                x-on:keydown.arrow-left.prevent="nudge(-12, 0)" x-on:keydown.arrow-right.prevent="nudge(12, 0)"
                                x-on:keydown.arrow-up.prevent="nudge(0, -12)" x-on:keydown.arrow-down.prevent="nudge(0, 12)"></canvas>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <label for="photo-zoom" class="text-sm font-bold">{{ $t('zoom') }}</label>
                            <input id="photo-zoom" type="range" min="1" max="3" step="0.01" :value="zoom" x-on:input="setZoom($event.target.value)" class="h-11 min-w-40 flex-1 accent-[var(--ng-brand)]">
                            <span class="text-[13px] text-ink-muted">{{ $t('crop_hint') }}</span>
                        </div>
                    </div>
                </div>

                {{-- Les conseils, le verdict et les boutons de l'étape. --}}
                <aside class="flex min-w-0 flex-[1_1_280px] flex-col gap-3.5">
                    <template x-if="step === 'source' && tab === 'webcam' && !cameraError">
                        <div class="flex flex-1 flex-col gap-3.5">
                            <h3 class="text-[17px] font-extrabold">{{ $t('before') }}</h3>
                            <ul class="divide-y divide-line rounded-sm border border-line">
                                <li class="flex items-center gap-2.5 px-3.5 py-3"><x-ui.icon name="sun" :size="18" /><span class="flex-1">{{ $t('light') }}</span>
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-bold" :class="live.light === 'ok' ? 'bg-success-soft text-success' : live.light ? 'bg-warning-soft text-warning' : 'bg-surface-sunken text-ink-muted'"
                                          x-text="{ ok: @js($t('light_ok')), dark: @js($t('light_dark')), bright: @js($t('light_bright')) }[live.light] ?? '…'"></span></li>
                                <li class="flex items-center gap-2.5 px-3.5 py-3"><x-ui.icon name="focus" :size="18" /><span class="flex-1">{{ $t('sharp') }}</span>
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-bold" :class="live.sharp === 'ok' ? 'bg-success-soft text-success' : live.sharp ? 'bg-warning-soft text-warning' : 'bg-surface-sunken text-ink-muted'"
                                          x-text="{ ok: @js($t('sharp_ok')), blurry: @js($t('sharp_blurry')) }[live.sharp] ?? '…'"></span></li>
                            </ul>
                            <p class="text-sm text-ink-muted">{{ $t('auto_check') }}</p>
                            <div class="mt-auto grid gap-2">
                                <button type="button" data-photo-primary x-on:click="shoot()" :disabled="!stream" class="ng-press flex h-14 items-center justify-center gap-2.5 rounded-sm bg-brand text-[17px] font-extrabold text-on-brand hover:bg-brand-strong disabled:opacity-50">
                                    <x-ui.icon name="camera" :size="22" />{{ $t('shoot') }}
                                </button>
                                <p class="text-center text-[13px] text-ink-muted">{{ $t('shoot_hint') }}</p>
                                <x-ui.button variant="secondary" x-on:click="mirror = !mirror"><x-ui.icon name="flip-horizontal" :size="18" />{{ $t('mirror') }}</x-ui.button>
                            </div>
                        </div>
                    </template>

                    <template x-if="step === 'source' && tab === 'phone'">
                        <div class="flex flex-1 flex-col gap-4">
                            <div>
                                <h3 class="text-[17px] font-extrabold">{{ $t('phone.aside_title') }}</h3>
                                <p class="mt-1 text-sm text-ink-muted">{{ $t('phone.aside_body') }}</p>
                            </div>
                            <ol class="grid gap-3">
                                @foreach (['open', 'aim', 'shoot'] as $i => $key)
                                    <li class="flex items-start gap-3">
                                        <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-brand-soft text-sm font-extrabold text-brand-ink">{{ $i + 1 }}</span>
                                        <span class="pt-0.5 text-[15px] font-semibold">{{ $t('phone.steps.'.$key) }}</span>
                                    </li>
                                @endforeach
                            </ol>
                            <p class="mt-auto flex gap-2.5 rounded-sm bg-surface-sunken p-3.5 text-[13px] text-ink-muted"><x-ui.icon name="lock" :size="16" class="mt-0.5 shrink-0" />{{ $t('phone.note') }}</p>
                        </div>
                    </template>

                    <template x-if="step === 'source' && tab === 'file'">
                        <div class="grid gap-2">
                            <h3 class="text-[17px] font-extrabold">{{ $t('file_title') }}</h3>
                            <p class="text-sm text-ink-muted">{{ $t('file_intro') }}</p>
                        </div>
                    </template>

                    <p x-show="failed" role="alert" class="rounded-sm bg-danger-soft px-3.5 py-3 text-sm font-semibold text-danger"
                       x-text="{ small: @js($t('failed_small')), unreadable: @js($t('failed_unreadable')), upload: @js($t('failed_upload')) }[failed] ?? ''"></p>

                    <template x-if="step === 'check'">
                        <div class="flex flex-1 flex-col gap-3.5">
                            <div x-show="!good" role="alert" class="flex gap-3 rounded-sm border border-[#f3c27a] bg-warning-soft p-3.5">
                                <x-ui.icon name="circle-alert" :size="22" class="text-warning" />
                                <div>
                                    <p class="font-extrabold" x-text="quality.light === 'dark' ? @js($t('dark_title')) : quality.light === 'bright' ? @js($t('bright_title')) : @js($t('blurry_title'))"></p>
                                    <p class="mt-1 text-sm text-ink-muted" x-text="quality.light === 'dark' ? @js($t('dark_body')) : quality.light === 'bright' ? @js($t('bright_body')) : @js($t('blurry_body'))"></p>
                                </div>
                            </div>
                            <div x-show="good" role="status" class="flex gap-3 rounded-sm border border-[#a8d9bd] bg-success-soft p-3.5">
                                <x-ui.icon name="circle-check" :size="22" class="text-success" />
                                <div>
                                    <p class="font-extrabold">{{ $t('good_title') }}</p>
                                    <p class="mt-1 text-sm text-ink-muted">{{ $t('good_body') }}</p>
                                </div>
                            </div>
                            <div class="mt-auto grid gap-2">
                                <button type="button" data-photo-primary x-show="!good" x-on:click="retake()" class="ng-press h-14 rounded-sm bg-chrome text-[17px] font-extrabold text-on-chrome hover:bg-[#3a3a37]">{{ $t('retake') }}</button>
                                <x-ui.button variant="secondary" x-show="!good" x-on:click="keep()">{{ $t('keep_anyway') }}</x-ui.button>
                                <button type="button" data-photo-primary x-show="good" x-on:click="keep()" class="ng-press h-14 rounded-sm bg-brand text-[17px] font-extrabold text-on-brand hover:bg-brand-strong">{{ $t('continue') }}</button>
                                <x-ui.button variant="secondary" x-show="good" x-on:click="retake()">{{ $t('retake_short') }}</x-ui.button>
                            </div>
                        </div>
                    </template>

                    <template x-if="step === 'crop'">
                        <div class="flex flex-1 flex-col gap-3.5">
                            <h3 class="text-[17px] font-extrabold">{{ $t('preview') }}</h3>
                            <div class="flex items-end gap-5 rounded-sm border border-line bg-ground p-3.5">
                                <figure class="grid justify-items-center gap-1.5">
                                    <canvas x-ref="thumb" width="96" height="96" class="size-24 rounded-sm" aria-hidden="true"></canvas>
                                    <figcaption class="text-xs text-ink-muted">{{ $t('preview_card') }}</figcaption>
                                </figure>
                                <figure class="grid justify-items-center gap-1.5">
                                    <canvas x-ref="dot" width="80" height="80" class="size-10 rounded-full" aria-hidden="true"></canvas>
                                    <figcaption class="text-xs text-ink-muted">{{ $t('preview_list') }}</figcaption>
                                </figure>
                            </div>
                            <p class="text-[13px] text-ink-muted">{{ $t('weight') }}</p>
                            <div class="mt-auto grid gap-2">
                                <button type="button" data-photo-primary x-on:click="save()" :disabled="busy" class="ng-press relative h-14 overflow-hidden rounded-sm bg-brand text-[17px] font-extrabold text-on-brand hover:bg-brand-strong disabled:opacity-80">
                                    <span class="absolute inset-y-0 left-0 bg-brand-strong transition-[width]" :style="`width: ${busy ? progress : 0}%`" aria-hidden="true"></span>
                                    <span class="relative" x-text="busy ? @js($t('saving')) : @js($t('save'))"></span>
                                </button>
                                <x-ui.button variant="secondary" x-on:click="back()" ::disabled="busy">{{ $t('back') }}</x-ui.button>
                            </div>
                        </div>
                    </template>
                </aside>
            </div>
        </section>
    </div>
</div>
