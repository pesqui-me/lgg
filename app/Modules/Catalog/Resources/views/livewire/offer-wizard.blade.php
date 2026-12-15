@php
    $w = fn (string $key, array $replace = []): string => __('catalog::catalog.wizard.'.$key, $replace);
    $field = 'h-12 w-full rounded-sm border border-line-control bg-surface px-3.5 text-[17px] font-medium text-ink placeholder:text-ink-muted focus:border-ink focus:outline-none disabled:bg-surface-sunken disabled:text-ink-muted';
    $label = 'mb-1.5 block text-[13px] font-bold tracking-wide text-ink';
    $hint = 'mt-1.5 text-[13px] text-ink-muted';
    $switch = 'group relative inline-flex h-7 w-12 shrink-0 cursor-pointer items-center rounded-full bg-line-control transition-colors aria-checked:bg-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink';
    $knob = 'pointer-events-none inline-block size-5 translate-x-1 rounded-full bg-white shadow-sm transition-transform group-aria-checked:translate-x-6';
    $tones = [
        'membership' => 'bg-ink text-ink-inverse',
        'pass' => 'bg-brand-soft text-brand-ink',
        'single' => 'bg-surface-sunken text-ink',
        'trial' => 'bg-success-soft text-success',
    ];
    $steps = [1 => $w('step_kind'), 2 => $w('step_prices'), 3 => $w('step_rules')];
    $first = $editing ? 2 : 1;
    $multi = count($branchNames) > 1;
    $several = $kindEnum?->hasSeveralDurations() ?? false;
