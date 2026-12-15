@php
    $p = fn (string $key, array $replace = []): string => __('catalog::catalog.promotions.'.$key, $replace);
    $field = 'h-12 w-full rounded-sm border border-line-control bg-surface px-3.5 text-[17px] font-medium text-ink placeholder:text-ink-muted focus:border-ink focus:outline-none disabled:bg-surface-sunken disabled:text-ink-muted';
    $label = 'mb-1.5 block text-[13px] font-bold tracking-wide text-ink';
    $hint = 'mt-1.5 text-[13px] text-ink-muted';
    $switch = 'group relative inline-flex h-7 w-12 shrink-0 cursor-pointer items-center rounded-full bg-line-control transition-colors aria-checked:bg-ink disabled:cursor-not-allowed disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink';
    $knob = 'pointer-events-none inline-block size-5 translate-x-1 rounded-full bg-white shadow-sm transition-transform group-aria-checked:translate-x-6';
    $seg = 'ng-press h-10 rounded-xs px-3.5 text-[14px] font-semibold';
    $bad = fn (string $f): bool => $errorField === $f;
    $newOnly = $who === 'new';
    $multi = count($branchNames) > 1;
@endphp
<div class="grid grid-cols-1 gap-5">
    <header class="flex flex-wrap items-end gap-x-5 gap-y-2">
        <div class="min-w-0">
            <a href="{{ route('catalog.offers') }}" wire:navigate class="text-[13px] font-semibold text-brand-ink hover:underline">{{ __('catalog::catalog.list.title') }}</a>
            <h1 class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[34px] font-extrabold leading-none tracking-tight ng-condensed">
                {{ $row !== null ? $row['name'] : $p('new') }}
                @if ($row !== null)
                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 font-sans text-[13px] font-bold tracking-normal {{ $row['tone'] }}"><span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ $row['stateLabel'] }}</span>
                @endif
            </h1>
            <p class="mt-1 text-[13px] text-ink-muted">{{ $row !== null ? $row['line'] : $p('intro') }}</p>
        </div>
    </header>

    @if ($closed)
        {{-- Finie ou arrêtée : elle reste dans l'historique, on ne la modifie plus. --}}
        <section class="flex max-w-[46rem] items-start gap-4 rounded-md border border-line bg-surface p-6">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-sm bg-surface-sunken text-ink-muted"><x-ui.icon name="archive" :size="22" /></span>
            <div class="min-w-0">
                <h2 class="text-2xl font-extrabold tracking-tight ng-condensed">{{ $p('closed_title') }}</h2>
                <p class="mt-1 text-[15px] text-ink-muted">{{ $p('closed_text') }}</p>
                <div class="mt-4"><x-ui.button variant="secondary" :href="route('catalog.promotions')" wire:navigate class="h-11">{{ $p('all') }}</x-ui.button></div>
            </div>
        </section>
    @elseif ($doneText !== null)
        <section role="status" class="flex max-w-[46rem] items-start gap-4 rounded-md border border-success/30 bg-success-soft p-6">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-sm bg-success text-white"><x-ui.icon name="check" :size="22" :stroke="2.5" /></span>
            <div class="min-w-0">
                <h2 class="text-2xl font-extrabold tracking-tight ng-condensed">{{ $doneText['title'] }}</h2>
                <p class="mt-1 text-[15px]">{{ $doneText['text'] }}</p>
                <div class="mt-4 flex flex-wrap gap-2.5">
                    <x-ui.button :href="route('catalog.offers')" wire:navigate class="h-11">{{ $p('back_to_offers') }}</x-ui.button>
                    <x-ui.button variant="secondary" wire:click="edit" class="h-11"><x-ui.icon name="pencil" :size="16" />{{ $p('edit') }}</x-ui.button>
                </div>
            </div>
        </section>
    @else
        <div class="grid grid-cols-1 items-start gap-5 xl:grid-cols-[minmax(0,1fr)_23rem]">
            <section class="grid grid-cols-1 gap-6 rounded-md border border-line bg-surface p-5 sm:p-6">
                <p class="flex items-start gap-2 rounded-sm bg-surface-sunken px-3.5 py-2.5 text-[13px] text-ink-muted"><x-ui.icon name="shield" :size="15" class="mt-0.5 shrink-0" />{{ $p('who_sets') }}</p>

                <div>
                    <label for="f-name" class="{{ $label }}">{{ $p('name') }}</label>
                    <input id="f-name" wire:model.live.debounce.300ms="name" maxlength="60" placeholder="{{ $p('name_hint') }}" autocomplete="off" @class([$field, 'border-danger' => $bad('name')])>
                    <p class="{{ $hint }}">{{ $p('name_help') }}</p>
                </div>

                <div>
                    <p class="{{ $label }}">{{ $p('prices') }}</p>
                    <div @class(['grid grid-cols-1 gap-2', 'rounded-sm ring-2 ring-danger/60 ring-offset-2' => $bad('durations')])>
                        @forelse ($groups as $g)
                            <div wire:key="g-{{ $g['publicId'] }}" class="flex flex-wrap items-center gap-2 rounded-sm border border-line px-3 py-2.5">
                                <button type="button" wire:click="toggleOffer('{{ $g['publicId'] }}')" aria-pressed="{{ $g['all'] ? 'true' : 'false' }}" class="ng-press mr-1 inline-flex min-w-0 items-center gap-2 rounded-xs py-1 pr-2 text-left text-[15px] font-bold hover:bg-surface-sunken">
                                    <x-ui.icon :name="$g['icon']" :size="16" class="shrink-0 text-ink-muted" />
                                    <span class="truncate">{{ $g['name'] }}</span>
                                    @if ($g['draft'])<span class="rounded-full bg-surface-sunken px-2 text-[11px] font-bold text-ink-muted">{{ __('catalog::catalog.status.draft') }}</span>@endif
                                </button>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($g['items'] as $it)
                                        <button type="button" wire:key="d-{{ $it['publicId'] }}" wire:click="toggle('{{ $it['publicId'] }}')" aria-pressed="{{ $it['on'] ? 'true' : 'false' }}" title="{{ $it['price'] ?? __('catalog::catalog.list.not_priced') }}"
                                                @class(['ng-press inline-flex h-9 items-center gap-1.5 rounded-full border px-3 text-[14px] font-semibold whitespace-nowrap', 'border-ink bg-ink text-ink-inverse' => $it['on'], 'border-line-control bg-surface hover:border-ink' => ! $it['on']])>
                                            @if ($it['on'])<x-ui.icon name="check" :size="14" :stroke="2.5" />@endif{{ $it['label'] }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            <p class="text-[14px] text-ink-muted">{{ $p('no_offers') }}</p>
                        @endforelse
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-x-6 gap-y-5 md:grid-cols-2">
                    <div>
                        <p class="{{ $label }}">{{ $p('discount') }}</p>
                        <div class="flex flex-wrap items-center gap-2.5">
                            <div role="group" aria-label="{{ $p('discount') }}" class="inline-flex rounded-sm border border-line-control bg-surface p-0.5">
                                <button type="button" wire:click="pickDiscount('percent')" aria-pressed="{{ $discount === 'percent' ? 'true' : 'false' }}" @class([$seg, 'bg-ink text-ink-inverse' => $discount === 'percent', 'hover:bg-surface-sunken' => $discount !== 'percent'])>%</button>
                                <button type="button" wire:click="pickDiscount('amount')" aria-pressed="{{ $discount === 'amount' ? 'true' : 'false' }}" @class([$seg, 'bg-ink text-ink-inverse' => $discount === 'amount', 'hover:bg-surface-sunken' => $discount !== 'amount'])>{{ $p('amount') }}</button>
                            </div>
                            <label class="relative block w-36">
                                <span class="sr-only">{{ $p('discount_value') }}</span>
                                <input wire:model.live.debounce.300ms="value" inputmode="decimal" autocomplete="off" placeholder="{{ $discount === 'percent' ? '20' : '5 000' }}"
                                       @class([$field, 'pr-14 text-right tabular-nums', 'border-danger' => $bad('value')])>
                                <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-[14px] font-bold text-ink-muted">{{ $discount === 'percent' ? '%' : $currency }}</span>
                            </label>
                        </div>
                    </div>
                    <div>
                        <p class="{{ $label }}">{{ $p('dates') }}</p>
                        <div class="flex flex-wrap items-center gap-2">
                            <label class="sr-only" for="f-from">{{ $p('from') }}</label>
                            <input id="f-from" type="date" wire:model.live="from" @class([$field, 'w-auto min-w-0 flex-1 text-[15px]', 'border-danger' => $bad('dates')])>
                            <span class="text-[14px] text-ink-muted">{{ $p('to_word') }}</span>
                            <label class="sr-only" for="f-to">{{ $p('to') }}</label>
                            <input id="f-to" type="date" wire:model.live="to" @class([$field, 'w-auto min-w-0 flex-1 text-[15px]', 'border-danger' => $bad('dates')])>
                        </div>
                    </div>
                </div>
                <p class="-mt-3 text-[13px] text-ink-muted">{{ $p('dates_help') }}</p>

                @if ($warning !== null)
                    <p role="status" @class(['flex items-start gap-2 rounded-sm px-3.5 py-2.5 text-[14px] font-semibold', 'bg-danger-soft text-danger' => $warning['bad'], 'bg-warning-soft text-warning' => ! $warning['bad']])>
                        <x-ui.icon :name="$warning['bad'] ? 'circle-alert' : 'info'" :size="16" class="mt-0.5 shrink-0" />{{ $warning['text'] }}
                    </p>
                @endif

                <div>
                    <p class="{{ $label }}">{{ $p('who') }}</p>
                    <div role="group" aria-label="{{ $p('who') }}" class="inline-flex rounded-sm border border-line-control bg-surface p-0.5">
                        <button type="button" wire:click="pickWho('all')" aria-pressed="{{ $newOnly ? 'false' : 'true' }}" @class([$seg, 'bg-ink text-ink-inverse' => ! $newOnly, 'hover:bg-surface-sunken' => $newOnly])>{{ $p('who_all') }}</button>
                        <button type="button" wire:click="pickWho('new')" aria-pressed="{{ $newOnly ? 'true' : 'false' }}" @class([$seg, 'bg-ink text-ink-inverse' => $newOnly, 'hover:bg-surface-sunken' => ! $newOnly])>{{ $p('who_new') }}</button>
                    </div>
                    <p class="{{ $hint }}">{{ $newOnly ? $p('who_new_hint') : $p('who_all_hint') }}</p>
                </div>

                @if ($multi)
                    <div>
                        <p class="{{ $label }}">{{ $p('branches') }}</p>
                        <div role="group" aria-label="{{ $p('branches') }}" @class(['flex flex-wrap gap-2', 'rounded-sm ring-2 ring-danger/60 ring-offset-2' => $bad('branches')])>
                            @foreach ($branchNames as $id => $branchName)
                                @php($on = in_array($id, $branches, true))
                                <button type="button" wire:key="b-{{ $id }}" wire:click="toggleBranch({{ $id }})" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                        @class(['ng-press inline-flex h-11 items-center gap-2 rounded-full border px-4 text-[15px] font-semibold', 'border-ink bg-ink text-ink-inverse' => $on, 'border-line-control bg-surface hover:border-ink' => ! $on])>
                                    @if ($on)<x-ui.icon name="check" :size="16" :stroke="2.5" />@endif{{ $branchName }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div @class(['grid divide-y divide-line rounded-sm border border-line', 'ring-2 ring-danger/60 ring-offset-2' => $bad('channels') || $bad('code') || $bad('limit')])>
                    <div class="flex items-start gap-3.5 p-4">
                        <button type="button" role="switch" id="f-desk" aria-checked="{{ $atDesk ? 'true' : 'false' }}" wire:click="$toggle('atDesk')" class="{{ $switch }} mt-0.5"><span class="{{ $knob }}"></span></button>
                        <label for="f-desk" class="cursor-pointer"><span class="block text-[15px] font-bold">{{ $p('at_desk') }}</span><span class="block text-[13px] text-ink-muted">{{ $p('at_desk_hint') }}</span></label>
                    </div>
                    <div class="flex items-start gap-3.5 p-4">
                        <button type="button" role="switch" id="f-site" aria-checked="{{ $onSite ? 'true' : 'false' }}" wire:click="$toggle('onSite')" class="{{ $switch }} mt-0.5"><span class="{{ $knob }}"></span></button>
                        <label for="f-site" class="cursor-pointer"><span class="block text-[15px] font-bold">{{ $p('on_site') }}</span><span class="block text-[13px] text-ink-muted">{{ $newOnly && $onSite ? $p('on_site_new') : $p('on_site_hint') }}</span></label>
                    </div>
                    <div class="flex items-start gap-3.5 p-4">
                        <button type="button" role="switch" id="f-code-on" aria-checked="{{ $codeOn ? 'true' : 'false' }}" wire:click="$toggle('codeOn')" class="{{ $switch }} mt-0.5"><span class="{{ $knob }}"></span></button>
                        <div class="min-w-0 flex-1">
                            <label for="f-code-on" class="cursor-pointer"><span class="block text-[15px] font-bold">{{ $p('with_code') }}</span><span class="block text-[13px] text-ink-muted">{{ $p('with_code_hint') }}</span></label>
                            @if ($codeOn)
                                <label class="mt-2.5 block max-w-[16rem]">
                                    <span class="sr-only">{{ $p('code') }}</span>
                                    <input wire:model.live.debounce.400ms="code" maxlength="30" placeholder="NOEL26" autocomplete="off" autocapitalize="characters" spellcheck="false"
                                           @class([$field, 'h-11 font-mono uppercase', 'border-danger' => $bad('code')])>
                                </label>
                            @endif
                        </div>
                    </div>
                    <div class="flex items-start gap-3.5 p-4">
                        <button type="button" role="switch" id="f-limit-on" aria-checked="{{ $limitOn ? 'true' : 'false' }}" wire:click="$toggle('limitOn')" class="{{ $switch }} mt-0.5"><span class="{{ $knob }}"></span></button>
                        <div class="min-w-0 flex-1">
                            <label for="f-limit-on" class="cursor-pointer"><span class="block text-[15px] font-bold">{{ $p('limit') }}</span><span class="block text-[13px] text-ink-muted">{{ $p('limit_hint') }}</span></label>
                            @if ($limitOn)
                                <label class="mt-2.5 flex items-center gap-2.5 text-[14px] text-ink-muted">
                                    <span class="block w-24 shrink-0"><input wire:model.live.debounce.400ms="limit" inputmode="numeric" placeholder="50" autocomplete="off" @class([$field, 'text-right tabular-nums', 'border-danger' => $bad('limit')])></span>
                                    {{ $p('limit_after') }}
                                </label>
                            @endif
                        </div>
                    </div>
                    @if ($feeOption)
                        <div class="flex items-start gap-3.5 p-4">
                            <button type="button" role="switch" id="f-fee" aria-checked="{{ $waivesFee ? 'true' : 'false' }}" wire:click="$toggle('waivesFee')" class="{{ $switch }} mt-0.5"><span class="{{ $knob }}"></span></button>
                            <label for="f-fee" class="cursor-pointer"><span class="block text-[15px] font-bold">{{ $p('waives_fee') }}</span><span class="block text-[13px] text-ink-muted">{{ $p('waives_fee_hint') }}</span></label>
                        </div>
                    @endif
                </div>

                @if ($error !== '')
                    <p role="alert" class="flex items-center gap-2 rounded-sm border border-danger/40 bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="18" />{{ $error }}</p>
                @endif

                <footer class="flex flex-wrap items-center gap-2.5 border-t border-line pt-4">
                    @if ($canStop)
                        <div x-data="{ confirm: false }" class="flex flex-wrap items-center gap-2">
                            <button type="button" x-show="! confirm" x-on:click="confirm = true" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm px-3 text-[14px] font-semibold text-danger hover:bg-danger-soft"><x-ui.icon name="circle-x" :size="16" />{{ $p('stop') }}</button>
                            <span x-show="confirm" x-cloak class="text-[14px] font-semibold">{{ $p('stop_confirm') }}</span>
                            <button type="button" x-show="confirm" x-cloak wire:click="stop" class="ng-press h-10 rounded-sm bg-danger px-3.5 text-[14px] font-bold text-white">{{ $p('stop_yes') }}</button>
                            <button type="button" x-show="confirm" x-cloak x-on:click="confirm = false" class="ng-press h-10 rounded-sm px-3 text-[14px] font-semibold hover:bg-surface-sunken">{{ $p('cancel') }}</button>
                        </div>
                    @endif
                    <div class="ml-auto flex flex-wrap gap-2.5">
                        <x-ui.button variant="ghost" :href="route('catalog.offers')" wire:navigate class="h-12">{{ $p('cancel') }}</x-ui.button>
                        <x-ui.button class="h-12" wire:click="save" wire:loading.attr="disabled" wire:target="save"><x-ui.icon :name="$later ? 'calendar' : 'check'" :size="18" :stroke="2.25" />{{ $launch }}</x-ui.button>
                    </div>
                </footer>
            </section>

            {{-- Ce que voit le client, et pourquoi rien ne se cumule --}}
            <aside class="grid grid-cols-1 gap-3 xl:sticky xl:top-20" aria-label="{{ $p('preview') }}">
                <p class="text-[12px] font-bold uppercase tracking-[.06em] text-ink-muted">{{ $p('preview_of', ['branch' => $previewBranch]) }}</p>
                <div class="rounded-md border border-line bg-surface p-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="min-w-0 truncate text-[18px] font-extrabold">{{ trim($name) !== '' ? $name : $p('name_hint') }}</p>
                        @if ($badge !== '')
                            <span class="inline-flex items-center gap-1 rounded-full bg-brand px-2.5 py-0.5 text-[12px] font-bold text-on-brand"><x-ui.icon name="percent" :size="12" />{{ $badge }}</span>
                        @endif
                    </div>
                    <ul class="mt-3 grid grid-cols-1 border-t border-line/70">
                        @forelse ($preview as $line)
                            <li class="flex items-center gap-3 border-b border-line/50 py-2">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[14px] font-bold">{{ $line['label'] }}</p>
                                    @if ($line['sub'] !== '')<p class="text-[12px] text-ink-muted">{{ $line['sub'] }}</p>@endif
                                </div>
                                <div class="shrink-0 text-right">
                                    @if ($line['was'] !== '')<p class="text-[12px] text-ink-muted line-through tabular-nums">{{ $line['was'] }}</p>@endif
                                    <p @class(['text-[16px] font-extrabold tabular-nums', 'text-brand-ink' => $line['was'] !== ''])>{{ $line['now'] }}</p>
                                </div>
                            </li>
                        @empty
                            <li class="py-3 text-[13px] text-ink-muted">{{ __('catalog::catalog.errors.promo_prices_required') }}</li>
                        @endforelse
                    </ul>
                </div>

                <div class="rounded-md bg-ink p-4 text-ink-inverse">
                    <p class="flex items-center gap-2 text-[15px] font-extrabold"><x-ui.icon name="shield" :size="16" />{{ $p('stack_title') }}</p>
                    @if ($stack !== null)
                        <p class="mt-2 text-[13px] text-white/75">{{ $stack['intro'] }}</p>
                        <dl class="mt-2 grid grid-cols-[1fr_auto] gap-x-3 gap-y-1 text-[14px]">
                            @foreach ($stack['rows'] as $s)
                                <dt @class(['min-w-0', 'font-extrabold text-white' => $s['win'], 'text-white/70' => ! $s['win']])>{{ $s['k'] }}</dt>
                                <dd @class(['text-right tabular-nums', 'font-extrabold text-white' => $s['win'], 'text-white/70' => ! $s['win']])>{{ $s['v'] }}</dd>
                            @endforeach
                        </dl>
                        <p class="mt-2.5 border-t border-white/15 pt-2.5 text-[13px] font-semibold">{{ $stack['out'] }}</p>
                    @else
                        <p class="mt-2 text-[13px] text-white/75">{{ $p('stack_none') }}</p>
                    @endif
                </div>

                <p class="px-1 text-[13px] text-ink-muted">{{ $summary }}</p>
            </aside>
        </div>
    @endif
</div>
