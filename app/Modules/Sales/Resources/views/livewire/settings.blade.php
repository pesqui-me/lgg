{{-- Réglages › Caisse (direction) : le reçu, les remises, la journée de caisse, l'ardoise et les moyens de paiement, pour toutes les salles ou pour une salle. Les champs s'enregistrent en quittant la case ;
     à droite, le reçu tel qu'il sortira de l'imprimante. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('sales::sales.receipt_settings.'.$key, $replace);
    $switch = 'group relative inline-flex h-7 w-12 shrink-0 cursor-pointer items-center rounded-full bg-line-control transition-colors aria-checked:bg-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink';
    $knob = 'pointer-events-none inline-block size-5 translate-x-1 rounded-full bg-white shadow-sm transition-transform group-aria-checked:translate-x-6';
    $field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-base placeholder:text-ink-muted/80 focus:border-ink focus:outline-none aria-invalid:border-danger';
    $label = 'mb-1 flex items-baseline justify-between gap-2 text-[13px] font-semibold';
    $atBranch = $branch !== null;
    $inherit = fn (string $key): string => $atBranch ? $t('same_as_all', ['value' => $inherited[$key]]) : '';
    // L'accueil n'accorde jamais plus que le plafond : ces choix sont grisés.
    $discOff = fn (string $f, int $c): bool => ($f === 'free' && $c > $discounts['max']) || ($f === 'max' && $c < $discounts['free']);
@endphp
<div class="grid grid-cols-1 gap-6">
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
        <div class="grid max-w-[62ch] gap-1">
            <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ $t('title') }}</h1>
            <p class="text-ink-muted">{{ $t('intro') }}</p>
        </div>
        @if (count($branches) > 1)
            <div class="grid justify-items-start gap-1.5 sm:justify-items-end">
                <span class="text-[13px] font-semibold text-ink-muted">{{ $t('applies_to') }}</span>
                <div class="inline-flex flex-wrap rounded-sm border border-line-control bg-surface p-0.5" role="group" aria-label="{{ $t('applies_to') }}">
                    <button type="button" wire:click="pick(null)" aria-pressed="{{ $atBranch ? 'false' : 'true' }}"
                            @class(['ng-press min-h-10 rounded-[5px] px-3.5 text-sm font-bold', 'bg-ink text-ink-inverse' => ! $atBranch, 'hover:bg-surface-sunken' => $atBranch])>{{ $t('all_branches') }}</button>
                    @foreach ($branches as $b)
                        <button type="button" wire:key="b-{{ $b->id }}" wire:click="pick({{ $b->id }})" aria-pressed="{{ $branch?->id === $b->id ? 'true' : 'false' }}"
                                @class(['ng-press min-h-10 rounded-[5px] px-3.5 text-sm font-bold', 'bg-ink text-ink-inverse' => $branch?->id === $b->id, 'hover:bg-surface-sunken' => $branch?->id !== $b->id])>{{ $b->name }}</button>
                    @endforeach
                </div>
                @if ($overridden)
                    <button type="button" wire:click="forget" class="ng-press inline-flex min-h-9 items-center gap-1.5 rounded-sm px-2 text-[13px] font-bold text-brand-ink hover:bg-surface-sunken">
                        <x-ui.icon name="undo-2" :size="15" />{{ $t('forget') }}
                    </button>
                @endif
            </div>
        @endif
    </header>

    @if ($notice !== '')
        <div wire:key="notice-{{ md5($notice.microtime()) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 2600)" x-show="show" x-transition.opacity.duration.300ms
             class="pointer-events-none fixed inset-x-0 bottom-6 z-50 flex justify-center px-4">
            <p role="status" class="flex items-center gap-2 rounded-sm bg-ink px-4 py-3 text-[15px] font-semibold text-ink-inverse shadow-lg">
                <x-ui.icon name="check" :size="18" :stroke="2" class="shrink-0" />{{ $notice }}
            </p>
        </div>
    @endif

    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,25rem)]">
        <div class="grid grid-cols-1 content-start gap-6">
        <section aria-labelledby="receipt-title" class="grid grid-cols-1 content-start gap-5 rounded-md border border-line bg-surface p-4 sm:p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="grid gap-1">
                    <h2 id="receipt-title" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="receipt" :size="19" />{{ $t('receipt') }}</h2>
                    <p class="text-[14px] text-ink-muted">{{ $atBranch ? $t('branch_scope', ['branch' => $branch->name]) : (count($branches) > 1 ? $t('all_scope') : $t('one_scope')) }}</p>
                </div>
            </div>

            @if ($error !== '' && in_array($errorField, ['', 'format', 'email'], true))
                <p role="alert" class="flex items-center gap-2 rounded-sm border border-danger/40 bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger">
                    <x-ui.icon name="circle-alert" :size="18" class="shrink-0" />{{ $error }}
                </p>
            @endif

            <div class="grid gap-2">
                <p class="{{ $label }}"><span>{{ $t('paper') }}</span>
                    @if ($atBranch && $own['format'] !== null)<button type="button" wire:click="inherit('format')" class="font-bold text-brand-ink hover:underline">{{ $t('use_common') }}</button>@endif
                </p>
                <div role="group" aria-label="{{ $t('paper') }}" class="grid grid-cols-3 rounded-sm border border-line-control bg-surface p-0.5">
                    @foreach ($formats as $f)
                        <button type="button" wire:key="f-{{ $f->value }}" wire:click="pickFormat('{{ $f->value }}')" aria-pressed="{{ $format === $f ? 'true' : 'false' }}"
                                @class(['ng-press min-h-11 rounded-[5px] px-2 text-[14px] font-bold', 'bg-ink text-ink-inverse' => $format === $f, 'hover:bg-surface-sunken' => $format !== $f])>{{ $f->label() }}</button>
                    @endforeach
                </div>
                <p class="text-[13px] text-ink-muted">{{ $format->hint() }}</p>
            </div>

            <div class="grid gap-4 border-t border-line pt-4">
                <div>
                    <label for="r-name" class="{{ $label }}"><span>{{ $t('name') }}</span></label>
                    <input id="r-name" aria-describedby="r-name-hint" @if ($errorField === 'name') aria-invalid="true" @endif type="text" wire:model.live.blur="name" maxlength="{{ $limits['name'] }}" autocomplete="off" placeholder="{{ $inherited['name'] }}" class="{{ $field }}">
                    @if ($errorField === 'name')<p id="r-name-hint" role="alert" class="mt-1 flex items-center gap-1.5 text-[13px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="15" />{{ $error }}</p>@else<p id="r-name-hint" class="mt-1 text-[13px] text-ink-muted">{{ $atBranch ? $inherit('name') : $t('name_hint') }}</p>@endif
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="r-tax" class="{{ $label }}"><span>{{ $t('tax_id') }}</span></label>
                        <input id="r-tax" aria-describedby="r-tax-hint" @if ($errorField === 'taxId') aria-invalid="true" @endif type="text" wire:model.live.blur="taxId" maxlength="{{ $limits['taxId'] }}" autocomplete="off" inputmode="text" spellcheck="false" placeholder="{{ $inherited['taxId'] !== '' ? $inherited['taxId'] : $t('tax_id_placeholder') }}" class="{{ $field }} font-mono uppercase placeholder:font-sans placeholder:normal-case">
                        @if ($errorField === 'taxId')<p id="r-tax-hint" role="alert" class="mt-1 flex items-center gap-1.5 text-[13px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="15" />{{ $error }}</p>@else<p id="r-tax-hint" class="mt-1 text-[13px] text-ink-muted">{{ $t('tax_id_hint') }}</p>@endif
                    </div>
                    <div>
                        <label for="r-phone" class="{{ $label }}"><span>{{ $t('phone') }}</span></label>
                        <input id="r-phone" aria-describedby="r-phone-hint" @if ($errorField === 'phone') aria-invalid="true" @endif type="tel" wire:model.live.blur="phone" maxlength="{{ $limits['phone'] }}" autocomplete="off" placeholder="{{ $inherited['phone'] !== '' ? $inherited['phone'] : $t('phone_placeholder') }}" class="{{ $field }}">
                        @if ($errorField === 'phone')<p id="r-phone-hint" role="alert" class="mt-1 flex items-center gap-1.5 text-[13px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="15" />{{ $error }}</p>@else<p id="r-phone-hint" class="mt-1 text-[13px] text-ink-muted">{{ $atBranch ? $t('phone_hint_branch') : $t('phone_hint') }}</p>@endif
                    </div>
                </div>
                <div>
                    <label for="r-footer" class="{{ $label }}"><span>{{ $t('footer') }}</span><span class="font-normal text-ink-muted">{{ $t('footer_language', ['language' => strtoupper(app()->getLocale())]) }}</span></label>
                    <input id="r-footer" aria-describedby="r-footer-hint" @if ($errorField === 'footer') aria-invalid="true" @endif type="text" wire:model.live.blur="footer" maxlength="{{ $limits['footer'] }}" autocomplete="off" placeholder="{{ $inherited['footer'] }}" class="{{ $field }}">
                    @if ($errorField === 'footer')<p id="r-footer-hint" role="alert" class="mt-1 flex items-center gap-1.5 text-[13px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="15" />{{ $error }}</p>@else<p id="r-footer-hint" class="mt-1 text-[13px] text-ink-muted">{{ $t('footer_hint') }}</p>@endif
                </div>
            </div>

            <div class="flex items-start gap-3.5 border-t border-line pt-4">
                <button type="button" role="switch" aria-checked="{{ $email ? 'true' : 'false' }}" aria-labelledby="r-email" wire:click="switchEmail" class="{{ $switch }} mt-0.5"><span class="{{ $knob }}"></span></button>
                <div class="grid gap-0.5">
                    <p id="r-email" class="font-bold">{{ $t('email') }}</p>
                    <p class="text-[14px] text-ink-muted">{{ $t('email_hint') }}</p>
                    @if ($atBranch && $own['email'] !== null)<button type="button" wire:click="inherit('email')" class="justify-self-start text-[13px] font-bold text-brand-ink hover:underline">{{ $t('use_common') }}</button>@endif
                </div>
            </div>
        </section>

        {{-- Remises : la part de l'accueil sans code, le plafond avec le code du gérant. --}}
        <section aria-labelledby="discounts-title" class="grid grid-cols-1 content-start gap-5 rounded-md border border-line bg-surface p-4 sm:p-5">
            <div class="grid gap-1">
                <h2 id="discounts-title" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="percent" :size="19" />{{ $t('discounts') }}</h2>
                <p class="text-[14px] text-ink-muted">{{ $t('discounts_hint') }}</p>
            </div>
            @foreach (['free', 'max'] as $f)
                <div class="grid gap-2">
                    <p class="{{ $label }}"><span id="disc-{{ $f }}">{{ $t('discounts_'.$f) }}</span>
                        @if ($atBranch && $discountOwn[$f] !== null)<button type="button" wire:click="inheritDiscount('{{ $f }}')" class="font-bold text-brand-ink hover:underline">{{ $t('use_common') }}</button>@endif
                    </p>
                    <div role="group" aria-labelledby="disc-{{ $f }}" class="flex flex-wrap rounded-sm border border-line-control bg-surface p-0.5">
                        @foreach ($discountChoices[$f] as $c)
                            <button type="button" wire:key="d-{{ $f }}-{{ $c }}" wire:click="pickDiscountLimit('{{ $f }}', {{ $c }})" aria-pressed="{{ $discounts[$f] === $c ? 'true' : 'false' }}" @disabled($discOff($f, $c))
                                    @class(['ng-press min-h-11 flex-1 rounded-[5px] px-3 text-[14px] font-bold tabular-nums disabled:cursor-not-allowed disabled:opacity-35', 'bg-ink text-ink-inverse' => $discounts[$f] === $c, 'hover:bg-surface-sunken' => $discounts[$f] !== $c])>{{ $t('pct', ['pct' => $c]) }}</button>
                        @endforeach
                    </div>
                    @if ($errorField === $f)
                        <p role="alert" class="flex items-center gap-1.5 text-[13px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="15" />{{ $error }}</p>
                    @endif
                </div>
            @endforeach
        </section>

        {{-- Journée de caisse : ce que l'accueil sort seul, l'écart accepté à la fermeture, qui est prévenu, le rappel du soir,
             et les catégories proposées pour une sortie. --}}
        <section aria-labelledby="cash-title" class="grid grid-cols-1 content-start gap-5 rounded-md border border-line bg-surface p-4 sm:p-5">
            <div class="grid gap-1">
                <h2 id="cash-title" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="banknote" :size="19" />{{ $t('cash') }}</h2>
                <p class="text-[14px] text-ink-muted">{{ $t('cash_intro') }}</p>
            </div>
            @foreach (['out', 'gap', 'direction', 'hour'] as $f)
                <div class="grid gap-2">
                    <p class="{{ $label }}"><span id="cash-{{ $f }}">{{ $t('cash_'.$f) }}</span>
                        @if ($atBranch && $cashOwn[$f] !== null)<button type="button" wire:click="inheritCashRule('{{ $f }}')" class="shrink-0 font-bold whitespace-nowrap text-brand-ink hover:underline">{{ $t('use_common') }}</button>@endif
                    </p>
                    {{-- Quatre choix ou plus : deux par ligne au téléphone plutôt qu'un seul orphelin. --}}
                    @php $cols = match (count($cashChoices[$f])) { 1 => 'grid-cols-1', 2 => 'grid-cols-2', 3 => 'grid-cols-3', 4 => 'grid-cols-2 sm:grid-cols-4', default => 'grid-cols-3 sm:grid-cols-5' }; @endphp
                    <div role="group" aria-labelledby="cash-{{ $f }}" aria-describedby="cash-{{ $f }}-hint" class="grid {{ $cols }} rounded-sm border border-line-control bg-surface p-0.5">
                        @foreach ($cashChoices[$f] as $o)
                            <button type="button" wire:key="c-{{ $f }}-{{ $o['value'] }}" wire:click="pickCashRule('{{ $f }}', {{ $o['value'] }})" aria-pressed="{{ $cash[$f] === $o['value'] ? 'true' : 'false' }}" @disabled($o['off'])
                                    @class(['ng-press min-h-11 rounded-[5px] px-2 text-[14px] font-bold tabular-nums whitespace-nowrap disabled:cursor-not-allowed disabled:opacity-35', 'bg-ink text-ink-inverse' => $cash[$f] === $o['value'], 'hover:bg-surface-sunken' => $cash[$f] !== $o['value']])>{{ $o['label'] }}</button>
                        @endforeach
                    </div>
                    @if ($errorField === 'cash_'.$f)
                        <p id="cash-{{ $f }}-hint" role="alert" class="flex items-center gap-1.5 text-[13px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="15" />{{ $error }}</p>
                    @else
                        <p id="cash-{{ $f }}-hint" class="text-[13px] text-ink-muted">{{ $t('cash_'.$f.'_hint') }}</p>
                    @endif
                </div>
            @endforeach

            <div class="grid gap-2.5 border-t border-line pt-4">
                <p class="{{ $label }}"><span id="cash-categories">{{ $t('categories') }}</span>
                    @if ($atBranch && $categoriesOwn)<button type="button" wire:click="inheritCategories" class="shrink-0 font-bold whitespace-nowrap text-brand-ink hover:underline">{{ $t('use_common') }}</button>@endif
                </p>
                <ul aria-labelledby="cash-categories" class="flex flex-wrap gap-1.5">
                    @foreach ($categories as $c)
                        <li wire:key="cat-{{ $c['key'] }}" @class(['inline-flex min-h-10 max-w-full items-center gap-1.5 rounded-full border border-line-control bg-surface ps-3 text-[14px] font-semibold', 'pe-1' => ! $c['fixed'], 'pe-3.5' => $c['fixed']])>
                            <x-ui.icon :name="$c['icon']" :size="15" class="shrink-0 text-ink-muted" /><span class="min-w-0 truncate">{{ $c['label'] }}</span>
                            @unless ($c['fixed'])
                                <button type="button" wire:click="removeCategory('{{ $c['key'] }}')" aria-label="{{ $t('category_remove', ['name' => $c['label']]) }}" class="ng-press grid size-8 shrink-0 place-items-center rounded-full text-ink-muted hover:bg-surface-sunken hover:text-ink"><x-ui.icon name="x" :size="15" /></button>
                            @endunless
                        </li>
                    @endforeach
                    @if (! $addingCategory && ! $categoriesFull)
                        <li><button type="button" wire:click="openCategory" class="ng-press inline-flex min-h-10 items-center gap-1.5 rounded-full border border-dashed border-ink-muted/60 px-3.5 text-[14px] font-bold hover:bg-surface-sunken"><x-ui.icon name="plus" :size="15" />{{ $t('category_add') }}</button></li>
                    @endif
                </ul>
                @if ($addingCategory)
                    <form wire:submit="addCategory" class="grid gap-2 rounded-sm border border-line bg-surface-sunken p-3">
                        <label for="new-category" class="text-[13px] font-semibold">{{ $t('category_name') }}</label>
                        <div class="flex flex-wrap gap-2">
                            <input id="new-category" type="text" wire:model="newCategory" maxlength="{{ $categoryMax }}" autocomplete="off" placeholder="{{ $t('category_placeholder') }}" x-init="$el.focus()"
                                   @if ($errorField === 'category') aria-invalid="true" aria-describedby="new-category-error" @endif class="{{ $field }} flex-1 basis-52">
                            <div class="flex gap-2">
                                <button type="submit" class="ng-press min-h-11 rounded-sm bg-ink px-4 text-[14px] font-bold text-ink-inverse">{{ $t('category_save') }}</button>
                                <button type="button" wire:click="closeCategory" class="ng-press min-h-11 rounded-sm px-3 text-[14px] font-bold hover:bg-surface">{{ $t('category_cancel') }}</button>
                            </div>
                        </div>
                        @if ($errorField === 'category')
                            <p id="new-category-error" role="alert" class="flex items-center gap-1.5 text-[13px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="15" />{{ $error }}</p>
                        @endif
                    </form>
                @elseif ($errorField === 'category')
                    <p role="alert" class="flex items-center gap-1.5 text-[13px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="15" />{{ $error }}</p>
                @endif
                @if ($removedCategories !== [])
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-[13px] text-ink-muted">{{ $t('category_put_back') }}</span>
                        @foreach ($removedCategories as $r)
                            <button type="button" wire:key="rc-{{ $r['key'] }}" wire:click="restoreCategory('{{ $r['key'] }}')" @disabled($categoriesFull) aria-label="{{ $t('category_restore', ['name' => $r['label']]) }}"
                                    class="ng-press inline-flex min-h-9 items-center gap-1 rounded-full border border-line-control bg-surface px-3 text-[13px] font-semibold text-ink-muted hover:bg-surface-sunken hover:text-ink disabled:cursor-not-allowed disabled:opacity-35"><x-ui.icon name="undo-2" :size="13" />{{ $r['label'] }}</button>
                        @endforeach
                    </div>
                @endif
                <p class="text-[13px] text-ink-muted">{{ $categoriesFull ? $t('categories_full', ['max' => count($categories)]) : $t('categories_hint') }}</p>
            </div>

            <p class="flex items-start gap-2 border-t border-line pt-4 text-[13px] text-ink-muted"><x-ui.icon name="info" :size="15" class="mt-px shrink-0" />{{ $coinSeries !== '' ? $t('coins_note', ['series' => $coinSeries]) : $t('coins_typed') }}</p>
        </section>

        {{-- Ardoise : l'autoriser, le plafond par client, le rappel par e-mail au client. --}}
        <section aria-labelledby="tab-title" class="grid grid-cols-1 content-start gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
            <div class="flex items-start gap-3.5">
                <div class="grid min-w-0 flex-1 gap-1">
                    <h2 id="tab-title" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="notebook-pen" :size="19" />{{ $t('tab') }}</h2>
                    <p class="text-[14px] text-ink-muted">{{ $tab['enabled'] ? $t('tab_hint') : $t('tab_off_hint') }}</p>
                    @if ($atBranch && $tabOwn['enabled'] !== null)<button type="button" wire:click="inheritTab('enabled')" class="justify-self-start text-[13px] font-bold text-brand-ink hover:underline">{{ $t('use_common') }}</button>@endif
                </div>
                <button type="button" role="switch" aria-checked="{{ $tab['enabled'] ? 'true' : 'false' }}" aria-label="{{ $t('tab_switch') }}" wire:click="switchTab" class="{{ $switch }} mt-1"><span class="{{ $knob }}"></span></button>
            </div>
            @if ($tab['enabled'])
                @foreach (['limit' => $tabLimits, 'remind' => $tabDays] as $f => $options)
                    <div class="grid gap-2">
                        <p class="{{ $label }}"><span id="tab-{{ $f }}">{{ $t('tab_'.$f) }}</span>
                            @if ($atBranch && $tabOwn[$f] !== null)<button type="button" wire:click="inheritTab('{{ $f }}')" class="font-bold text-brand-ink hover:underline">{{ $t('use_common') }}</button>@endif
                        </p>
                        <div role="group" aria-labelledby="tab-{{ $f }}" class="flex flex-wrap rounded-sm border border-line-control bg-surface p-0.5">
                            @foreach ($options as $o)
                                @php $value = is_array($o) ? $o['value'] : $o; @endphp
                                <button type="button" wire:key="t-{{ $f }}-{{ $value }}" wire:click="pickTabRule('{{ $f }}', {{ $value }})" aria-pressed="{{ $tab[$f] === $value ? 'true' : 'false' }}"
                                        @class(['ng-press min-h-11 flex-1 rounded-[5px] px-3 text-[14px] font-bold tabular-nums whitespace-nowrap', 'bg-ink text-ink-inverse' => $tab[$f] === $value, 'hover:bg-surface-sunken' => $tab[$f] !== $value])>{{ is_array($o) ? $o['label'] : trans_choice('sales::sales.receipt_settings.tab_days', $value, ['count' => $value]) }}</button>
                            @endforeach
                        </div>
                        @if ($errorField === 'tab_'.$f)
                            <p role="alert" class="flex items-center gap-1.5 text-[13px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="15" />{{ $error }}</p>
                        @endif
                    </div>
                @endforeach
                <p class="text-[13px] text-ink-muted">{{ $t('tab_rules_note') }}</p>
            @endif
        </section>

        {{-- Pro-forma : combien de jours il vaut, et si ses prix tiennent pendant ce temps. --}}
        <section aria-labelledby="quote-title" class="grid grid-cols-1 content-start gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
            <h2 id="quote-title" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="file-text" :size="19" />{{ $t('quote') }}</h2>
            <div class="grid gap-2">
                <p class="{{ $label }}"><span id="quote-days">{{ $t('quote_days') }}</span>
                    @if ($atBranch && $quoteOwn['days'] !== null)<button type="button" wire:click="inheritQuote('days')" class="font-bold text-brand-ink hover:underline">{{ $t('use_common') }}</button>@endif
                </p>
                <div role="group" aria-labelledby="quote-days" class="grid grid-cols-2 rounded-sm border border-line-control bg-surface p-0.5 sm:grid-cols-4">
                    @foreach ($quoteDays as $d)
                        <button type="button" wire:key="qd-{{ $d }}" wire:click="pickQuoteDays({{ $d }})" aria-pressed="{{ $quote['days'] === $d ? 'true' : 'false' }}"
                                @class(['ng-press min-h-11 rounded-[5px] px-3 text-[14px] font-bold tabular-nums whitespace-nowrap', 'bg-ink text-ink-inverse' => $quote['days'] === $d, 'hover:bg-surface-sunken' => $quote['days'] !== $d])>{{ trans_choice('sales::sales.receipt_settings.tab_days', $d, ['count' => $d]) }}</button>
                    @endforeach
                </div>
                @if ($errorField === 'quote_days')
                    <p role="alert" class="flex items-center gap-1.5 text-[13px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="15" />{{ $error }}</p>
                @endif
            </div>
            <div class="flex items-start gap-3.5 border-t border-line pt-4">
                <div class="grid min-w-0 flex-1 gap-1">
                    <p id="quote-hold" class="text-[15px] font-bold">{{ $t('quote_hold') }}</p>
                    <p class="text-[13px] text-ink-muted">{{ $quote['hold'] ? $t('quote_hold_on', ['days' => $quote['days']]) : $t('quote_hold_off') }}</p>
                    @if ($atBranch && $quoteOwn['hold'] !== null)<button type="button" wire:click="inheritQuote('hold')" class="justify-self-start text-[13px] font-bold text-brand-ink hover:underline">{{ $t('use_common') }}</button>@endif
                </div>
                <button type="button" role="switch" aria-checked="{{ $quote['hold'] ? 'true' : 'false' }}" aria-labelledby="quote-hold" wire:click="switchQuoteHold" class="{{ $switch }} mt-0.5"><span class="{{ $knob }}"></span></button>
            </div>
            <p class="text-[13px] text-ink-muted">{{ $t('quote_note') }}</p>
        </section>

        {{-- Moyens de paiement acceptés : salle par salle, ce que l'accueil encaisse au comptoir. Un tableau sur grand
             écran, une carte par salle au téléphone. --}}
        <section aria-labelledby="methods-title" class="grid grid-cols-1 content-start gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
            <div class="grid gap-1">
                <h2 id="methods-title" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="wallet" :size="19" />{{ $t('methods') }}</h2>
                <p class="text-[14px] text-ink-muted">{{ $t('methods_intro') }}</p>
            </div>
            <div class="@container">
                <div role="table" aria-labelledby="methods-title" class="grid">
                    <div role="row" class="hidden grid-cols-[minmax(0,1.4fr)_repeat(4,minmax(0,1fr))] gap-2 pb-2 text-[13px] font-bold text-ink-muted @min-[34rem]:grid">
                        <span role="columnheader">{{ $t('methods_branch') }}</span>
                        @foreach ($deskMethods as $m)<span role="columnheader" class="text-center">{{ $m->label() }}</span>@endforeach
                    </div>
                    @foreach ($methodRows as $row)
                        <div role="row" wire:key="mr-{{ $row['id'] }}" class="grid grid-cols-2 gap-x-3 gap-y-2.5 border-t border-line py-3 @min-[34rem]:grid-cols-[minmax(0,1.4fr)_repeat(4,minmax(0,1fr))] @min-[34rem]:items-center">
                            <span role="rowheader" class="col-span-2 font-bold @min-[34rem]:col-span-1">{{ $row['name'] }}</span>
                            @foreach ($deskMethods as $m)
                                @php $accepted = in_array($m->value, $row['accepted'], true); @endphp
                                <div role="cell" class="flex items-center gap-2.5 @min-[34rem]:justify-center">
                                    <button type="button" role="switch" wire:key="ms-{{ $row['id'] }}-{{ $m->value }}" wire:click="switchMethod({{ $row['id'] }}, '{{ $m->value }}')" aria-checked="{{ $accepted ? 'true' : 'false' }}"
                                            aria-label="{{ $t('method_at', ['method' => $m->label(), 'branch' => $row['name']]) }}" class="{{ $switch }}"><span class="{{ $knob }}"></span></button>
                                    <span aria-hidden="true" class="text-[14px] font-semibold @min-[34rem]:hidden">{{ $m->label() }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
            @if ($errorField === 'method')
                <p role="alert" class="flex items-center gap-1.5 text-[13px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="15" />{{ $error }}</p>
            @endif
            <p class="text-[13px] text-ink-muted">{{ $t('methods_note') }}</p>
        </section>

        {{-- Factures normalisées (e-MECeF) : option coupée par défaut, réglée salle par salle (chaque salle a sa machine
             e-MECeF auprès de la DGI). Enregistrer ne l'allume pas ; l'interrupteur vérifie d'abord le compte. --}}
        @php $e = fn (string $key, array $replace = []): string => __('sales::sales.emecef.settings.'.$key, $replace); @endphp
        <section aria-labelledby="emecef-title" class="grid grid-cols-1 content-start gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
            <div class="grid gap-1">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="emecef-title" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="qr-code" :size="19" />{{ $e('title') }}</h2>
                    @if ($atBranch)
                        <span @class(['inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[12px] font-bold', 'bg-success-soft text-success' => $emecef['enabled'] ?? false, 'bg-surface-sunken text-ink-muted' => ! ($emecef['enabled'] ?? false)])>
                            <span aria-hidden="true" @class(['size-2 rounded-full', 'bg-success' => $emecef['enabled'] ?? false, 'bg-ink-muted' => ! ($emecef['enabled'] ?? false)])></span>{{ ($emecef['enabled'] ?? false) ? $e('on') : $e('off') }}
                        </span>
                    @endif
                </div>
                <p class="text-[14px] text-ink-muted">{{ $e('intro') }}</p>
            </div>
            @if (! $atBranch)
                <p class="flex items-start gap-2 rounded-sm bg-surface-sunken px-3 py-2.5 text-[13px] font-semibold text-ink-muted"><x-ui.icon name="info" :size="16" class="mt-px shrink-0" />{{ $e('pick_branch') }}</p>
            @else
                <form wire:submit="saveEmecef" class="grid gap-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="emecef-ifu" class="{{ $label }}">{{ $e('ifu') }}</label>
                            <input id="emecef-ifu" type="text" wire:model="emecefIfu" inputmode="numeric" maxlength="20" autocomplete="off" spellcheck="false" placeholder="3201234567890" aria-describedby="emecef-ifu-hint" class="{{ $field }} font-mono tabular-nums placeholder:font-sans">
                            <p id="emecef-ifu-hint" class="mt-1 text-[13px] text-ink-muted">{{ $e('ifu_hint') }}</p>
                        </div>
                        <div>
                            <label for="emecef-token" class="{{ $label }}">{{ $e('token') }}</label>
                            <input id="emecef-token" type="password" wire:model="emecefToken" autocomplete="new-password" spellcheck="false" placeholder="{{ $emecef !== null ? $e('token_kept') : '' }}" aria-describedby="emecef-token-hint" class="{{ $field }} font-mono placeholder:font-sans">
                            <p id="emecef-token-hint" class="mt-1 text-[13px] text-ink-muted">{{ $e('token_hint') }}</p>
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-1">
                            <p class="{{ $label }}"><span id="emecef-mode">{{ $e('mode') }}</span></p>
                            <div role="radiogroup" aria-labelledby="emecef-mode" class="grid grid-cols-2 rounded-sm border border-line-control bg-surface p-0.5">
                                @foreach ($emecefModes as $m)
                                    <button type="button" role="radio" wire:key="em-{{ $m->value }}" wire:click="$set('emecefMode', '{{ $m->value }}')" aria-checked="{{ $emecefMode === $m->value ? 'true' : 'false' }}"
                                            @class(['ng-press min-h-11 rounded-[5px] px-3 text-[14px] font-bold', 'bg-ink text-ink-inverse' => $emecefMode === $m->value, 'hover:bg-surface-sunken' => $emecefMode !== $m->value])>{{ $e('modes.'.$m->value) }}</button>
                                @endforeach
                            </div>
                            <p class="text-[13px] text-ink-muted">{{ $e('mode_hint') }}</p>
                        </div>
                        <div class="grid gap-1">
                            <p class="{{ $label }}"><span id="emecef-group">{{ $e('group') }}</span></p>
                            <div role="radiogroup" aria-labelledby="emecef-group" class="grid grid-cols-3 rounded-sm border border-line-control bg-surface p-0.5">
                                @foreach ($emecefGroups as $g)
                                    <button type="button" role="radio" wire:key="eg-{{ $g->value }}" wire:click="$set('emecefGroup', '{{ $g->value }}')" aria-checked="{{ $emecefGroup === $g->value ? 'true' : 'false' }}"
                                            @class(['ng-press min-h-11 rounded-[5px] px-2 text-[14px] font-bold', 'bg-ink text-ink-inverse' => $emecefGroup === $g->value, 'hover:bg-surface-sunken' => $emecefGroup !== $g->value])>{{ $e('groups.'.$g->value) }}</button>
                                @endforeach
                            </div>
                            <p class="text-[13px] text-ink-muted">{{ $e('group_hint') }}</p>
                        </div>
                    </div>
                    <div>
                        <button type="submit" class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-4 text-[15px] font-bold hover:bg-surface-sunken"><x-ui.icon name="check" :size="17" />{{ $e('save') }}</button>
                    </div>
                </form>
                <div class="flex items-start gap-3.5 border-t border-line pt-4">
                    <div class="grid min-w-0 flex-1 gap-1">
                        <p id="emecef-switch" class="text-[15px] font-bold">{{ $e('switch') }}</p>
                        <p class="text-[13px] text-ink-muted">
                            @if ($emecef === null){{ $e('switch_first') }}
                            @elseif ($emecef['enabled']){{ $e('switch_on', ['nim' => $emecef['nim'] !== '' ? $emecef['nim'] : '—', 'at' => $emecef['checked']]) }}
                            @else{{ $e('switch_off') }}@endif
                        </p>
                    </div>
                    <button type="button" role="switch" aria-checked="{{ ($emecef['enabled'] ?? false) ? 'true' : 'false' }}" aria-labelledby="emecef-switch" wire:click="switchEmecef" @disabled($emecef === null)
                            class="{{ $switch }} mt-0.5 disabled:cursor-not-allowed disabled:opacity-40"><span class="{{ $knob }}"></span></button>
                </div>
                @if ($errorField === 'emecef')
                    <p role="alert" class="flex items-start gap-1.5 text-[13px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="15" class="mt-px shrink-0" />{{ $error }}</p>
                @endif
                <p class="text-[13px] text-ink-muted">{{ $e('note') }}</p>
            @endif
        </section>

        {{-- Qui est prévenu : une carte qui s'ouvre sur les 13 événements de caisse et les rôles prévenus dans NOGYM. Une case = un clic ;
             « Toutes les salles » règle chaque salle, et une case allumée dans certaines salles seulement est à moitié pleine. --}}
        @php $a = fn (string $key, array $replace = []): string => __('sales::sales.alerts_grid.'.$key, $replace); @endphp
        <section id="qui-est-prevenu" aria-labelledby="alerts-title" class="grid grid-cols-1 content-start rounded-md border border-line bg-surface"
                 x-data="{ open: window.location.hash === '#qui-est-prevenu' }">
            <button type="button" x-on:click="open = ! open" :aria-expanded="open.toString()" aria-controls="alerts-body"
                    class="ng-press flex min-h-[72px] items-center gap-3 rounded-md p-4 text-left hover:bg-surface-sunken/60 sm:px-5">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-[10px] bg-ink text-[#ffb54d]"><x-ui.icon name="bell" :size="20" /></span>
                <span class="min-w-0 flex-1">
                    <span id="alerts-title" class="block text-[16px] font-extrabold">{{ $a('title') }}</span>
                    <span class="block text-[14px] text-ink-muted">{{ $a('summary', ['count' => count(\App\Modules\Sales\Queries\AlertGrid::rows())]) }}</span>
                </span>
                <x-ui.icon name="chevron-down" :size="20" class="shrink-0 transition-transform" x-bind:class="open ? 'rotate-180' : ''" />
            </button>
            <div id="alerts-body" x-show="open" x-cloak class="grid gap-4 border-t border-line p-4 sm:p-5">
                <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-2">
                    <p class="max-w-[62ch] text-[14px] text-ink-muted">{{ $atBranch ? $a('intro_branch', ['branch' => $branch->name]) : $a('intro_all') }}</p>
                    @if ($canAllRules)
                        <a href="{{ route('notifications.rules') }}" wire:navigate class="ng-press inline-flex min-h-9 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-sm px-2 text-[13px] font-bold text-brand-ink hover:bg-surface-sunken">
                            {{ $a('all_rules') }}<x-ui.icon name="arrow-right" :size="15" />
                        </a>
                    @endif
                </div>
                @if (! $canAlerts)
                    <p class="flex items-start gap-2 rounded-sm bg-surface-sunken px-3 py-2.5 text-[13px] font-semibold text-ink-muted"><x-ui.icon name="lock" :size="16" class="mt-px shrink-0" />{{ $a('read_only') }}</p>
                @endif
                <div class="@container">
                    <div role="table" aria-labelledby="alerts-title" class="grid">
                        <div role="row" class="hidden grid-cols-[minmax(0,1fr)_repeat(3,5.25rem)] items-end pb-2 text-[12px] font-bold uppercase tracking-[.04em] text-ink-muted @min-[34rem]:grid">
                            <span role="columnheader" class="px-1">{{ $a('event') }}</span>
                            @foreach (\App\Modules\Sales\Queries\AlertGrid::WHO as $who)
                                <span role="columnheader" class="text-center">{{ $a('who.'.$who) }}</span>
                            @endforeach
                        </div>
                        @foreach ($alerts as $group => $lines)
                            <div role="row" wire:key="ag-{{ $group }}" class="border-t border-line pb-1 pt-3">
                                <span role="rowheader" class="flex items-center gap-2 px-1 text-[13px] font-extrabold uppercase tracking-[.05em]"><x-ui.icon :name="['drawer' => 'banknote', 'sales' => 'receipt', 'tab' => 'notebook-pen', 'stock' => 'package'][$group]" :size="15" />{{ $a('groups.'.$group) }}</span>
                            </div>
                            @foreach ($lines as $line)
                                <div role="row" wire:key="al-{{ $line['row'] }}" class="grid grid-cols-3 gap-x-1 gap-y-1.5 border-t border-line/60 py-2.5 @min-[34rem]:grid-cols-[minmax(0,1fr)_repeat(3,5.25rem)] @min-[34rem]:items-center @min-[34rem]:py-2">
                                    <div role="rowheader" class="col-span-3 min-w-0 px-1 @min-[34rem]:col-span-1">
                                        <span class="block text-[15px] font-bold leading-snug">{{ $a('rows.'.$line['row'].'.label') }}</span>
                                        <span class="block text-[13px] text-ink-muted">{{ $a('rows.'.$line['row'].'.hint') }}</span>
                                    </div>
                                    @foreach ($line['state'] as $who => $on)
                                        <span role="cell" class="flex flex-col items-center gap-0.5">
                                            <button type="button" wire:click="alert('{{ $line['row'] }}', '{{ $who }}')" wire:loading.attr="disabled" wire:target="alert"
                                                    aria-pressed="{{ $on === 'on' ? 'true' : ($on === 'mixed' ? 'mixed' : 'false') }}"
                                                    aria-label="{{ $a('who.'.$who) }} : {{ $a('rows.'.$line['row'].'.label') }}"
                                                    title="{{ $a('cell_'.$on) }}" @disabled(! $canAlerts)
                                                    @class([
                                                        'ng-press inline-flex size-10 items-center justify-center rounded-full transition-colors disabled:cursor-not-allowed disabled:opacity-60',
                                                        'bg-ink text-ink-inverse hover:bg-[#3a3a37]' => $on === 'on',
                                                        'border-[1.5px] border-ink bg-surface text-ink' => $on === 'mixed',
                                                        'border-[1.5px] border-dashed border-line-control text-ink-muted/0 hover:border-ink-muted hover:text-ink-muted' => $on === 'off',
                                                    ])>
                                                <x-ui.icon :name="$on === 'mixed' ? 'minus' : 'check'" :size="16" :stroke="2" />
                                            </button>
                                            <span class="text-[11px] font-semibold text-ink-muted @min-[34rem]:hidden" aria-hidden="true">{{ $a('who.'.$who) }}</span>
                                        </span>
                                    @endforeach
                                </div>
                            @endforeach
                        @endforeach
                    </div>
                </div>
                @if ($errorField === 'alert')
                    <p role="alert" class="flex items-center gap-1.5 text-[13px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="15" />{{ $error }}</p>
                @endif
                <p class="text-[13px] text-ink-muted">{{ $atBranch ? $a('footer') : $a('footer_all') }}</p>
            </div>
        </section>
        </div>

        <aside aria-label="{{ $t('preview') }}" class="grid grid-cols-1 gap-3 lg:sticky lg:top-20">
            <p class="text-[12px] font-bold uppercase tracking-wider text-ink-muted">{{ $t('preview') }}</p>
            <div class="flex justify-center overflow-hidden rounded-md bg-surface-sunken px-3 py-5">
                <div @class(['shadow-[0_10px_20px_-14px_rgb(29_29_27/0.6)]', 'origin-top scale-[0.42] -mb-[58%] w-[190mm]' => ! $format->isThermal()])>
                    @include('sales::partials.receipt-paper', ['r' => $preview, 'qr' => false, 'sample' => true])
                </div>
            </div>
        </aside>
    </div>
</div>
