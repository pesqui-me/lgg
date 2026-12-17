{{-- Réglages › Trésorerie (direction) : les comptes, puis où arrivent les paiements de la caisse,
     pour toutes les salles et salle par salle. Le tiroir à droite crée ou modifie un compte. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('finance::finance.settings.'.$key, $replace);
    $select = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-2 text-[14px] focus:border-ink focus:outline-none';
    $who = fn ($a): string => $a->branch_id !== null ? $t('who.branch') : ($a->managers_see ? $t('who.common_managers') : $t('who.direction'));
@endphp
<div class="grid grid-cols-1 gap-6">
    <header class="grid max-w-[62ch] gap-1">
        <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ $t('title') }}</h1>
        <p class="text-ink-muted">{{ $t('intro') }}</p>
    </header>

    @if ($notice !== '')
        <div wire:key="notice-{{ md5($notice.microtime()) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 2600)" x-show="show" x-transition.opacity.duration.300ms
             class="pointer-events-none fixed inset-x-0 bottom-6 z-50 flex justify-center px-4">
            <p role="status" class="flex items-center gap-2 rounded-sm bg-ink px-4 py-3 text-[15px] font-semibold text-ink-inverse shadow-lg">
                <x-ui.icon name="check" :size="18" :stroke="2" class="shrink-0" />{{ $notice }}
            </p>
        </div>
    @endif
    @if ($error !== '' && $editing === '')
        <p role="alert" class="flex items-center gap-2 rounded-sm border border-danger/40 bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger">
            <x-ui.icon name="circle-alert" :size="18" class="shrink-0" />{{ $error }}
        </p>
    @endif

    <section aria-labelledby="accounts-title" class="grid min-w-0 gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="grid gap-1">
                <h2 id="accounts-title" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="vault" :size="19" />{{ $t('accounts') }}</h2>
                <p class="max-w-[70ch] text-[14px] text-ink-muted">{{ $t('accounts_hint') }}</p>
            </div>
            @unless ($empty)
                <x-ui.button wire:click="newAccount"><x-ui.icon name="plus" :size="18" />{{ $t('add') }}</x-ui.button>
            @endunless
        </div>

        @if ($empty)
            <div class="grid justify-items-start gap-3 rounded-sm bg-surface-sunken p-4">
                <p class="font-bold">{{ $t('starter.title') }}</p>
                <p class="max-w-[70ch] text-[14px] text-ink-muted">{{ $t('starter.text', ['count' => count($branches)]) }}</p>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button wire:click="startAccounts" wire:loading.attr="disabled" wire:target="startAccounts"><x-ui.icon name="sparkles" :size="18" />{{ $t('starter.go') }}</x-ui.button>
                    <x-ui.button variant="secondary" wire:click="newAccount"><x-ui.icon name="plus" :size="18" />{{ $t('starter.manual') }}</x-ui.button>
                </div>
            </div>
        @else
            <ul class="grid divide-y divide-line border-y border-line md:hidden">
                @foreach ($accounts as $a)
                    @php $balance = \App\Support\Money\Money::of($sums[$a->id] ?? 0, $a->currency); @endphp
                    <li wire:key="accm-{{ $a->public_id }}" @class(['flex items-start gap-3 py-3', 'opacity-60' => $a->isArchived()])>
                        <x-ui.icon :name="$a->kind->icon()" :size="18" class="mt-0.5 text-ink-muted" />
                        <div class="min-w-0 flex-1">
                            <p class="font-bold">{{ $a->title() }}</p>
                            <p class="text-[13px] text-ink-muted">{{ $a->kind->label() }} · {{ $a->branch_id === null ? __('finance::finance.common') : ($branches[$a->branch_id] ?? '') }}@if ($a->isArchived()) · {{ $t('archived') }}@endif</p>
                            <p class="text-[13px] text-ink-muted">{{ $who($a) }}</p>
                            <p @class(['mt-1 font-bold tabular-nums', 'text-danger' => $balance->isNegative()])>{{ $balance->format($locale) }}</p>
                        </div>
                        @if ($a->isArchived())
                            <button type="button" wire:click="restore('{{ $a->public_id }}')" class="ng-press min-h-11 shrink-0 rounded-sm px-2 text-[13px] font-bold text-brand-ink hover:bg-surface-sunken">{{ $t('restore') }}</button>
                        @else
                            <button type="button" wire:click="editAccount('{{ $a->public_id }}')" class="ng-press inline-flex min-h-11 shrink-0 items-center gap-1 rounded-sm px-2 text-[13px] font-bold text-brand-ink hover:bg-surface-sunken"><x-ui.icon name="pencil" :size="14" />{{ $t('edit') }}</button>
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="hidden overflow-x-auto md:block">
                <table class="w-full min-w-[40rem] text-left text-[14px]">
                    <thead class="border-b border-line text-[12px] font-bold uppercase tracking-wide text-ink-muted">
                        <tr>
                            <th scope="col" class="py-2 pr-3">{{ $t('col.name') }}</th>
                            <th scope="col" class="py-2 pr-3">{{ $t('col.kind') }}</th>
                            <th scope="col" class="py-2 pr-3">{{ $t('col.branch') }}</th>
                            <th scope="col" class="py-2 pr-3">{{ $t('col.who') }}</th>
                            <th scope="col" class="py-2 pr-3 text-right">{{ $t('col.opening') }}</th>
                            <th scope="col" class="py-2 pr-3 text-right">{{ $t('col.balance') }}</th>
                            <th scope="col" class="py-2"><span class="sr-only">{{ $t('col.actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($accounts as $a)
                            @php $balance = \App\Support\Money\Money::of($sums[$a->id] ?? 0, $a->currency); @endphp
                            <tr wire:key="acc-{{ $a->public_id }}" @class(['opacity-60' => $a->isArchived()])>
                                <th scope="row" class="py-2.5 pr-3 font-bold">
                                    <span class="flex items-center gap-2"><x-ui.icon :name="$a->kind->icon()" :size="16" class="text-ink-muted" />{{ $a->title() }}</span>
                                    @if ($a->isArchived())<span class="ml-6 text-[12px] font-semibold text-ink-muted">{{ $t('archived') }}</span>@endif
                                </th>
                                <td class="py-2.5 pr-3">{{ $a->kind->label() }}</td>
                                <td class="py-2.5 pr-3">{{ $a->branch_id === null ? __('finance::finance.common') : ($branches[$a->branch_id] ?? '') }}</td>
                                <td class="py-2.5 pr-3 text-ink-muted">{{ $who($a) }}</td>
                                <td class="py-2.5 pr-3 text-right tabular-nums">{{ $openings[$a->id]->format($locale) }}</td>
                                <td @class(['py-2.5 pr-3 text-right font-bold tabular-nums', 'text-danger' => $balance->isNegative()])>{{ $balance->format($locale) }}</td>
                                <td class="py-2.5 text-right">
                                    @if ($a->isArchived())
                                        <button type="button" wire:click="restore('{{ $a->public_id }}')" class="ng-press min-h-9 rounded-sm px-2 text-[13px] font-bold text-brand-ink hover:bg-surface-sunken">{{ $t('restore') }}</button>
                                    @else
                                        <button type="button" wire:click="editAccount('{{ $a->public_id }}')" class="ng-press inline-flex min-h-9 items-center gap-1 rounded-sm px-2 text-[13px] font-bold text-brand-ink hover:bg-surface-sunken"><x-ui.icon name="pencil" :size="14" />{{ $t('edit') }}</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($archivedCount > 0)
                <label class="inline-flex items-center gap-2 text-[14px] text-ink-muted">
                    <input type="checkbox" wire:model.live="showArchived" class="size-4 accent-ink">{{ trans_choice('finance::finance.settings.show_archived', $archivedCount, ['count' => $archivedCount]) }}
                </label>
            @endif
        @endif
    </section>

    <section aria-labelledby="routes-title" class="grid min-w-0 gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
        <div class="grid gap-1">
            <h2 id="routes-title" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="arrow-right-left" :size="19" />{{ $t('routes.title') }}</h2>
            <p class="max-w-[70ch] text-[14px] text-ink-muted">{{ $t('routes.hint') }}</p>
        </div>
        @if ($errorField === 'route' && $error !== '')
            <p role="alert" class="flex items-center gap-2 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="16" />{{ $error }}</p>
        @endif
        <div class="grid gap-4 md:hidden">
            <p class="flex items-start gap-2 text-[14px]"><x-ui.icon name="banknote" :size="16" class="mt-0.5 text-ink-muted" /><span><span class="font-bold">{{ $t('routes.cash') }}</span> · <span class="text-ink-muted">{{ $t('routes.cash_text') }}</span></span></p>
            @foreach (['all' => $t('routes.all')] + $branches as $scope => $scopeName)
                <div wire:key="rm-{{ $scope }}" class="grid gap-3 rounded-sm border border-line p-3">
                    <p class="text-[13px] font-bold uppercase tracking-wide text-ink-muted">{{ $scopeName }}</p>
                    @foreach ($grid as $line)
                        @php $cell = $line['cells'][(string) $scope]; @endphp
                        <div wire:key="rm-{{ $scope }}-{{ $line['method']->value }}">
                            <label for="mroute-{{ $line['method']->value }}-{{ $scope }}" class="mb-1 block text-[13px] font-semibold">{{ $line['method']->label() }}</label>
                            @include('finance::partials.route-select', ['id' => 'mroute-'.$line['method']->value.'-'.$scope])
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
        <div class="hidden overflow-x-auto md:block">
            <table class="w-full min-w-[44rem] text-left text-[14px]">
                <thead class="border-b border-line text-[12px] font-bold uppercase tracking-wide text-ink-muted">
                    <tr>
                        <th scope="col" class="w-36 py-2 pr-3">{{ $t('routes.method') }}</th>
                        <th scope="col" class="py-2 pr-3">{{ $t('routes.all') }}</th>
                        @foreach ($branches as $id => $branchName)
                            <th scope="col" wire:key="rh-{{ $id }}" class="py-2 pr-3">{{ $branchName }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-line align-top">
                    <tr>
                        <th scope="row" class="py-3 pr-3 font-bold"><span class="flex items-center gap-2"><x-ui.icon name="banknote" :size="16" class="text-ink-muted" />{{ $t('routes.cash') }}</span></th>
                        <td colspan="{{ count($branches) + 1 }}" class="py-3 pr-3 text-ink-muted">{{ $t('routes.cash_text') }}</td>
                    </tr>
                    @foreach ($grid as $line)
                        <tr wire:key="r-{{ $line['method']->value }}">
                            <th scope="row" class="py-3 pr-3 font-bold">{{ $line['method']->label() }}</th>
                            @foreach ($line['cells'] as $scope => $cell)
                                <td wire:key="c-{{ $line['method']->value }}-{{ $scope }}" class="py-3 pr-3">
                                    <label for="route-{{ $line['method']->value }}-{{ $scope }}" class="sr-only">{{ $line['method']->label() }} · {{ $scope === 'all' ? $t('routes.all') : ($branches[(int) $scope] ?? '') }}</label>
                                    @include('finance::partials.route-select', ['id' => 'route-'.$line['method']->value.'-'.$scope])
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="text-[13px] text-ink-muted">{{ $t('routes.footer') }}</p>
    </section>

    <section aria-labelledby="cats-title" class="grid min-w-0 gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="grid gap-1">
                <h2 id="cats-title" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="tag" :size="19" />{{ $t('categories.title') }}
                    @if ($pendingCount > 0)<span class="rounded-full bg-warning-soft px-2 py-0.5 text-[13px] font-bold text-warning">{{ trans_choice('finance::finance.settings.categories.pending_count', $pendingCount, ['count' => $pendingCount]) }}</span>@endif
                </h2>
                <p class="max-w-[70ch] text-[14px] text-ink-muted">{{ $t('categories.hint') }}</p>
                <p class="max-w-[70ch] text-[13px] text-ink-muted">{{ $t('categories.ledger_hint') }}</p>
            </div>
            <label class="flex cursor-pointer items-center gap-2 text-[14px] font-semibold">
                <input type="checkbox" wire:model.live="showArchivedCategories" class="size-4 accent-ink">{{ $t('categories.show_archived') }}
            </label>
        </div>
        @if ($errorField === 'category' && $error !== '')
            <p role="alert" class="flex items-center gap-2 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="16" />{{ $error }}</p>
        @endif
        @php
            $catInput = 'h-10 min-w-0 flex-1 rounded-sm border border-line-control bg-surface px-3 text-[15px] focus:border-ink focus:outline-none';
        @endphp
        <div class="grid gap-6 lg:grid-cols-2">
            @foreach ($categoryTree as $flow => $groupsOfFlow)
                <div wire:key="flow-{{ $flow }}" class="grid content-start gap-3">
                    <h3 class="text-[15px] font-extrabold">{{ $t('categories.flow_'.$flow) }}</h3>
                    @foreach ($groupsOfFlow as $g)
                        @php $grp = $g['group']; @endphp
                        <div wire:key="cg-{{ $grp->public_id }}" class="grid gap-1 rounded-sm border border-line p-3">
                            @include('finance::partials.category-row', ['c' => $grp, 'isGroup' => true])
                            <ul class="grid gap-0.5 pl-3">
                                @foreach ($g['items'] as $c)
                                    <li wire:key="ci-{{ $c->public_id }}">@include('finance::partials.category-row', ['c' => $c, 'isGroup' => false])</li>
                                @endforeach
                            </ul>
                            @if ($catEditing === 'new:'.$grp->public_id)
                                <form wire:submit="saveCategory" class="flex items-center gap-2 pl-3">
                                    <label for="cat-new-{{ $grp->public_id }}" class="sr-only">{{ $t('categories.name') }}</label>
                                    <input id="cat-new-{{ $grp->public_id }}" type="text" wire:model="catName" maxlength="40" class="{{ $catInput }}" placeholder="{{ $t('categories.name') }}" autofocus>
                                    <x-ui.button type="submit" class="h-10 px-3">{{ $t('categories.add') }}</x-ui.button>
                                    <x-ui.button variant="ghost" wire:click="closeCategory" class="h-10 px-3">{{ __('finance::finance.cancel') }}</x-ui.button>
                                </form>
                            @elseif (! $grp->isArchived())
                                <button type="button" wire:click="editCategory('new:{{ $grp->public_id }}')" class="inline-flex min-h-9 items-center gap-1.5 justify-self-start rounded-sm px-3 text-[14px] font-bold text-brand-ink hover:bg-surface-sunken">
                                    <x-ui.icon name="plus" :size="15" />{{ $t('categories.add_in') }}
                                </button>
                            @endif
                        </div>
                    @endforeach
                    @if ($catEditing === 'group:'.$flow)
                        <form wire:submit="saveCategory" class="flex items-center gap-2">
                            <label for="cat-group-{{ $flow }}" class="sr-only">{{ $t('categories.group_name') }}</label>
                            <input id="cat-group-{{ $flow }}" type="text" wire:model="catName" maxlength="40" class="{{ $catInput }}" placeholder="{{ $t('categories.group_name') }}" autofocus>
                            <x-ui.button type="submit" class="h-10 px-3">{{ $t('categories.add') }}</x-ui.button>
                            <x-ui.button variant="ghost" wire:click="closeCategory" class="h-10 px-3">{{ __('finance::finance.cancel') }}</x-ui.button>
                        </form>
                    @else
                        <button type="button" wire:click="editCategory('group:{{ $flow }}')" class="inline-flex min-h-9 items-center gap-1.5 justify-self-start rounded-sm px-2 text-[14px] font-bold text-brand-ink hover:bg-surface-sunken">
                            <x-ui.icon name="plus" :size="15" />{{ $t('categories.add_group') }}
                        </button>
                    @endif
                </div>
            @endforeach
        </div>
    </section>

    <section aria-labelledby="approvals-title" class="grid min-w-0 gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
        @php
            $ap = fn (string $key, array $replace = []): string => __('finance::finance.settings.approvals.'.$key, $replace);
            $fmt = fn (int $v): string => \App\Support\Money\Money::fromDecimal((string) $v, $orgCurrency)->format($locale);
            $sel = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[15px] focus:border-ink focus:outline-none';
            $mode = fn (bool $before): string => $before ? $ap('before') : $ap('after');
        @endphp
        <div class="grid gap-1">
            <h2 id="approvals-title" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="stamp" :size="19" />{{ $ap('title') }}</h2>
            <p class="max-w-[70ch] text-[14px] text-ink-muted">{{ $ap('hint') }}</p>
        </div>
        @if ($errorField === 'approval' && $error !== '')
            <p role="alert" class="flex items-center gap-2 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="16" />{{ $error }}</p>
        @endif
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($approvalRules as $scope => $r)
                @php
                    $sc = (string) $scope;
                    $up = $sc === 'all' ? $t('rules.inherit_nogym') : $t('rules.inherit_all');
                    $e = $r['effective'];
                @endphp
                <div wire:key="ap-{{ $sc }}" class="grid content-start gap-3 rounded-sm border border-line p-3">
                    <p class="text-[13px] font-bold uppercase tracking-wide text-ink-muted">{{ $sc === 'all' ? $t('routes.all') : ($branches[(int) $scope] ?? '') }}</p>
                    <div>
                        <label for="ap-on-{{ $sc }}" class="mb-1 block text-[13px] font-semibold">{{ $ap('on') }}</label>
                        <select id="ap-on-{{ $sc }}" class="{{ $sel }}" wire:change="setApproval('{{ $sc }}', 'on', $event.target.value)">
                            <option value="" @selected($r['own']['on'] === null)>{{ $up }} · {{ $e['on'] ? $ap('on_yes') : $ap('on_no') }}</option>
                            <option value="yes" @selected($r['own']['on'] === true)>{{ $ap('on_yes') }}</option>
                            <option value="no" @selected($r['own']['on'] === false)>{{ $ap('on_no') }}</option>
                        </select>
                    </div>
                    @if ($e['on'])
                        <div>
                            <label for="ap-free-{{ $sc }}" class="mb-1 block text-[13px] font-semibold">{{ $ap('free') }}</label>
                            <select id="ap-free-{{ $sc }}" class="{{ $sel }}" wire:change="setApproval('{{ $sc }}', 'free', $event.target.value)">
                                <option value="" @selected($r['own']['free'] === null)>{{ $up }} · {{ $e['free'] === 0 ? $ap('free_none') : $ap('below', ['amount' => $fmt($e['free'])]) }}</option>
                                @foreach ($freeChoices as $v)
                                    <option value="{{ $v }}" @selected($r['own']['free'] === $v)>{{ $v === 0 ? $ap('free_none') : $ap('below', ['amount' => $fmt($v)]) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="ap-mgr-{{ $sc }}" class="mb-1 block text-[13px] font-semibold">{{ $ap('manager') }}</label>
                            <select id="ap-mgr-{{ $sc }}" class="{{ $sel }}" wire:change="setApproval('{{ $sc }}', 'manager', $event.target.value)">
                                <option value="" @selected($r['own']['manager'] === null)>{{ $up }} · {{ $ap('up_to', ['amount' => $fmt($e['manager'])]) }}</option>
                                @foreach ($managerChoices as $v)
                                    <option value="{{ $v }}" @selected($r['own']['manager'] === $v)>{{ $ap('up_to', ['amount' => $fmt($v)]) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="ap-mid-{{ $sc }}" class="mb-1 block text-[13px] font-semibold">{{ $ap('mid_mode') }}</label>
                            <select id="ap-mid-{{ $sc }}" class="{{ $sel }}" wire:change="setApproval('{{ $sc }}', 'mid_before', $event.target.value)">
                                <option value="" @selected($r['own']['mid_before'] === null)>{{ $up }} · {{ $mode($e['mid_before']) }}</option>
                                <option value="no" @selected($r['own']['mid_before'] === false)>{{ $ap('after') }}</option>
                                <option value="yes" @selected($r['own']['mid_before'] === true)>{{ $ap('before') }}</option>
                            </select>
                        </div>
                        <div>
                            <label for="ap-high-{{ $sc }}" class="mb-1 block text-[13px] font-semibold">{{ $ap('high_mode') }}</label>
                            <select id="ap-high-{{ $sc }}" class="{{ $sel }}" wire:change="setApproval('{{ $sc }}', 'high_before', $event.target.value)">
                                <option value="" @selected($r['own']['high_before'] === null)>{{ $up }} · {{ $mode($e['high_before']) }}</option>
                                <option value="no" @selected($r['own']['high_before'] === false)>{{ $ap('after') }}</option>
                                <option value="yes" @selected($r['own']['high_before'] === true)>{{ $ap('before') }}</option>
                            </select>
                        </div>
                        <p class="text-[13px] text-ink-muted">{{ $ap('summary', ['free' => $fmt($e['free']), 'manager' => $fmt(max($e['manager'], $e['free']))]) }}</p>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="grid gap-2">
            <h3 class="text-[15px] font-extrabold">{{ $ap('exceptions') }}</h3>
            <p class="max-w-[70ch] text-[13px] text-ink-muted">{{ $ap('exceptions_hint') }}</p>
            <ul class="grid gap-2">
                @foreach ($outCategories->whereNotNull('approval') as $c)
                    <li wire:key="exc-{{ $c->public_id }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-sm border border-line px-3 py-2">
                        <span class="min-w-0 flex-1 font-bold">{{ $c->path() }}</span>
                        <label for="exc-{{ $c->public_id }}" class="sr-only">{{ $c->path() }}</label>
                        <select id="exc-{{ $c->public_id }}" class="{{ $sel }} sm:w-72" wire:change="setCategoryApproval('{{ $c->public_id }}', $event.target.value)">
                            @foreach (\App\Modules\Finance\Enums\CategoryApproval::cases() as $case)
                                <option value="{{ $case->value }}" @selected($c->approval === $case)>{{ $case->label() }}</option>
                            @endforeach
                            <option value="">{{ $ap('exception_remove') }}</option>
                        </select>
                    </li>
                @endforeach
            </ul>
            @php $free = $outCategories->whereNull('approval'); @endphp
            @if ($free->isNotEmpty())
                <div class="max-w-md">
                    <label for="exc-add" class="sr-only">{{ $ap('exception_add') }}</label>
                    <select id="exc-add" class="{{ $sel }}" wire:change="setCategoryApproval($event.target.value, 'direction_before')">
                        <option value="">+ {{ $ap('exception_add') }}</option>
                        @foreach ($free as $c)
                            <option value="{{ $c->public_id }}">{{ $c->path() }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>
    </section>

    <section aria-labelledby="rules-title" class="grid min-w-0 gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
        <div class="grid gap-1">
            <h2 id="rules-title" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="hand-coins" :size="19" />{{ $t('rules.title') }}</h2>
            <p class="max-w-[70ch] text-[14px] text-ink-muted">{{ $t('rules.hint') }}</p>
        </div>
        @if ($errorField === 'rule' && $error !== '')
            <p role="alert" class="flex items-center gap-2 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="16" />{{ $error }}</p>
        @endif
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($rules as $scope => $r)
                @php
                    $sc = (string) $scope;
                    $select = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[15px] focus:border-ink focus:outline-none';
                    $up = $sc === 'all' ? $t('rules.inherit_nogym') : $t('rules.inherit_all');
                @endphp
                <div wire:key="rule-{{ $sc }}" class="grid content-start gap-3 rounded-sm border border-line p-3">
                    <p class="text-[13px] font-bold uppercase tracking-wide text-ink-muted">{{ $sc === 'all' ? $t('routes.all') : ($branches[(int) $scope] ?? '') }}</p>
                    <div>
                        <label for="rule-safe-{{ $sc }}" class="mb-1 block text-[13px] font-semibold">{{ $t('rules.to_safe') }}</label>
                        <select id="rule-safe-{{ $sc }}" class="{{ $select }}" wire:change="setRule('{{ $sc }}', 'to_safe', $event.target.value)">
                            <option value="" @selected($r['own']['to_safe'] === null)>{{ $up }} · {{ $r['effective']['to_safe'] ? $t('rules.safe') : $t('rules.hand') }}</option>
                            <option value="hand" @selected($r['own']['to_safe'] === false)>{{ $t('rules.hand') }}</option>
                            <option value="safe" @selected($r['own']['to_safe'] === true)>{{ $t('rules.safe') }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="rule-held-{{ $sc }}" class="mb-1 block text-[13px] font-semibold">{{ $t('rules.held') }}</label>
                        <select id="rule-held-{{ $sc }}" class="{{ $select }}" wire:change="setRule('{{ $sc }}', 'held', $event.target.value)">
                            <option value="" @selected($r['own']['held'] === null)>{{ $up }} · {{ $r['effective']['held'] === 0 ? $t('rules.never') : trans_choice('finance::finance.settings.rules.days', $r['effective']['held'], ['count' => $r['effective']['held']]) }}</option>
                            @foreach ($heldChoices as $d)
                                <option value="{{ $d }}" @selected($r['own']['held'] === $d)>{{ $d === 0 ? $t('rules.never') : trans_choice('finance::finance.settings.rules.days', $d, ['count' => $d]) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="rule-receipt-{{ $sc }}" class="mb-1 block text-[13px] font-semibold">{{ $t('rules.receipt') }}</label>
                        <select id="rule-receipt-{{ $sc }}" class="{{ $select }}" wire:change="setRule('{{ $sc }}', 'receipt', $event.target.value)">
                            <option value="" @selected($r['own']['receipt'] === null)>{{ $up }} · {{ $r['effective']['receipt'] === 0 ? $t('rules.never') : $t('rules.above', ['amount' => \App\Support\Money\Money::fromDecimal((string) $r['effective']['receipt'], $orgCurrency)->format($locale)]) }}</option>
                            @foreach ($receiptChoices as $a)
                                <option value="{{ $a }}" @selected($r['own']['receipt'] === $a)>{{ $a === 0 ? $t('rules.never') : $t('rules.above', ['amount' => \App\Support\Money\Money::fromDecimal((string) $a, $orgCurrency)->format($locale)]) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="rule-bill-{{ $sc }}" class="mb-1 block text-[13px] font-semibold">{{ $t('rules.bill') }}</label>
                        <select id="rule-bill-{{ $sc }}" class="{{ $select }}" wire:change="setRule('{{ $sc }}', 'bill', $event.target.value)">
                            <option value="" @selected($r['own']['bill'] === null)>{{ $up }} · {{ $r['effective']['bill'] === 0 ? $t('rules.bill_same_day') : trans_choice('finance::finance.settings.rules.days_before', $r['effective']['bill'], ['count' => $r['effective']['bill']]) }}</option>
                            @foreach ($billChoices as $d)
                                <option value="{{ $d }}" @selected($r['own']['bill'] === $d)>{{ $d === 0 ? $t('rules.bill_same_day') : trans_choice('finance::finance.settings.rules.days_before', $d, ['count' => $d]) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="rule-budget-{{ $sc }}" class="mb-1 block text-[13px] font-semibold">{{ $t('rules.budget') }}</label>
                        <select id="rule-budget-{{ $sc }}" class="{{ $select }}" wire:change="setRule('{{ $sc }}', 'budget', $event.target.value)">
                            <option value="" @selected($r['own']['budget'] === null)>{{ $up }} · {{ $r['effective']['budget'] === 0 ? $t('rules.budget_over') : $t('rules.budget_at', ['pct' => $r['effective']['budget']]) }}</option>
                            @foreach ($budgetChoices as $p)
                                <option value="{{ $p }}" @selected($r['own']['budget'] === $p)>{{ $p === 0 ? $t('rules.budget_over') : $t('rules.budget_at', ['pct' => $p]) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endforeach
        </div>
        <p class="text-[13px] text-ink-muted">{{ $t('rules.footer') }}</p>
    </section>

    <section aria-labelledby="closing-title" class="grid min-w-0 gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
        <div class="grid gap-1">
            <h2 id="closing-title" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="lock" :size="19" />{{ __('finance::finance.closing.title') }}</h2>
            <p class="max-w-[70ch] text-[14px] text-ink-muted">{{ __('finance::finance.closing.hint') }}</p>
        </div>
        @if ($errorField === 'closing' && $error !== '')
            <p role="alert" class="flex items-center gap-2 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="16" />{{ $error }}</p>
        @endif
        @if ($closed !== [])
            <ul class="grid divide-y divide-line border-y border-line">
                @foreach ($closed as $c)
                    @php $m = \Carbon\CarbonImmutable::parse($c['month']); @endphp
                    <li wire:key="closed-{{ $c['month'] }}" class="flex flex-wrap items-center justify-between gap-3 py-2.5">
                        <div>
                            <p class="font-bold first-letter:uppercase">{{ $m->locale($locale)->isoFormat('MMMM YYYY') }}</p>
                            <p class="text-[13px] text-ink-muted">{{ __('finance::finance.closing.closed_by', ['name' => $closers[$c['closed_by']] ?? '', 'when' => \Carbon\CarbonImmutable::parse($c['closed_at'])->locale($locale)->isoFormat('D MMM')]) }}</p>
                        </div>
                        <button type="button" wire:click="closeMonth('{{ $m->format('Y-m') }}', false)" wire:confirm="{{ __('finance::finance.closing.reopen_confirm') }}" class="h-10 rounded-sm px-3 text-[14px] font-bold text-ink-muted hover:bg-surface-sunken hover:text-ink">{{ __('finance::finance.closing.reopen') }}</button>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="text-[14px] text-ink-muted">{{ __('finance::finance.closing.none') }}</p>
        @endif
        @if ($closable !== [])
            <div class="flex flex-wrap gap-2">
                @foreach ($closable as $m)
                    <x-ui.button variant="secondary" wire:click="closeMonth('{{ $m->format('Y-m') }}', true)" wire:confirm="{{ __('finance::finance.closing.close_confirm', ['month' => $m->locale($locale)->isoFormat('MMMM YYYY')]) }}" class="h-11"><x-ui.icon name="lock" :size="16" />{{ __('finance::finance.closing.close', ['month' => $m->locale($locale)->isoFormat('MMMM')]) }}</x-ui.button>
                @endforeach
            </div>
        @endif
    </section>

    @if ($editing !== '')
        @include('finance::partials.account-drawer')
    @endif
</div>
