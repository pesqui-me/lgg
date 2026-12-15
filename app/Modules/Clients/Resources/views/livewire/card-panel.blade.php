{{-- Fiche client, colonne de droite : la carte de membre. --}}
@php
    $c = fn (string $key, array $replace = []): string => __('clients::clients.cards.'.$key, $replace);
    $action = 'ng-press inline-flex h-10 items-center gap-2 rounded-sm border border-line-control bg-surface px-3 text-sm font-semibold hover:border-ink';
@endphp
<section id="carte" aria-labelledby="card-title" class="scroll-mt-24 rounded-md border border-line bg-surface p-4 sm:p-5">
    <div class="flex items-start gap-4">
        <div aria-hidden="true" class="w-fit shrink-0 overflow-hidden rounded-[6px] border border-line shadow-[0_6px_14px_-8px_rgba(29,29,27,.55)] [zoom:0.36]">
            @include('clients::cards.face', ['card' => $card, 'brand' => $brand, 'side' => 'front', 'photo' => true, 'live' => false])
        </div>
        <div class="min-w-0 flex-1">
            <h2 id="card-title" class="text-lg font-extrabold">{{ $c('panel_title') }}</h2>
            <p class="text-[13px] text-ink-muted">{{ $card->convention === null ? $c('model_club') : $c('model_convention', ['name' => $card->convention]) }}</p>
            <p class="mt-1 text-[13px] {{ $card->lastMethod === null ? 'font-semibold text-warning' : 'text-ink-muted' }}">
                @if ($card->lastMethod === null)
                    {{ $c('never') }}
                @else
                    {{ $c('last.'.$card->lastMethod->value, ['date' => $date]) }}
                @endif
            </p>
        </div>
    </div>
    @if ($active)
        @if ($renewed || $stale !== null)
            <p role="status" class="mt-3 flex items-start gap-2 rounded-sm bg-warning-soft px-3 py-2 text-[13px] leading-snug text-ink">
                <x-ui.icon name="refresh-cw" :size="16" class="mt-0.5 shrink-0 text-warning" />
                <span>{{ $renewed ? $c('renew_done') : $c('renew_stale', ['date' => $stale]) }}</span>
            </p>
        @endif
        <div class="mt-3 flex flex-wrap gap-2" x-data="{ ask: false }">
            <a href="{{ route('clients.cards', ['c' => $card->publicId]) }}" wire:navigate class="{{ $action }}"><x-ui.icon name="printer" :size="17" />{{ $c('panel_print') }}</a>
            @if ($card->whatsapp)
                <a href="{{ $card->whatsapp }}" target="_blank" rel="noopener" wire:click="sent" class="{{ $action }}"><x-ui.icon name="message-circle" :size="17" />{{ $c('panel_whatsapp') }}</a>
            @endif
            <button type="button" class="ng-press inline-flex h-10 items-center gap-2 rounded-sm px-2 text-sm font-semibold text-ink-muted hover:text-ink" x-on:click="ask = true" x-show="! ask" aria-controls="card-renew">
                <x-ui.icon name="refresh-cw" :size="16" />{{ $c('renew') }}
            </button>
            <div id="card-renew" x-cloak x-show="ask" x-transition.opacity.duration.150ms class="grid w-full gap-2 rounded-sm border border-line-control bg-surface-sunken p-3">
                <p class="text-[13px] leading-snug">{{ $c('renew_confirm') }}</p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="renew" x-on:click="ask = false" class="ng-press inline-flex h-10 items-center gap-2 rounded-sm bg-ink px-3 text-sm font-semibold text-surface">{{ $c('renew_go') }}</button>
                    <button type="button" x-on:click="ask = false" class="ng-press inline-flex h-10 items-center rounded-sm px-3 text-sm font-semibold text-ink-muted hover:text-ink">{{ $c('renew_keep') }}</button>
                </div>
            </div>
        </div>
    @endif
</section>