@endphp
<div class="grid gap-5">
    <header class="flex flex-wrap items-end gap-x-6 gap-y-3">
        <div class="min-w-0">
            @if ($editing)
                <a href="{{ route('catalog.offers.show', $offerId) }}" wire:navigate class="text-[13px] font-semibold text-brand-ink hover:underline">{{ $w('back_to_offer') }}</a>
            @else
                <a href="{{ route('catalog.offers') }}" wire:navigate class="text-[13px] font-semibold text-brand-ink hover:underline">{{ __('catalog::catalog.list.title') }}</a>
            @endif
            <h1 class="text-[34px] font-extrabold leading-none tracking-tight ng-condensed">{{ $title }}</h1>
        </div>
        @if ($step < 4)
            <ol class="flex flex-wrap items-center gap-1.5 text-[14px] font-semibold" aria-label="{{ $w('steps') }}">
                @foreach ($steps as $n => $stepName)
                    @continue($n < $first)
                    @php($state = $n < $step ? 'done' : ($n === $step ? 'now' : 'next'))
                    <li class="flex items-center gap-1.5" wire:key="step-{{ $n }}">
                        @if ($n > $first)<span class="h-px w-5 bg-line-control" aria-hidden="true"></span>@endif
                        <button type="button" wire:click="goTo({{ $n }})" @disabled($state !== 'done') @if ($state === 'now') aria-current="step" @endif
                                @class([
                                    'flex h-9 items-center gap-2 rounded-full border pl-1 pr-3 whitespace-nowrap',
                                    'ng-press border-transparent hover:bg-surface-sunken' => $state === 'done',
                                    'border-ink bg-surface' => $state === 'now',
                                    'border-transparent text-ink-muted' => $state === 'next',
                                ])>
                            <span @class([
                                'flex size-7 items-center justify-center rounded-full text-[13px] font-extrabold',
                                'bg-success text-ink-inverse' => $state === 'done',
                                'bg-ink text-ink-inverse' => $state === 'now',
                                'bg-surface-sunken' => $state === 'next',
                            ])>
                                @if ($state === 'done')<x-ui.icon name="check" :size="15" :stroke="2.5" />@else{{ $n - $first + 1 }}@endif
                            </span>
                            {{ $stepName }}
                        </button>
                    </li>
                @endforeach
            </ol>
        @endif
    </header>

    @if ($step === 4 && $done)
        <section class="flex max-w-[46rem] flex-col gap-5 rounded-md border border-line bg-surface p-6 sm:p-8" aria-live="polite">
            <div class="flex items-start gap-4">
                <span @class(['flex size-12 shrink-0 items-center justify-center rounded-full', 'bg-success-soft text-success' => $done['status'] === 'on_sale', 'bg-surface-sunken text-ink' => $done['status'] !== 'on_sale'])>
                    <x-ui.icon :name="$done['status'] === 'on_sale' ? 'circle-check' : 'file-pen-line'" :size="26" />
                </span>
                <div>
                    <h2 class="text-[28px] font-extrabold leading-tight tracking-tight ng-condensed">{{ $done['status'] === 'on_sale' ? $w('done_sale', ['name' => $done['name']]) : $w('done_draft', ['name' => $done['name']]) }}</h2>
                    <p class="mt-1 text-[15px] text-ink-muted">{{ $done['status'] !== 'on_sale' ? $w('done_draft_text') : ($done['reserved'] !== '' ? $w('done_sale_reserved', ['name' => $done['reserved']]) : $w('done_sale_text')) }}</p>
                </div>
            </div>
            <div>
                <p class="mb-2 text-[13px] font-bold tracking-wide">{{ $w('done_codes') }}</p>
                <ul class="flex flex-wrap gap-2">
                    @foreach ($done['codes'] as $code)
                        <li class="flex items-center gap-2 rounded-sm border border-line bg-surface-sunken/60 py-1.5 pl-2 pr-3">
                            <span class="rounded-xs bg-surface px-1.5 py-0.5 font-mono text-[13px] font-bold">{{ $code['code'] }}</span>
                            <span class="text-[14px] font-semibold">{{ $code['label'] }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="{{ $hint }}">{{ $w('done_codes_hint') }}</p>
            </div>
            <div class="flex flex-wrap gap-2.5">
                <x-ui.button :href="route('catalog.offers.show', $done['publicId'])" wire:navigate class="h-12">{{ $w('done_view') }}</x-ui.button>
                <x-ui.button variant="secondary" :href="route('catalog.offers')" wire:navigate class="h-12">{{ $w('done_list') }}</x-ui.button>
                <x-ui.button variant="ghost" class="h-12" wire:click="again"><x-ui.icon name="plus" :size="18" />{{ $w('done_again') }}</x-ui.button>
            </div>
        </section>
    @else
        <div @class(['grid items-start gap-5', 'xl:grid-cols-[minmax(0,1fr)_21rem]' => $step >= 2])>
            <section class="grid min-w-0 gap-5 rounded-md border border-line bg-surface p-5 sm:p-6" wire:loading.class="opacity-80" wire:target="chooseKind,copyFrom,next,back,goTo">
                @if ($error !== '')
                    <p role="alert" wire:key="error-{{ md5($error) }}" class="flex items-start gap-2.5 rounded-sm bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger">
                        <x-ui.icon name="circle-alert" :size="20" class="mt-px" />{{ $error }}
                    </p>
                @endif

                @if ($step === 1)
                    {{-- Étape 1 : la famille d'offre --}}
                    <div>
                        <h2 class="text-[22px] font-extrabold tracking-tight">{{ $w('kind_title') }}</h2>
                        <p class="mt-1 text-[15px] text-ink-muted">{{ $w('kind_intro') }}</p>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($families as $family)
                            <button type="button" wire:key="family-{{ $family['value'] }}" wire:click="chooseKind('{{ $family['value'] }}')" aria-pressed="{{ $kind === $family['value'] ? 'true' : 'false' }}"
                                    class="ng-press flex items-start gap-3.5 rounded-md border-2 border-line bg-surface p-4 text-left hover:border-ink aria-pressed:border-ink aria-pressed:bg-surface-sunken/60">
                                <span class="flex size-11 shrink-0 items-center justify-center rounded-sm {{ $tones[$family['value']] }}"><x-ui.icon :name="$family['icon']" :size="22" /></span>
                                <span class="min-w-0">
                                    <span class="block text-[18px] font-extrabold">{{ $family['label'] }}</span>
                                    <span class="mt-0.5 block text-[14px] text-ink-muted">{{ $family['text'] }}</span>
                                    <span class="mt-1.5 block text-[13px] font-semibold text-ink">{{ $family['example'] }}</span>
                                </span>
                            </button>
                        @endforeach
                    </div>
                    @if ($models !== [])
                        <div class="border-t border-line pt-4">
                            <p class="text-[14px] font-bold">{{ $w('copy_title') }}</p>
                            <p class="text-[13px] text-ink-muted">{{ $w('copy_hint') }}</p>
                            <div class="mt-2.5 flex flex-wrap gap-2">
                                @foreach ($models as $model)
                                    <button type="button" wire:key="model-{{ $model['publicId'] }}" wire:click="copyFrom('{{ $model['publicId'] }}')"
                                            class="ng-press inline-flex h-10 items-center gap-2 rounded-full border border-line-control bg-surface px-3.5 text-[14px] font-semibold hover:border-ink hover:bg-surface-sunken">
                                        <x-ui.icon name="copy" :size="15" />{{ $model['name'] }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @elseif ($step === 2)
                    {{-- Étape 2 : le nom et les prix --}}
                    <div class="grid gap-1">
                        <label for="f-name" class="{{ $label }}">{{ $w('name') }}</label>
                        <input id="f-name" type="text" wire:model.live.debounce.250ms="name" maxlength="60" autocomplete="off" placeholder="{{ $w('name_placeholder.'.$kind) }}" class="{{ $field }} text-[20px] font-bold" @if (! $editing) autofocus @endif>
                        <p class="mt-1.5 flex flex-wrap items-center gap-2 text-[13px] text-ink-muted">
                            <span>{{ $w('code') }}</span>
                            <span class="rounded-xs bg-surface-sunken px-1.5 py-0.5 font-mono text-[13px] font-bold text-ink">{{ $codeBase !== '' ? $codeBase : '…' }}</span>
                            @if ($locked)
                                <span class="inline-flex items-center gap-1"><x-ui.icon name="lock" :size="13" />{{ $w('code_locked') }}</span>
                            @else
                                <span>{{ $w('code_hint') }}</span>
                            @endif
                        </p>
                    </div>

                    <div class="grid gap-3" x-data="ngOfferPrices(@js($money))" x-on:input="recalc()">
                        <div class="flex flex-wrap items-end justify-between gap-3">
                            <div>
                                <h2 class="text-[18px] font-extrabold">{{ $w('prices_title.'.$kind) }}</h2>
                                <p class="text-[13px] text-ink-muted">{{ $w('prices_intro.'.$kind) }}</p>
                            </div>
                            @if ($multi)
                                <label class="flex cursor-pointer items-center gap-2.5 text-[14px] font-semibold">
                                    <button type="button" role="switch" aria-checked="{{ $samePrice ? 'true' : 'false' }}" wire:click="toggleSamePrice" class="{{ $switch }}"><span class="{{ $knob }}"></span></button>
                                    {{ $w('same_price') }}
                                </label>
                            @endif
                        </div>

                        @if ($kind === 'pass')
                            <div class="flex flex-wrap items-center gap-2.5">
                                <label for="f-validity" class="text-[14px] font-semibold">{{ $w('validity') }}</label>
                                <select id="f-validity" wire:model.live="validity" @disabled($locked) class="h-11 rounded-sm border border-line-control bg-surface px-3 text-[15px] font-semibold disabled:bg-surface-sunken">
                                    @foreach ($validities as $value => $text)
                                        <option value="{{ $value }}">{{ $text }}</option>
                                    @endforeach
                                </select>
                                <span class="text-[13px] text-ink-muted">{{ $w('validity_hint') }}</span>
                            </div>
                        @elseif ($kind === 'trial')
                            <div class="flex flex-wrap items-center gap-2.5">
                                <label for="f-trial" class="text-[14px] font-semibold">{{ $w('trial_length') }}</label>
                                <select id="f-trial" wire:model.live="trialLength" @disabled($locked) class="h-11 rounded-sm border border-line-control bg-surface px-3 text-[15px] font-semibold disabled:bg-surface-sunken">
                                    @foreach ($trialLengths as $value => $text)
                                        <option value="{{ $value }}">{{ $text }}</option>
                                    @endforeach
                                </select>
                                <span class="text-[13px] text-ink-muted">{{ $w('trial_hint') }}</span>
                            </div>
                        @endif

                        {{-- Au téléphone, chaque durée devient une carte : rien ne se cache sur le côté. --}}
                        <div class="rounded-sm border border-line sm:overflow-x-auto">
                            <table class="w-full text-left max-sm:block sm:min-w-[34rem]">
                                <thead class="max-sm:hidden bg-surface-sunken/60 text-[12px] font-bold uppercase tracking-[.04em] text-ink-muted">
                                    <tr>
                                        <th scope="col" class="h-10 px-3">{{ $several ? $w('col_sold') : '' }}</th>
                                        <th scope="col" class="px-3">{{ $w('col_length.'.$kind) }}</th>
                                        @foreach ($columns as $column)
                                            <th scope="col" class="px-3">{{ $column['label'] !== '' ? $w('col_price_in', ['branch' => $column['label']]) : $w('col_price') }}</th>
                                        @endforeach
                                        <th scope="col" class="px-3 max-sm:sr-only">{{ $w('col_code') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="max-sm:block">
                                    @foreach ($rows as $i => $row)
                                        @php($view = $rowsView[$i])
                                        <tr wire:key="row-{{ $row['key'] }}" @class(['border-t border-line align-top max-sm:grid max-sm:grid-cols-[auto_minmax(0,1fr)] max-sm:gap-x-3 max-sm:gap-y-2 max-sm:p-3 max-sm:first:border-t-0', 'bg-surface-sunken/40' => ! $row['on']])>
                                            <td class="w-16 px-3 py-3 max-sm:w-auto max-sm:p-0">
                                                @if ($several)
                                                    <button type="button" role="switch" aria-checked="{{ $row['on'] ? 'true' : 'false' }}" aria-label="{{ $w('sell_row', ['length' => $view['label'] !== '' ? $view['label'] : $w('custom')]) }}"
                                                            wire:click="$set('rows.{{ $i }}.on', {{ $row['on'] ? 'false' : 'true' }})" class="{{ $switch }} mt-2.5"><span class="{{ $knob }}"></span></button>
                                                @endif
                                            </td>
                                            <td class="px-3 py-3 max-sm:p-0">
                                                @if ($row['preset'] || $view['lockedLength'] || ! $several)
                                                    <p class="flex h-12 items-center gap-1.5 whitespace-nowrap text-[16px] font-bold">
                                                        {{ $view['label'] }}
                                                        @if ($view['lockedLength'])<span title="{{ $w('length_locked') }}" class="text-ink-muted"><x-ui.icon name="lock" :size="13" /></span>@endif
                                                    </p>
                                                @elseif ($kind === 'membership')
                                                    <div class="flex items-center gap-1.5">
                                                        <input type="text" inputmode="numeric" wire:model.blur="rows.{{ $i }}.value" aria-label="{{ $w('custom_value') }}" class="{{ $field }} w-20 text-center" placeholder="2">
                                                        <select wire:model.live="rows.{{ $i }}.unit" aria-label="{{ $w('custom_unit') }}" class="h-12 rounded-sm border border-line-control bg-surface px-2 text-[15px] font-semibold">
                                                            @foreach (['day', 'week', 'month', 'year'] as $unit)
                                                                <option value="{{ $unit }}">{{ __('catalog::catalog.unit_names.'.$unit) }}</option>
                                                            @endforeach
                                                        </select>
                                                        <button type="button" wire:click="removeRow({{ $i }})" aria-label="{{ $w('remove_row') }}" class="ng-press flex size-10 items-center justify-center rounded-sm text-ink-muted hover:bg-surface-sunken hover:text-ink"><x-ui.icon name="x" :size="18" /></button>
                                                    </div>
                                                @else
                                                    <div class="flex items-center gap-1.5">
                                                        <input type="text" inputmode="numeric" wire:model.blur="rows.{{ $i }}.sessions" aria-label="{{ $w('custom_sessions') }}" class="{{ $field }} w-20 text-center" placeholder="15">
                                                        <span class="text-[15px] font-semibold">{{ $w('sessions_word') }}</span>
                                                        <button type="button" wire:click="removeRow({{ $i }})" aria-label="{{ $w('remove_row') }}" class="ng-press flex size-10 items-center justify-center rounded-sm text-ink-muted hover:bg-surface-sunken hover:text-ink"><x-ui.icon name="x" :size="18" /></button>
                                                    </div>
                                                @endif
                                            </td>
                                            @foreach ($columns as $c => $column)
                                                <td class="px-3 py-3 max-sm:col-span-2 max-sm:p-0">
                                                    @if ($column['label'] !== '')
                                                        <p class="mb-1 text-[12px] font-bold uppercase tracking-[.04em] text-ink-muted sm:hidden" aria-hidden="true">{{ $column['label'] }}</p>
                                                    @endif
                                                    <label class="flex h-12 items-center rounded-sm border border-line-control bg-surface focus-within:border-ink has-disabled:bg-surface-sunken">
                                                        <span class="sr-only">{{ $column['label'] !== '' ? $w('col_price_in', ['branch' => $column['label']]) : $w('col_price') }} {{ $view['label'] }}</span>
                                                        <input type="text" inputmode="decimal" autocomplete="off" wire:model.blur="rows.{{ $i }}.prices.{{ $column['key'] }}" @disabled(! $row['on'])
                                                               @if ($c === 0) data-first-col data-row="{{ $i }}" data-months="{{ $view['months'] }}" data-sessions="{{ $view['sessions'] }}" @endif
                                                               class="h-full w-full min-w-0 bg-transparent px-3 text-right text-[17px] font-bold tabular-nums outline-none" placeholder="0">
                                                        <span class="whitespace-nowrap pr-3 text-[13px] font-semibold text-ink-muted">{{ $money['symbol'] }}</span>
                                                    </label>
                                                    @if ($c === 0)
                                                        <p class="mt-1 min-h-4 text-right text-[12px] font-semibold text-ink-muted" data-per="{{ $i }}">{{ $view['per'] }}</p>
                                                    @endif
                                                </td>
                                            @endforeach
                                            <td class="px-3 py-3 max-sm:col-span-2 max-sm:p-0">
                                                <p class="flex h-12 items-center max-sm:h-auto">
                                                    @if ($view['code'] !== '')
                                                        <span class="whitespace-nowrap rounded-xs bg-surface-sunken px-1.5 py-0.5 font-mono text-[12.5px] font-semibold">{{ $view['code'] }}</span>
                                                    @endif
                                                </p>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if ($several && count($rows) < 8)
                            <div>
                                <button type="button" wire:click="addRow" class="ng-press inline-flex h-10 items-center gap-2 rounded-sm px-3 text-[14px] font-semibold text-brand-ink hover:bg-brand-soft">
                                    <x-ui.icon name="plus" :size="16" />{{ $w('add_row.'.$kind) }}
                                </button>
                            </div>
                        @endif
                        <p class="text-[13px] text-ink-muted">{{ $w('prices_hint') }}</p>
                    </div>
                @else
                    {{-- Étape 3 : les règles et l'accroche --}}
                    @if ($multi)
                        <div>
                            <p class="{{ $label }}">{{ $w('branches') }}</p>
                            <div class="flex flex-wrap gap-2" role="group" aria-label="{{ $w('branches') }}">
                                @foreach ($branchNames as $id => $branchName)
                                    @php($on = in_array($id, $branches, true))
                                    <button type="button" wire:key="sold-{{ $id }}" wire:click="toggleBranch({{ $id }})" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                            @class(['ng-press inline-flex h-11 items-center gap-2 rounded-full border px-4 text-[15px] font-semibold', 'border-ink bg-ink text-ink-inverse' => $on, 'border-line-control bg-surface hover:border-ink' => ! $on])>
                                        @if ($on)<x-ui.icon name="check" :size="16" :stroke="2.5" />@endif{{ $branchName }}
                                    </button>
                                @endforeach
                            </div>
                            <p class="{{ $hint }}">{{ $w('branches_hint') }}</p>
                        </div>
                        <div>
                            <p class="{{ $label }}">{{ $w('access') }}</p>
                            <div role="group" aria-label="{{ $w('access') }}" class="inline-flex rounded-sm border border-line-control bg-surface p-0.5">
                                <button type="button" wire:click="$set('allBranchesAccess', false)" aria-pressed="{{ $allBranchesAccess ? 'false' : 'true' }}" @class(['ng-press h-10 rounded-xs px-3.5 text-[14px] font-semibold', 'bg-ink text-ink-inverse' => ! $allBranchesAccess, 'hover:bg-surface-sunken' => $allBranchesAccess])>{{ $w('access_one') }}</button>
                                <button type="button" wire:click="$set('allBranchesAccess', true)" aria-pressed="{{ $allBranchesAccess ? 'true' : 'false' }}" @class(['ng-press h-10 rounded-xs px-3.5 text-[14px] font-semibold', 'bg-ink text-ink-inverse' => $allBranchesAccess, 'hover:bg-surface-sunken' => ! $allBranchesAccess])>{{ $w('access_all') }}</button>
                            </div>
                        </div>
                    @endif

                    <div class="grid divide-y divide-line rounded-sm border border-line">
                        @if ($kind === 'membership')
                            <div class="flex items-start gap-3.5 p-4">
                                <button type="button" role="switch" id="f-pause" aria-checked="{{ $allowPause ? 'true' : 'false' }}" wire:click="$toggle('allowPause')" class="{{ $switch }} mt-0.5"><span class="{{ $knob }}"></span></button>
                                <label for="f-pause" class="cursor-pointer"><span class="block text-[15px] font-bold">{{ $w('pause') }}</span><span class="block text-[13px] text-ink-muted">{{ $w('pause_hint') }}</span></label>
                            </div>
                        @endif
                        @if ($kind === 'trial')
                            <div class="flex items-start gap-3.5 p-4">
                                <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full bg-success-soft text-success"><x-ui.icon name="sparkles" :size="15" /></span>
                                <p><span class="block text-[15px] font-bold">{{ $w('trial_rule') }}</span><span class="block text-[13px] text-ink-muted">{{ $w('trial_rule_hint') }}</span></p>
                            </div>
                        @endif
                        @if ($conventionId !== '')
                            <div class="flex items-start gap-3.5 p-4">
                                <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full bg-surface-sunken text-ink-muted"><x-ui.icon name="globe" :size="15" /></span>
                                <p><span class="block text-[15px] font-bold">{{ $w('site_reserved') }}</span><span class="block text-[13px] text-ink-muted">{{ $w('site_reserved_hint') }}</span></p>
                            </div>
                        @else
                            <div class="flex items-start gap-3.5 p-4">
                                <button type="button" role="switch" id="f-site" aria-checked="{{ $isPublic ? 'true' : 'false' }}" wire:click="$toggle('isPublic')" class="{{ $switch }} mt-0.5"><span class="{{ $knob }}"></span></button>
                                <label for="f-site" class="cursor-pointer"><span class="block text-[15px] font-bold">{{ $w('site') }}</span><span class="block text-[13px] text-ink-muted">{{ $w('site_hint') }}</span></label>
                            </div>
                        @endif
                    </div>

                    @if ($kind !== 'trial')
                        <div>
                            <p class="{{ $label }}">{{ $w('who') }}</p>
                            <div role="group" aria-label="{{ $w('who') }}" class="inline-flex flex-wrap rounded-sm border border-line-control bg-surface p-0.5">
                                <button type="button" wire:click="$set('conventionId', '')" aria-pressed="{{ $conventionId === '' ? 'true' : 'false' }}" @class(['ng-press h-10 rounded-xs px-3.5 text-[14px] font-semibold', 'bg-ink text-ink-inverse' => $conventionId === '', 'hover:bg-surface-sunken' => $conventionId !== ''])>{{ $w('who_all') }}</button>
                                <button type="button" wire:click="reserve" @disabled($conventions === []) aria-pressed="{{ $conventionId !== '' ? 'true' : 'false' }}" @class(['ng-press h-10 rounded-xs px-3.5 text-[14px] font-semibold disabled:cursor-not-allowed disabled:opacity-50', 'bg-ink text-ink-inverse' => $conventionId !== '', 'hover:bg-surface-sunken' => $conventionId === ''])>{{ $w('who_convention') }}</button>
                            </div>
                            @if ($conventionId !== '')
                                <div class="mt-2.5 flex flex-wrap items-center gap-x-3 gap-y-2">
                                    <label for="f-convention" class="sr-only">{{ $w('convention') }}</label>
                                    <select id="f-convention" wire:model.live="conventionId" class="h-12 min-w-0 max-w-full rounded-sm border border-line-control bg-surface px-3 text-[16px] font-semibold sm:w-[22rem]">
                                        @foreach ($conventions as $id => $convention)
                                            <option value="{{ $id }}">{{ trans_choice('catalog::catalog.rates.convention_option', $convention['members'], ['name' => $convention['name'], 'count' => $convention['members']]) }}</option>
                                        @endforeach
                                    </select>
                                    <span class="text-[13px] text-ink-muted">{{ $w('who_convention_hint') }}</span>
                                </div>
                            @endif
                            <p class="{{ $hint }}">{{ $conventions === [] ? $w('who_none') : $w('who_hint') }}</p>
                        </div>
                    @endif

                    <div x-data="{ n: {{ mb_strlen($description) }} }">
                        <label for="f-description" class="{{ $label }}">{{ $w('description') }}</label>
                        <textarea id="f-description" rows="2" maxlength="80" wire:model.blur="description" x-on:input="n = $event.target.value.length" placeholder="{{ $w('description_placeholder') }}"
                                  class="w-full rounded-sm border border-line-control bg-surface px-3.5 py-3 text-[16px] font-medium text-ink placeholder:text-ink-muted focus:border-ink focus:outline-none"></textarea>
                        <p class="{{ $hint }} flex justify-between gap-3"><span>{{ $w('description_hint') }}</span><span class="tabular-nums" x-text="n + ' / 80'">{{ mb_strlen($description) }} / 80</span></p>
                    </div>

                    <fieldset class="grid gap-2">
                        <legend class="{{ $label }}">{{ $w('highlights') }}</legend>
                        @foreach ($highlights as $i => $line)
                            <div class="flex items-center gap-2.5" wire:key="hl-{{ $i }}">
                                <x-ui.icon name="check" :size="18" :stroke="2.5" class="shrink-0 text-brand" />
                                <label for="f-hl-{{ $i }}" class="sr-only">{{ $w('highlight_n', ['n' => $i + 1]) }}</label>
                                <input id="f-hl-{{ $i }}" type="text" maxlength="60" wire:model.blur="highlights.{{ $i }}" placeholder="{{ __('catalog::catalog.showcase.placeholder') }}"
                                       class="h-11 min-w-0 flex-1 rounded-sm border border-line-control bg-surface px-3.5 text-[15px] font-medium text-ink placeholder:text-ink-muted focus:border-ink focus:outline-none">
                            </div>
                        @endforeach
                        <p class="{{ $hint }}">{{ $w('highlights_hint') }}</p>
                    </fieldset>
                @endif

                @if ($step >= 2)
                    <footer class="flex flex-wrap items-center gap-2.5 border-t border-line pt-4">
                        @if ($step > $first)
                            <x-ui.button variant="ghost" class="h-12" wire:click="back"><x-ui.icon name="chevron-left" :size="18" />{{ $w('back') }}</x-ui.button>
                        @endif
                        <div class="ml-auto flex flex-wrap gap-2.5">
                            @if ($step === 2)
                                <x-ui.button class="h-12" wire:click="next" wire:loading.attr="disabled" wire:target="next">{{ $w('continue') }}<x-ui.icon name="chevron-right" :size="18" /></x-ui.button>
                            @elseif ($editing && ! $draft)
                                <x-ui.button class="h-12" wire:click="save('keep')" wire:loading.attr="disabled" wire:target="save">{{ $w('save') }}</x-ui.button>
                            @else
                                <x-ui.button variant="secondary" class="h-12" wire:click="save('draft')" wire:loading.attr="disabled" wire:target="save">{{ $w('save_draft') }}</x-ui.button>
                                <x-ui.button class="h-12" wire:click="save('sale')" wire:loading.attr="disabled" wire:target="save"><x-ui.icon name="check" :size="18" :stroke="2.25" />{{ $w('put_on_sale') }}</x-ui.button>
                            @endif
                        </div>
                    </footer>
                @endif
            </section>

            @if ($step >= 2)
                {{-- Aperçu : l'offre telle que l'accueil et le site la verront --}}
                <aside class="grid gap-3 xl:sticky xl:top-20" aria-label="{{ $w('preview') }}">
                    <p class="text-[12px] font-bold uppercase tracking-[.06em] text-ink-muted">{{ $w('preview_desk') }}</p>
                    <div class="rounded-md border border-line bg-surface p-4">
                        <div class="flex items-center gap-2.5">
                            <span class="flex size-9 items-center justify-center rounded-sm {{ $tones[$kind] ?? $tones['single'] }}">@if ($kindEnum)<x-ui.icon :name="$kindEnum->icon()" :size="18" />@endif</span>
                            <p class="min-w-0 truncate text-[18px] font-extrabold">{{ $preview['name'] !== '' ? $preview['name'] : $w('preview_name') }}</p>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-1.5">
                            @forelse ($preview['tiles'] as $tile)
                                <span class="inline-flex items-center gap-1.5 rounded-sm border border-line px-2.5 py-1.5 text-[13px]">
                                    @if ($tile['label'] !== '')<span class="font-semibold">{{ $tile['label'] }}</span>@endif
                                    <span class="font-extrabold tabular-nums">{{ $tile['price'] ?? '—' }}</span>
                                </span>
                            @empty
                                <span class="text-[13px] text-ink-muted">{{ $w('preview_empty') }}</span>
                            @endforelse
                        </div>
                    </div>
                    @if ($isPublic && $conventionId === '')
                        <p class="mt-1 text-[12px] font-bold uppercase tracking-[.06em] text-ink-muted">{{ $w('preview_site') }}</p>
                        <div class="rounded-md bg-[#141413] p-5 text-white">
                            <p class="text-[12px] font-bold uppercase tracking-[.08em] text-brand">{{ $kindEnum ? \App\Modules\Catalog\Presenters\OfferTerms::kind($kindEnum) : '' }}</p>
                            <p class="mt-1 text-[26px] font-black uppercase italic leading-none ng-condensed">{{ $preview['name'] !== '' ? $preview['name'] : $w('preview_name') }}</p>
                            @if ($preview['description'] !== '')
                                <p class="mt-2 text-[14px] text-white/75">{{ $preview['description'] }}</p>
                            @endif
                            @php($shownHighlights = array_values(array_filter(array_map('trim', $highlights))))
                            @if ($shownHighlights !== [])
                                <ul class="mt-3 grid gap-1.5 text-[14px]">
                                    @foreach ($shownHighlights as $line)
                                        <li class="flex items-start gap-2"><x-ui.icon name="check" :size="16" :stroke="2.5" class="mt-0.5 shrink-0 text-brand" /><span>{{ $line }}</span></li>
                                    @endforeach
                                </ul>
                            @endif
                            @if ($preview['from'])
                                <p class="mt-4 text-[13px] text-white/60">{{ $w('preview_from') }}</p>
                                <p class="text-[24px] font-black tabular-nums">{{ $preview['from'] }}</p>
                            @endif
                        </div>
                    @else
                        <p class="rounded-sm border border-dashed border-line-control px-3.5 py-3 text-[13px] text-ink-muted">{{ $conventionId !== '' ? $w('preview_reserved', ['name' => $conventions[(int) $conventionId]['name'] ?? '']) : $w('preview_no_site') }}</p>
                    @endif
                </aside>
            @endif
        </div>
    @endif
</div>
