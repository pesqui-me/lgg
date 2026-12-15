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
