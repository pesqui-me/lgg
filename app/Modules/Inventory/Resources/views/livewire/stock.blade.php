{{-- « Produits et stock » d'une salle. En tête ce qui demande d'agir ; le tableau devient une
     feuille de comptage pendant l'inventaire ; réception, fiche et historique en tiroirs. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('inventory::inventory.'.$key, $replace);
    $chip = 'ng-press inline-flex min-h-10 shrink-0 items-center gap-1.5 rounded-sm border px-3 py-1.5 text-sm font-bold';
    $on = 'border-ink bg-ink text-ink-inverse';
    $off = 'border-line-control bg-surface hover:border-ink';
    $signed = fn (int $n): string => $n > 0 ? '+'.$n : ($n < 0 ? "\u{2212}".abs($n) : '0');
@endphp
<div class="grid grid-cols-1 gap-4">
    <header class="flex flex-wrap items-center gap-x-5 gap-y-3">
        <div class="min-w-0">
            <h1 class="text-[34px] font-extrabold leading-none tracking-tight ng-condensed">{{ $t('title') }}</h1>
            <p class="mt-1 text-[13px] text-ink-muted">
                {{ $branchName }} · {{ trans_choice('inventory::inventory.products_count', $products, ['count' => $products]) }}
                @if ($value !== '')
                    · {{ $t('value', ['value' => $value]) }}
                @endif
            </p>
        </div>
        @if ($branches !== [])
            <div role="group" aria-label="{{ $t('branch') }}" class="flex flex-wrap gap-1 rounded-sm bg-surface-sunken p-1">
                @foreach ($branches as $id => $name)
                    <button type="button" wire:key="branch-{{ $id }}" wire:click="showBranch({{ $id }})" aria-pressed="{{ $branch === $id ? 'true' : 'false' }}" @disabled($counting)
                            @class(['ng-press h-9 rounded-xs px-3 text-sm font-bold disabled:opacity-60', 'bg-surface shadow-sm' => $branch === $id, 'text-ink-muted hover:text-ink' => $branch !== $id])>{{ $name }}</button>
                @endforeach
            </div>
        @endif
        @if (! $counting)
            <div class="ml-auto flex flex-wrap gap-2.5">
                @if ($canCount && $products > 0)
                    <x-ui.button variant="secondary" wire:click="startCount" class="h-12"><x-ui.icon name="clipboard-check" :size="18" />{{ $t('count.start') }}</x-ui.button>
                @endif
                @if ($canReceive && $products > 0)
                    <x-ui.button variant="dark" wire:click="openReceive" class="h-12"><x-ui.icon name="truck" :size="18" />{{ $t('receive.open') }}</x-ui.button>
                @endif
                @if ($canManage)
                    <x-ui.button wire:click="newProduct" class="h-12"><x-ui.icon name="plus" :size="20" />{{ $t('product.new') }}</x-ui.button>
                @endif
            </div>
        @endif
    </header>

    @if ($notice !== '')
        <p role="status" wire:key="notice-{{ md5($notice) }}" class="flex items-center gap-2 rounded-sm border border-success/30 bg-success-soft px-4 py-3 text-[15px] font-semibold text-success">
            <x-ui.icon name="circle-check" :size="18" />{{ $notice }}
        </p>
    @endif
    @if ($error !== '')
        <p role="alert" class="flex items-center gap-2 rounded-sm border border-danger/40 bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger">
            <x-ui.icon name="circle-alert" :size="18" />{{ $error }}
        </p>
    @endif

    @if ($counting)
        <section class="flex items-start gap-3 rounded-md border border-brand/40 bg-brand-soft px-4 py-3.5">
            <x-ui.icon name="clipboard-check" :size="22" class="mt-0.5 shrink-0 text-brand-ink" />
            <div>
                <h2 class="text-[16px] font-extrabold">{{ $t('count.title') }}</h2>
                <p class="mt-0.5 text-[14px]">{{ $t('count.help') }}</p>
            </div>
        </section>
    @elseif ($alerts !== [])
        <section aria-label="{{ $t('alerts.label') }}" class="grid grid-cols-1 gap-3 [grid-template-columns:repeat(auto-fill,minmax(min(100%,20rem),1fr))]">
            @foreach (array_slice($alerts, 0, 4) as $alert)
                @php $negative = $alert['kind'] === 'negative'; @endphp
                <div wire:key="alert-{{ $alert['publicId'] }}" @class(['flex items-start gap-3 rounded-md border p-4', 'border-danger/30 bg-danger-soft' => $negative, 'border-warning/30 bg-warning-soft' => ! $negative])>
                    <x-ui.icon name="triangle-alert" :size="20" @class(['mt-0.5 shrink-0', 'text-danger' => $negative, 'text-warning' => ! $negative]) />
                    <div class="min-w-0 flex-1">
                        <p @class(['text-[15px] font-extrabold', 'text-danger' => $negative, 'text-warning' => ! $negative])>
                            {{ $negative ? $t('alerts.negative_title', ['name' => $alert['name'], 'stock' => $signed($alert['stock'])]) : $t('alerts.low_title', ['name' => $alert['name'], 'stock' => $alert['stock']]) }}
                        </p>
                        <p class="mt-0.5 text-[14px] text-ink">{{ $negative ? $t('alerts.negative_text') : $t('alerts.low_text', ['threshold' => $alert['threshold']]) }}</p>
                        @if ($canReceive)
                            <x-ui.button variant="secondary" wire:click="openReceive('{{ $alert['publicId'] }}')" class="mt-2.5 h-10 px-3 text-sm">{{ $t('receive.open_for') }}</x-ui.button>
                        @endif
                    </div>
                </div>
            @endforeach
        </section>
        @if (count($alerts) > 4)
            <button type="button" wire:click="pick('reorder')" class="justify-self-start text-[13px] font-semibold text-brand-ink hover:underline">{{ trans_choice('inventory::inventory.alerts.more', count($alerts) - 4, ['count' => count($alerts) - 4]) }}</button>
        @endif
    @endif

    @if ($products === 0 && $filter !== 'archived')
        <section class="flex max-w-[52rem] flex-col gap-4 rounded-md border border-line bg-surface p-6 sm:p-7">
            <div class="flex items-start gap-4">
                <span class="flex size-12 shrink-0 items-center justify-center rounded-sm bg-brand-soft text-brand-ink"><x-ui.icon name="package" :size="24" /></span>
                <div>
                    <h2 class="text-2xl font-extrabold tracking-tight ng-condensed">{{ $t('empty.title') }}</h2>
                    <p class="mt-1 max-w-[60ch] text-[15px] text-ink-muted">{{ $canManage ? $t('empty.text_manage') : $t('empty.text') }}</p>
                </div>
            </div>
            @if ($canManage)
                <div><x-ui.button wire:click="newProduct" class="h-12"><x-ui.icon name="plus" :size="20" />{{ $t('empty.cta') }}</x-ui.button></div>
            @endif
        </section>
    @else
        @if (! $counting)
            <div role="group" aria-label="{{ $t('filters.label') }}" class="-mx-1 flex min-w-0 gap-2 overflow-x-auto px-1 pb-1 [scrollbar-width:thin]">
                @foreach ($chips as $c)
                    <button type="button" wire:key="chip-{{ $c['key'] }}" wire:click="pick('{{ $c['key'] }}')" aria-pressed="{{ $filter === $c['key'] ? 'true' : 'false' }}" class="{{ $chip }} {{ $filter === $c['key'] ? $on : $off }}">
                        {{ $c['label'] }}
                        <span @class(['tabular-nums', 'text-brand' => $filter === $c['key'], 'text-brand-ink' => $filter !== $c['key']])>{{ $c['count'] }}</span>
                    </button>
                @endforeach
            </div>
        @endif

        <div class="overflow-hidden rounded-md border border-line bg-surface">
            @if ($rows === [])
                <p class="px-5 py-8 text-center text-[15px] text-ink-muted">{{ $t('filters.none') }}</p>
            @else
                <table class="w-full text-left max-md:block">
                    <thead class="max-md:hidden">
                        <tr class="text-[12px] font-bold uppercase tracking-[.04em] text-ink-muted">
                            <th scope="col" class="h-10 px-5">{{ $t('cols.product') }}</th>
                            @if ($counting)
                                <th scope="col" class="px-3 text-right">{{ $t('cols.expected') }}</th>
                                <th scope="col" class="px-3">{{ $t('cols.counted') }}</th>
                                <th scope="col" class="px-5">{{ $t('cols.gap') }}</th>
                            @else
                                <th scope="col" class="px-3 text-right">{{ $t('cols.price') }}</th>
                                <th scope="col" class="px-3 text-right">{{ $t('cols.cost') }}</th>
                                <th scope="col" class="px-3">{{ $t('cols.stock') }}</th>
                                <th scope="col" class="px-3 text-right">{{ $t('cols.threshold') }}</th>
                                <th scope="col" class="px-3 text-right">{{ $t('cols.sold') }}</th>
                                <th scope="col" class="px-5"><span class="sr-only">{{ $t('cols.actions') }}</span></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="max-md:block">
                        @foreach ($rows as $row)
                            @php
                                $id = $row['publicId'];
                                $typed = trim((string) ($counted[$id] ?? ''));
                                $hasCount = $typed !== '' && ctype_digit($typed);
                                $gap = $hasCount ? (int) $typed - $row['stock'] : null;
                            @endphp
                            <tr wire:key="row-{{ $id }}" @class(['border-t border-line align-middle max-md:grid max-md:px-4 max-md:py-3 md:first:border-t-0', 'max-md:grid-cols-1 max-md:gap-2.5' => $counting, 'max-md:grid-cols-[minmax(0,1fr)_auto] max-md:gap-x-3 max-md:gap-y-1' => ! $counting, 'bg-danger-soft/40' => ! $counting && $row['state'] === 'negative', 'opacity-70' => $row['archived']])>
                                <th scope="row" @class(['px-5 py-3 font-normal max-md:p-0', 'max-md:row-span-2 max-md:self-center' => ! $counting])>
                                    <button type="button" wire:click="openHistory('{{ $id }}')" class="ng-press group flex min-w-0 items-center gap-3 text-left" title="{{ $t('history.open') }}">
                                        @if ($row['photo'])
                                            <img src="{{ $row['photo'] }}" alt="" class="size-11 shrink-0 rounded-sm border border-line bg-white object-contain" loading="lazy">
                                        @else
                                            <span class="flex size-11 shrink-0 items-center justify-center rounded-sm bg-surface-sunken text-ink-muted"><x-ui.icon :name="$row['icon']" :size="22" /></span>
                                        @endif
                                        <span class="min-w-0">
                                            <span class="block truncate text-[15px] font-bold group-hover:underline">{{ $row['name'] }}</span>
                                            <span class="block text-[12px] text-ink-muted"><span class="font-mono">{{ $row['code'] }}</span> · {{ $row['categoryLabel'] }}@if ($row['archived']) · {{ $t('archived') }}@endif</span>
                                            @unless ($counting)
                                                <span class="mt-0.5 block whitespace-nowrap text-[13px] font-semibold tabular-nums md:hidden">{{ $row['price'] }}@if ($row['margin'] !== null)<span class="font-normal text-ink-muted"> · {{ $t('margin', ['percent' => $row['margin']]) }}</span>@endif</span>
                                            @endunless
                                        </span>
                                    </button>
                                </th>
                                @if ($counting)
                                    <td class="px-3 py-3 text-right font-semibold tabular-nums max-md:hidden">{{ $row['stock'] < 0 ? $signed($row['stock']) : $row['stock'] }}</td>
                                    <td class="px-3 py-3 max-md:p-0">
                                        <div class="flex items-center gap-2">
                                            <label class="sr-only" for="count-{{ $id }}">{{ $t('count.label', ['name' => $row['name']]) }}</label>
                                            <input id="count-{{ $id }}" type="text" inputmode="numeric" autocomplete="off" maxlength="6" wire:model.live.debounce.250ms="counted.{{ $id }}" placeholder="–"
                                                   @class(['h-11 w-24 rounded-sm border bg-surface px-3 text-right text-[17px] font-bold tabular-nums outline-none focus:border-ink', 'border-danger' => $errors->has('counted.'.$id), 'border-line-control' => ! $errors->has('counted.'.$id)])>
                                            <button type="button" wire:click="confirmExpected('{{ $id }}')" class="ng-press inline-flex h-11 items-center gap-1 rounded-sm border border-line-control px-3 text-sm font-bold hover:border-ink" aria-label="{{ $t('count.same_for', ['name' => $row['name']]) }}"><x-ui.icon name="check" :size="16" />{{ $t('count.same') }}</button>
                                            <span class="ml-auto text-right text-[13px] text-ink-muted md:hidden">{{ $t('cols.expected') }}<span class="block text-[17px] font-bold tabular-nums text-ink">{{ $row['stock'] < 0 ? $signed($row['stock']) : $row['stock'] }}</span></span>
                                        </div>
                                        @error('counted.'.$id) <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
                                    </td>
                                    <td @class(['px-5 py-3 max-md:p-0', 'max-md:hidden' => $gap === null])>
                                        @if ($gap === null)
                                            <span class="text-[13px] text-ink-muted">{{ $t('count.not_counted') }}</span>
                                        @elseif ($gap === 0)
                                            <x-ui.badge tone="success"><x-ui.icon name="check" :size="13" />{{ $t('count.ok') }}</x-ui.badge>
                                        @else
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <x-ui.badge :tone="$gap < 0 ? 'danger' : 'info'" class="text-[13px] tabular-nums">{{ $signed($gap) }}</x-ui.badge>
                                                @if ($gap > 0)
                                                    <span class="text-[13px] text-ink-muted">{{ $t('count.surplus') }}</span>
                                                    <button type="button" wire:click="openReceive('{{ $id }}')" class="ng-press inline-flex h-9 items-center text-[13px] font-bold text-brand-ink hover:underline">{{ $t('count.surplus_receive') }}</button>
                                                @else
                                                    @foreach ($reasonsList as $why)
                                                        <button type="button" wire:click="pickReason('{{ $id }}', '{{ $why->value }}')" aria-pressed="{{ ($reasons[$id] ?? '') === $why->value ? 'true' : 'false' }}"
                                                                class="ng-press inline-flex h-9 items-center rounded-sm border px-2.5 text-[13px] font-bold {{ ($reasons[$id] ?? '') === $why->value ? $on : $off }}">{{ $why->label() }}</button>
                                                    @endforeach
                                                @endif
                                            </div>
                                            @error('reasons.'.$id) <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
                                        @endif
                                    </td>
                                @else
                                    <td class="px-3 py-3 text-right tabular-nums max-md:hidden">
                                        <span class="whitespace-nowrap font-semibold">{{ $row['price'] }}</span>
                                    </td>
                                    <td class="px-3 py-3 text-right tabular-nums max-md:hidden">
                                        <span class="whitespace-nowrap text-ink-muted">
                                            @if ($row['cost'] !== null)
                                                {{ $row['cost'] }}@if ($row['margin'] !== null)<span class="block text-[12px]">{{ $t('margin', ['percent' => $row['margin']]) }}</span>@endif
                                            @else
                                                –
                                            @endif
                                        </span>
                                    </td>
                                    <td class="px-3 py-3 max-md:col-start-2 max-md:row-start-1 max-md:self-end max-md:justify-self-end max-md:p-0">
                                        <span class="sr-only md:hidden">{{ $t('cols.stock') }}</span>
                                        @if ($row['state'] === 'negative')
                                            <x-ui.badge tone="danger" class="text-[13px] tabular-nums"><span class="size-1.5 rounded-full bg-current"></span>{{ $signed($row['stock']) }} · {{ $t('state.negative') }}</x-ui.badge>
                                        @elseif ($row['state'] === 'low')
                                            <x-ui.badge tone="warning" class="text-[13px] tabular-nums"><span class="size-1.5 rounded-full bg-current"></span>{{ $row['stock'] }} · {{ $t('state.low') }}</x-ui.badge>
                                        @else
                                            <x-ui.badge class="text-[13px] tabular-nums"><span class="size-1.5 rounded-full bg-current opacity-60"></span>{{ $row['stock'] }}</x-ui.badge>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-right tabular-nums text-ink-muted max-md:hidden">{{ $row['threshold'] > 0 ? $row['threshold'] : '–' }}</td>
                                    <td class="px-3 py-3 text-right tabular-nums max-md:hidden">{{ $row['sold'] }}</td>
                                    <td class="px-5 py-3 max-md:col-start-2 max-md:row-start-2 max-md:-mr-2 max-md:p-0">
                                        <div class="flex items-center justify-end gap-1.5 max-md:gap-0">
                                            @if ($row['archived'])
                                                @if ($canManage)
                                                    <x-ui.button variant="secondary" wire:click="restoreProduct('{{ $id }}')" class="h-10 px-3 text-sm"><x-ui.icon name="undo-2" :size="16" />{{ $t('product.restore') }}</x-ui.button>
                                                @endif
                                            @else
                                                @if ($canReceive)
                                                    <button type="button" wire:click="openReceive('{{ $id }}')" class="ng-press inline-flex size-10 items-center justify-center rounded-sm text-ink hover:bg-surface-sunken" aria-label="{{ $t('receive.for', ['name' => $row['name']]) }}" title="{{ $t('receive.open') }}"><x-ui.icon name="truck" :size="18" /></button>
                                                @endif
                                                <button type="button" wire:click="openHistory('{{ $id }}')" class="ng-press inline-flex size-10 items-center justify-center rounded-sm text-ink hover:bg-surface-sunken" aria-label="{{ $t('history.for', ['name' => $row['name']]) }}" title="{{ $t('history.open') }}"><x-ui.icon name="history" :size="18" /></button>
                                                @if ($canManage)
                                                    <button type="button" wire:click="editProduct('{{ $id }}')" class="ng-press inline-flex size-10 items-center justify-center rounded-sm text-ink hover:bg-surface-sunken" aria-label="{{ $t('product.edit_for', ['name' => $row['name']]) }}" title="{{ $t('product.edit') }}"><x-ui.icon name="pencil" :size="18" /></button>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        @if (! $counting && ! $canManage)
            <p class="text-[13px] text-ink-muted">{{ $t('footnote') }}</p>
        @endif
    @endif

    @if ($counting && $countSummary !== null)
        <div class="sticky bottom-0 z-30 -mx-4 border-t border-line bg-surface/95 px-4 py-3 shadow-[0_-8px_24px_-16px_rgba(0,0,0,.35)] backdrop-blur sm:-mx-6 sm:px-6 lg:-mx-7 lg:px-7">
            <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
                <p class="text-[15px] font-semibold" aria-live="polite">
                    {{ trans_choice('inventory::inventory.count.summary', $countSummary['counted'], ['count' => $countSummary['counted']]) }}
                    · {{ trans_choice('inventory::inventory.count.summary_gaps', $countSummary['gaps'], ['count' => $countSummary['gaps']]) }}
                    @if ($countSummary['missing'] > 0)
                        <span class="text-danger">· {{ trans_choice('inventory::inventory.count.summary_missing', $countSummary['missing'], ['count' => $countSummary['missing']]) }}</span>
                    @endif
                </p>
                <div class="ml-auto flex gap-2 max-sm:w-full">
                    <x-ui.button variant="ghost" wire:click="cancelCount" class="h-12 whitespace-nowrap max-sm:flex-1 max-sm:px-2">{{ $t('count.cancel') }}</x-ui.button>
                    <x-ui.button wire:click="validateCount" wire:loading.attr="disabled" wire:target="validateCount" class="h-12 whitespace-nowrap max-sm:flex-[1.3] max-sm:px-2" :disabled="$countSummary['counted'] === 0 || $countSummary['missing'] > 0">
                        <x-ui.icon name="check" :size="18" />{{ $t('count.validate') }}
                    </x-ui.button>
                </div>
            </div>
        </div>
    @endif

    @if ($receive !== null)
        @include('inventory::partials.receive-drawer')
    @endif
    @if ($product !== null)
        @include('inventory::partials.product-drawer')
    @endif
    @if ($history !== null)
        @include('inventory::partials.history-drawer')
    @endif
</div>
