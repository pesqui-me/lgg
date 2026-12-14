{{-- Cartes de membre : réglages d'impression à gauche, aperçu fidèle à droite (cotes en mm). --}}
@use('App\Modules\Clients\Support\CardSheet')
@php
    $c = fn (string $key, array $replace = []): string => __('clients::clients.cards.'.$key, $replace);
    $count = count($cards);
    $single = $count === 1 ? $cards[0] : null;
    $names = collect($cards)->take(4)->map(fn ($card) => $card->name)->implode(', ');
    $option = 'ng-press flex min-h-14 w-full items-center gap-3 rounded-sm border-2 bg-surface px-3 py-2 text-left hover:border-ink-muted';
    $ghost = 'ng-press inline-flex h-11 items-center justify-center gap-2 rounded-sm border border-line-control bg-surface px-3.5 text-[15px] font-semibold hover:border-ink';
    $round = 'ng-press flex size-11 items-center justify-center rounded-full border border-line-control bg-surface hover:border-ink disabled:opacity-40 disabled:pointer-events-none';
@endphp
<div class="grid gap-5"
     x-data="{
        format: @js($defaults['format']->value), photo: true, back: @js($defaults['format']->value === 'card'), backTouched: false,
        slot: {{ $defaults['slot'] }}, count: {{ $count }}, i: 0, page: 0, busy: false, wa: false, sent: [],
        get sheets() { return Math.max(1, Math.ceil((this.slot - 1 + this.count) / {{ CardSheet::PER_SHEET }})) },
        setFormat(f) { this.format = f; this.page = 0; if (! this.backTouched) this.back = f === 'card' },
        onPage(j) { return Math.floor((this.slot - 1 + j) / {{ CardSheet::PER_SHEET }}) === this.page },
        cell(j) { const p = (this.slot - 1 + j) % {{ CardSheet::PER_SHEET }}; return { left: @js(CardSheet::left(0)) + (p % 2) * @js(CardSheet::left(1) - CardSheet::left(0)) + 'mm', top: @js(CardSheet::top(0)) + Math.floor(p / 2) * @js(CardSheet::top(2) - CardSheet::top(0)) + 'mm' } },
        print() { this.busy = true; $wire.print(this.format, this.photo, this.format === 'sheet' ? this.slot : 1, this.back).finally(() => { this.busy = false }) },
     }"
     x-init="$el.querySelectorAll('[data-ng-qr]').forEach((el) => window.ngQrInto(el, el.dataset.ngQr))">

    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
        <div class="grid gap-1">
            <a href="{{ $single ? route('clients.show', $single->publicId) : route('clients.index') }}" wire:navigate class="inline-flex w-fit items-center gap-1 text-sm font-semibold text-ink-muted hover:text-ink">
                <x-ui.icon name="chevron-left" :size="16" />{{ $single ? $single->name : $c('back_list') }}
            </a>
            <h1 class="text-[32px] leading-none font-extrabold ng-condensed">{{ $c('title') }}</h1>
        </div>
        @if ($count > 0)
            <p class="max-w-[60ch] text-[15px] text-ink-muted">{{ trans_choice('clients::clients.cards.chosen', $count, ['count' => $count, 'names' => $names.($count > 4 ? '…' : '')]) }}</p>
        @endif
    </header>

    @if ($truncated)
        <p role="status" class="rounded-sm bg-warning-soft px-4 py-3 text-[15px] font-semibold text-warning">{{ $c('truncated', ['max' => \App\Modules\Clients\Queries\MemberCards::MAX]) }}</p>
    @endif

    @if ($count === 0)
        <section class="grid justify-items-start gap-3 rounded-md border border-line bg-surface p-6">
            <h2 class="text-xl font-extrabold">{{ $c('empty_title') }}</h2>
            <p class="max-w-[60ch] text-ink-muted">{{ $c('empty_body') }}</p>
            <a href="{{ route('clients.index') }}" wire:navigate class="{{ $ghost }}"><x-ui.icon name="users" :size="18" />{{ $c('back_list') }}</a>
        </section>
    @else
    <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(280px,360px)_minmax(0,1fr)]">
        {{-- Réglages --}}
        <section aria-label="{{ $c('settings') }}" class="grid grid-cols-1 gap-5 rounded-md border border-line bg-surface p-5 lg:sticky lg:top-20">
            <fieldset class="grid gap-2">
                <legend class="mb-2 text-[15px] font-extrabold">{{ $c('format') }}</legend>
                @foreach (['card' => 'id-card', 'sheet' => 'printer'] as $value => $icon)
                    <button type="button" x-on:click="setFormat('{{ $value }}')" x-bind:aria-pressed="format === '{{ $value }}'" class="{{ $option }}"
                            x-bind:class="format === '{{ $value }}' ? 'border-brand' : 'border-line'">
                        <x-ui.icon :name="$icon" :size="22" class="shrink-0" />
                        <span class="min-w-0">
                            <span class="block text-[15px] font-bold">{{ $c('formats.'.$value) }}</span>
                            <span class="block text-[13px] text-ink-muted">{{ $c('formats.'.$value.'_hint') }}</span>
                        </span>
                    </button>
                @endforeach
                @if ($defaults['remembered'] && $branch !== null)
                    <p class="text-[13px] text-ink-muted">{{ $c('remembered', ['branch' => $branch]) }}</p>
                @endif
            </fieldset>

            <div class="grid gap-3">
                <div class="flex items-center gap-3">
                    <span id="photo-l" class="flex-1 text-[15px] font-bold">{{ $c('photo') }}</span>
                    <button type="button" role="switch" x-bind:aria-checked="photo" aria-labelledby="photo-l" x-on:click="photo = ! photo"
                            class="ng-press flex h-8 w-14 shrink-0 rounded-full p-[3px] transition-colors" x-bind:class="photo ? 'justify-end bg-success' : 'justify-start bg-ink-muted'">
                        <span class="size-[26px] rounded-full bg-surface shadow"></span>
                    </button>
                </div>
                <div class="flex items-center gap-3">
                    <span class="flex-1">
                        <span id="back-l" class="block text-[15px] font-bold">{{ $c('back') }}</span>
                        <span class="block text-[13px] text-ink-muted" x-text="format === 'sheet' ? @js($c('back_sheet_hint')) : @js($c('back_card_hint'))"></span>
                    </span>
                    <button type="button" role="switch" x-bind:aria-checked="back" aria-labelledby="back-l" x-on:click="back = ! back; backTouched = true"
                            class="ng-press flex h-8 w-14 shrink-0 rounded-full p-[3px] transition-colors" x-bind:class="back ? 'justify-end bg-success' : 'justify-start bg-ink-muted'">
                        <span class="size-[26px] rounded-full bg-surface shadow"></span>
                    </button>
                </div>
            </div>

            <div x-show="format === 'sheet'" x-cloak class="grid gap-2">
                <p id="slot-l" class="text-[15px] font-bold">{{ $c('slot_title') }}</p>
                <div role="group" aria-labelledby="slot-l" class="flex items-center gap-3">
                    <button type="button" x-on:click="slot = Math.max(1, slot - 1); page = 0" x-bind:disabled="slot <= 1" class="{{ $round }}" aria-label="{{ $c('slot_down') }}"><x-ui.icon name="chevron-left" :size="20" /></button>
                    <span class="min-w-0 text-[15px]" x-html="@js($c('slot_start')).replace(':slot', '<strong>' + slot + '</strong>')"></span>
                    <button type="button" x-on:click="slot = Math.min({{ CardSheet::PER_SHEET }}, slot + 1); page = 0" x-bind:disabled="slot >= {{ CardSheet::PER_SHEET }}" class="{{ $round }}" aria-label="{{ $c('slot_up') }}"><x-ui.icon name="chevron-right" :size="20" /></button>
                </div>
                <p class="text-[13px] text-ink-muted">
                    @if ($defaults['after'] !== null)
                        {{ $c('slot_after', ['slot' => $defaults['after']]) }}
                    @else
                        {{ $c('slot_hint') }}
                    @endif
                </p>
            </div>

            <p class="rounded-sm bg-surface-sunken px-3 py-2.5 text-[13px] text-ink-muted">{{ $c('model_note') }}</p>

            <div class="grid gap-2">
                @error('print')
                    <p role="alert" class="rounded-sm bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ $message }}</p>
                @enderror
                <button type="button" x-on:click="print()" x-bind:disabled="busy"
                        class="ng-press flex h-14 items-center justify-center gap-2.5 rounded-sm bg-brand text-[17px] font-extrabold text-on-brand hover:bg-brand-strong disabled:opacity-70">
                    <x-ui.icon name="printer" :size="20" x-show="! busy" />
                    <x-ui.icon name="loader-circle" :size="20" class="animate-spin" x-show="busy" x-cloak />
                    {{ trans_choice('clients::clients.cards.print', $count, ['count' => $count]) }}
                </button>
                <p class="text-[13px] text-ink-muted">{{ $c('pdf_hint') }}</p>
                @if ($single)
                    @if ($single->whatsapp)
                        <a href="{{ $single->whatsapp }}" target="_blank" rel="noopener" x-on:click="$wire.sent(@js($single->publicId))" class="{{ $ghost }}">
                            <x-ui.icon name="message-circle" :size="18" />{{ $c('whatsapp_one', ['name' => $single->firstName]) }}
                        </a>
                    @else
                        <p class="flex items-center gap-2 text-[13px] text-ink-muted"><x-ui.icon name="message-circle" :size="16" />{{ $c('whatsapp_none') }}</p>
                    @endif
                @else
                    <button type="button" x-on:click="wa = true" class="{{ $ghost }}"><x-ui.icon name="message-circle" :size="18" />{{ $c('whatsapp_many') }}</button>
                @endif
            </div>
        </section>

        {{-- Aperçu --}}
        <section aria-label="{{ $c('preview') }}" class="grid min-w-0 justify-items-center gap-4 overflow-hidden rounded-md p-4 sm:p-6 bg-[repeating-linear-gradient(-12deg,var(--color-surface-sunken)_0_14px,var(--color-ground)_14px_28px)]">
            {{-- Carte PVC : recto et verso de la carte choisie --}}
            <div x-show="format === 'card'" class="grid w-full justify-items-center gap-4">
                @foreach ($cards as $j => $card)
                    <div wire:key="pvc-{{ $card->publicId }}" x-show="i === {{ $j }}" @if ($j > 0) x-cloak @endif class="flex flex-wrap items-start justify-center gap-6">
                        <figure class="grid justify-items-center gap-2">
                            <div class="overflow-hidden rounded-[14px] shadow-sheet [zoom:0.95] sm:[zoom:1.25]">
                                @include('clients::cards.face', ['card' => $card, 'brand' => $brand, 'side' => 'front', 'photo' => true, 'live' => true])
                            </div>
                            <figcaption class="text-[13px] text-ink-muted">{{ $c('front') }}</figcaption>
                        </figure>
                        <figure class="grid justify-items-center gap-2" x-show="back" x-transition.opacity>
                            <div class="overflow-hidden rounded-[14px] shadow-sheet [zoom:0.95]" wire:ignore>
                                @include('clients::cards.face', ['card' => $card, 'brand' => $brand, 'side' => 'back', 'photo' => true, 'live' => false])
                            </div>
                            <figcaption class="text-[13px] text-ink-muted">{{ $c('back_side') }}</figcaption>
                        </figure>
                    </div>
                @endforeach
                @if ($count > 1)
                    <div class="flex items-center gap-3">
                        <button type="button" x-on:click="i = (i + {{ $count - 1 }}) % {{ $count }}" class="{{ $round }}" aria-label="{{ $c('previous') }}"><x-ui.icon name="chevron-left" :size="20" /></button>
                        <span class="min-w-[12ch] text-center text-sm font-bold" aria-live="polite">
                            @foreach ($cards as $j => $card)
                                <span x-show="i === {{ $j }}" @if ($j > 0) x-cloak @endif>{{ $c('position', ['n' => $j + 1, 'count' => $count, 'name' => $card->name]) }}</span>
                            @endforeach
                        </span>
                        <button type="button" x-on:click="i = (i + 1) % {{ $count }}" class="{{ $round }}" aria-label="{{ $c('next') }}"><x-ui.icon name="chevron-right" :size="20" /></button>
                    </div>
                @endif
            </div>

            {{-- Planche A4 : la planche entière, emplacements déjà découpés barrés --}}
            <div x-show="format === 'sheet'" x-cloak class="grid w-full justify-items-center gap-3">
                <div class="relative h-[297mm] w-[210mm] shrink-0 bg-[#fff] shadow-sheet [zoom:0.42] sm:[zoom:0.6]" role="img"
                     x-bind:aria-label="@js($c('sheet_label')).replace(':page', page + 1).replace(':pages', sheets)">
                    @for ($p = 0; $p < CardSheet::PER_SHEET; $p++)
                        <div class="absolute h-[54mm] w-[85.6mm] border-[0.3mm] border-dashed border-[#d6d2c9]" style="left: {{ CardSheet::left($p) }}mm; top: {{ CardSheet::top($p) }}mm"
                             x-bind:class="page === 0 && {{ $p }} < slot - 1 ? 'bg-[repeating-linear-gradient(-45deg,#eeece7_0_3mm,#fff_3mm_6mm)]' : ''">
                            <span x-show="page === 0 && {{ $p }} < slot - 1" x-cloak class="flex h-full items-center justify-center text-[5mm] font-bold text-[#8b877e]">{{ $c('used') }}</span>
                        </div>
                    @endfor
                    @foreach ($cards as $j => $card)
                        <div wire:key="sheet-{{ $card->publicId }}" x-show="onPage({{ $j }})" class="absolute" x-bind:style="cell({{ $j }})">
                            @include('clients::cards.face', ['card' => $card, 'brand' => $brand, 'side' => 'front', 'photo' => true, 'live' => true])
                        </div>
                    @endforeach
                </div>
                <div class="flex items-center gap-3" x-show="sheets > 1">
                    <button type="button" x-on:click="page = Math.max(0, page - 1)" x-bind:disabled="page === 0" class="{{ $round }}" aria-label="{{ $c('previous_sheet') }}"><x-ui.icon name="chevron-left" :size="20" /></button>
                    <span class="min-w-[12ch] text-center text-sm font-bold" aria-live="polite" x-text="@js($c('sheet_position')).replace(':page', page + 1).replace(':pages', sheets)"></span>
                    <button type="button" x-on:click="page = Math.min(sheets - 1, page + 1)" x-bind:disabled="page >= sheets - 1" class="{{ $round }}" aria-label="{{ $c('next_sheet') }}"><x-ui.icon name="chevron-right" :size="20" /></button>
                </div>
                <p class="max-w-[60ch] text-center text-[13px] text-ink-muted" x-show="back">{{ $c('sheet_back_note') }}</p>
            </div>
        </section>
    </div>
    @endif

    {{-- Envoi WhatsApp à plusieurs clients : un bouton par client --}}
    @if ($count > 1)
        <div x-show="wa" x-cloak x-transition.opacity.duration.150ms class="fixed inset-0 z-40 flex items-end justify-center bg-scrim sm:items-center sm:p-6" x-on:keydown.escape.window="wa = false">
            <section role="dialog" aria-modal="true" aria-labelledby="wa-title" x-trap.noscroll="wa" class="flex max-h-[90dvh] w-full max-w-lg flex-col overflow-hidden rounded-t-lg bg-surface shadow-sheet sm:rounded-lg">
                <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
                    <div>
                        <h2 id="wa-title" class="text-xl font-extrabold">{{ $c('whatsapp_title') }}</h2>
                        <p class="mt-0.5 text-[13px] text-ink-muted">{{ $c('whatsapp_hint') }}</p>
                    </div>
                    <button type="button" x-on:click="wa = false" class="ng-press flex size-10 shrink-0 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ $c('close') }}"><x-ui.icon name="x" :size="20" /></button>
                </div>
                <ul class="divide-y divide-line overflow-y-auto">
                    @foreach ($cards as $card)
                        <li wire:key="wa-{{ $card->publicId }}" class="flex items-center gap-3 px-5 py-3">
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-semibold">{{ $card->name }}</span>
                                <span class="block truncate text-[13px] text-ink-muted">{{ $card->code }}</span>
                            </span>
                            @if ($card->whatsapp)
                                <a href="{{ $card->whatsapp }}" target="_blank" rel="noopener" x-on:click="if (! sent.includes(@js($card->publicId))) { sent.push(@js($card->publicId)); $wire.sent(@js($card->publicId)) }"
                                   class="ng-press inline-flex h-10 shrink-0 items-center gap-2 rounded-sm border border-line-control px-3 text-sm font-semibold hover:border-ink">
                                    <span x-show="! sent.includes(@js($card->publicId))" class="inline-flex items-center gap-2"><x-ui.icon name="message-circle" :size="17" />{{ $c('whatsapp_open') }}</span>
                                    <span x-show="sent.includes(@js($card->publicId))" x-cloak class="inline-flex items-center gap-2"><x-ui.icon name="check" :size="17" />{{ $c('whatsapp_opened') }}</span>
                                </a>
                            @else
                                <span class="shrink-0 text-[13px] font-semibold text-ink-muted">{{ $c('whatsapp_no_phone') }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div class="flex justify-end border-t border-line px-5 py-3">
                    <x-ui.button variant="ghost" x-on:click="wa = false">{{ $c('done') }}</x-ui.button>
                </div>
            </section>
        </div>
    @endif
</div>
