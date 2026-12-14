{{-- Fiche client, colonne de droite : les accords du client, datés. --}}
@php
    $a = fn (string $key, array $replace = []): string => __('clients::clients.consents.'.$key, $replace);
@endphp
<section id="accords" aria-labelledby="consents-title" class="scroll-mt-24 rounded-md border border-line bg-surface p-4 sm:p-5">
    <div class="flex items-baseline justify-between gap-3">
        <h2 id="consents-title" class="text-lg font-extrabold">{{ $a('title') }}</h2>
        <span class="text-[13px] text-ink-muted">{{ $a('dated') }}</span>
    </div>
    <ul class="mt-2 grid divide-y divide-line">
        @foreach ($rows as $row)
            @php
                $kind = $row['kind']->value;
            @endphp
            <li wire:key="consent-{{ $kind }}" class="flex items-center gap-3 py-2.5">
                <x-ui.icon :name="$row['kind']->icon()" :size="18" class="shrink-0 text-ink-muted" />
                <div class="min-w-0 flex-1">
                    <p id="consent-{{ $kind }}" class="text-[14px] font-semibold leading-tight">{{ $a('kinds.'.$kind) }}</p>
                    <p class="text-[13px] leading-snug text-ink-muted">{{ $row['detail'] }}</p>
                </div>
                @if ($active)
                    {{-- L'interrupteur bascule tout de suite ; la réponse du serveur remet l'état vrai. --}}
                    <button type="button" role="switch" aria-checked="{{ $row['granted'] ? 'true' : 'false' }}" aria-labelledby="consent-{{ $kind }}"
                            x-on:click="$el.setAttribute('aria-checked', $el.getAttribute('aria-checked') === 'true' ? 'false' : 'true')"
                            wire:click="toggle('{{ $kind }}')" wire:loading.attr="disabled" wire:target="toggle('{{ $kind }}')"
                            class="ng-press group relative h-8 w-14 shrink-0 rounded-full bg-surface-sunken ring-1 ring-line-control transition-colors ring-inset disabled:cursor-progress aria-checked:bg-success aria-checked:ring-0">
                        <span aria-hidden="true" class="absolute top-1 left-1 size-6 rounded-full bg-surface shadow-float transition-[left] group-aria-checked:left-7"></span>
                    </button>
                @else
                    <span class="text-[13px] font-semibold {{ $row['granted'] ? 'text-success' : 'text-ink-muted' }}">{{ $row['granted'] ? $a('on') : $a('off') }}</span>
                @endif
            </li>
        @endforeach
    </ul>
</section>
