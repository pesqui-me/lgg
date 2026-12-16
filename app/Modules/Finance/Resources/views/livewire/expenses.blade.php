{{-- Trésorerie › Dépenses : à gauche, noter une dépense (ou une entrée, un apport, un prélèvement) ;
     à droite, celles du mois, sorties de caisse comprises. Rien n'est bloqué : on signale. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('finance::finance.expenses.'.$key, $replace);
    $field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[16px] focus:border-ink focus:outline-none aria-invalid:border-danger';
    $chip = fn (bool $on): string => 'ng-press inline-flex min-h-10 items-center gap-1.5 rounded-full border px-3.5 text-[14px] font-bold '.($on ? 'border-ink bg-ink text-ink-inverse' : 'border-line-control bg-surface hover:border-ink');
    $err = fn (string $f): bool => $error !== '' && $errorField === $f;
    $abs = fn ($m): string => ($m->isNegative() ? $m->negate() : $m)->format($locale);
@endphp
<div class="grid grid-cols-1 gap-5">
    <header class="grid gap-3">
        <div class="grid max-w-[62ch] gap-1">
            <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ __('finance::finance.title') }}</h1>
            <p class="text-ink-muted">{{ $t('intro') }}</p>
        </div>
        @include('finance::partials.tabs', ['current' => 'finance.expenses'])
    </header>

    @if ($notice !== '')
        <div wire:key="notice-{{ md5($notice.microtime()) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 2600)" x-show="show" x-transition.opacity.duration.300ms
             class="pointer-events-none fixed inset-x-0 bottom-6 z-50 flex justify-center px-4">
            <p role="status" class="flex items-center gap-2 rounded-sm bg-ink px-4 py-3 text-[15px] font-semibold text-ink-inverse shadow-lg">
                <x-ui.icon name="check" :size="18" :stroke="2" class="shrink-0" />{{ $notice }}
            </p>
        </div>
    @endif

    <livewire:finance.approvals />

    <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,30rem)_minmax(0,1fr)]">
        @if ($canSpend)
            <form wire:submit="save" class="grid min-w-0 gap-5 rounded-md border border-line bg-surface p-4 sm:p-5" aria-labelledby="new-title">
                <h2 id="new-title" class="text-[19px] font-extrabold">{{ $t('new') }}</h2>

                <div class="flex flex-wrap gap-2" role="group" aria-label="{{ $t('kind') }}">
                    @foreach ($kinds as $k)
                        <button type="button" wire:click="pickKind('{{ $k->value }}')" aria-pressed="{{ $kindNow === $k ? 'true' : 'false' }}" class="{{ $chip($kindNow === $k) }}">
                            <x-ui.icon :name="$k->icon()" :size="16" />{{ $k->label() }}
                        </button>
                    @endforeach
                </div>
                @if ($kindNow->ownerOnly())
                    <p class="-mt-2 text-[13px] text-ink-muted">{{ $t('owner_hint') }}</p>
                @endif

                @if ($consolidated)
                    <div class="grid gap-1.5">
                        <label for="e-branch" class="text-[13px] font-semibold">{{ $t('branch') }}</label>
                        <select id="e-branch" wire:model.live="branch" class="{{ $field }}">
                            @foreach ($branches as $id => $name)
                                <option value="{{ $id }}" @selected($branchId === $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="grid gap-1.5">
                    <label for="e-amount" class="text-[13px] font-semibold">{{ $t('amount') }}</label>
                    <div class="flex items-center gap-2">
                        <input id="e-amount" type="text" wire:model.live.debounce.400ms="amount" inputmode="numeric" autocomplete="off" placeholder="0" class="{{ $field }} text-right text-[20px] font-extrabold tabular-nums" @if ($err('amount')) aria-invalid="true" @endif>
                        <span class="shrink-0 text-[14px] font-semibold text-ink-muted">F</span>
                    </div>
                    @if ($err('amount'))<p role="alert" class="text-[13px] font-semibold text-danger">{{ $error }}</p>@endif
                </div>

                <div class="grid gap-1.5">
                    <p class="text-[13px] font-semibold" id="e-day-label">{{ $t('date') }}</p>
                    <div class="flex flex-wrap gap-2" role="group" aria-labelledby="e-day-label">
                        @foreach (['today', 'yesterday', 'other'] as $d)
                            <button type="button" wire:click="pickDay('{{ $d }}')" aria-pressed="{{ $day === $d ? 'true' : 'false' }}" class="{{ $chip($day === $d) }}">{{ $t('day_'.$d) }}</button>
                        @endforeach
                    </div>
                    @if ($day === 'other')
                        <label for="e-date" class="sr-only">{{ $t('date') }}</label>
                        <input id="e-date" type="date" wire:model="dateOther" max="{{ $today->toDateString() }}" @unless ($direction) min="{{ $today->subDays($backdate)->toDateString() }}" @endunless class="{{ $field }}" @if ($err('date')) aria-invalid="true" @endif>
                        <p class="text-[13px] text-ink-muted">{{ $direction ? $t('date_hint_direction') : $t('date_hint', ['days' => $backdate]) }}</p>
                    @endif
                    @if ($err('date'))<p role="alert" class="text-[13px] font-semibold text-danger">{{ $error }}</p>@endif
                </div>

                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-[13px] font-semibold">{{ $kindNow->sign() < 0 ? $t('paid_with') : $t('received_on') }}</legend>
                    @if ($accounts->isEmpty())
                        <p class="text-[14px] text-ink-muted">{{ $t('no_account') }}</p>
                    @endif
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($accounts as $a)
                            @php $bal = \App\Support\Money\Money::of($sums[$a->id] ?? 0, $a->currency); @endphp
                            <label wire:key="acc-{{ $a->public_id }}" @class(['ng-press flex min-h-14 min-w-0 cursor-pointer items-center gap-3 rounded-sm border bg-surface px-3 py-2', 'border-ink ring-1 ring-ink' => $account === $a->public_id, 'border-line-control' => $account !== $a->public_id])>
                                <input type="radio" wire:model.live="account" value="{{ $a->public_id }}" class="sr-only">
                                <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-surface-sunken text-ink-muted"><x-ui.icon :name="$a->kind->icon()" :size="16" /></span>
                                <span class="min-w-0 flex-1 leading-tight">
                                    <span class="block break-words font-bold">{{ $a->title() }}</span>
                                    <span @class(['text-[13px] tabular-nums', 'text-danger' => $bal->isNegative(), 'text-ink-muted' => ! $bal->isNegative()])>{{ $bal->format($locale) }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @if ($err('account'))<p role="alert" class="text-[13px] font-semibold text-danger">{{ $error }}</p>@endif
                    @if ($after !== null)
                        <p role="status" class="flex items-start gap-2 rounded-sm border border-warning/40 bg-warning-soft px-3 py-2.5 text-[14px] font-semibold text-warning">
                            <x-ui.icon name="triangle-alert" :size="17" class="mt-0.5 shrink-0" />{{ $t('negative', ['after' => $after->format($locale)]) }}
                        </p>
                    @endif
                </fieldset>

                @if ($groups !== [])
                    <fieldset class="grid gap-3">
                        <legend class="mb-2 text-[13px] font-semibold">{{ $t('category') }}</legend>
                        @foreach ($groups as $g)
                            <div wire:key="grp-{{ $g['group']->public_id }}" class="grid gap-1.5">
                                <p class="text-[12px] font-bold uppercase tracking-wide text-ink-muted">{{ $g['group']->title() }}</p>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($g['items'] as $c)
                                        <label wire:key="cat-{{ $c->public_id }}" class="{{ $chip($category === $c->public_id) }} cursor-pointer">
                                            <input type="radio" wire:model.live="category" value="{{ $c->public_id }}" class="sr-only">{{ $c->title() }}
                                            @if ($c->isPending())<span class="sr-only"> · </span><span class="text-[11px] font-semibold opacity-75">{{ $t('pending') }}</span>@endif
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                        @if ($err('category'))<p role="alert" class="text-[13px] font-semibold text-danger">{{ $error }}</p>@endif
                        @if ($proposing)
                            <div class="grid gap-2 rounded-sm border border-line-control p-3">
                                <p class="text-[14px] font-bold">{{ $t('propose_title') }}</p>
                                <label for="p-group" class="sr-only">{{ $t('propose_group') }}</label>
                                <select id="p-group" wire:model="proposeGroup" class="{{ $field }}">
                                    <option value="">{{ $t('propose_group') }}</option>
                                    @foreach ($groups as $g)
                                        <option value="{{ $g['group']->public_id }}">{{ $g['group']->title() }}</option>
                                    @endforeach
                                </select>
                                <label for="p-name" class="sr-only">{{ $t('propose_name') }}</label>
                                <input id="p-name" type="text" wire:model="proposeName" maxlength="40" placeholder="{{ $t('propose_name') }}" class="{{ $field }}">
                                @if ($err('propose') || $err('name') || $err('parent'))<p role="alert" class="text-[13px] font-semibold text-danger">{{ $error }}</p>@endif
                                <p class="text-[13px] text-ink-muted">{{ $t('propose_hint') }}</p>
                                <div class="flex gap-2">
                                    <x-ui.button variant="secondary" wire:click="propose" class="h-10">{{ $t('propose_go') }}</x-ui.button>
                                    <x-ui.button variant="ghost" wire:click="$set('proposing', false)" class="h-10">{{ __('finance::finance.cancel') }}</x-ui.button>
                                </div>
                            </div>
                        @else
                            <button type="button" wire:click="$set('proposing', true)" class="inline-flex min-h-9 items-center gap-1.5 justify-self-start rounded-sm px-1 text-[14px] font-bold text-brand-ink hover:underline">
                                <x-ui.icon name="plus" :size="15" />{{ $direction ? $t('add_category') : $t('propose') }}
                            </button>
                        @endif
                    </fieldset>
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid content-start gap-1.5">
                        <label for="e-payee" class="text-[13px] font-semibold">{{ $kindNow->sign() < 0 ? $t('payee') : $t('payer') }}</label>
                        <input id="e-payee" type="text" wire:model="payee" list="e-payees" maxlength="120" autocomplete="off" placeholder="{{ $t('payee_placeholder') }}" class="{{ $field }}">
                        <datalist id="e-payees">@foreach ($payees as $p)<option value="{{ $p }}"></option>@endforeach</datalist>
                    </div>
                    <div class="grid content-start gap-1.5">
                        <label for="e-label" class="text-[13px] font-semibold">{{ $t('label') }}</label>
                        <input id="e-label" type="text" wire:model="label" maxlength="200" autocomplete="off" placeholder="{{ $t('label_placeholder') }}" class="{{ $field }}" @if ($err('label')) aria-invalid="true" @endif>
                        @if ($err('label'))<p role="alert" class="text-[13px] font-semibold text-danger">{{ $error }}</p>@endif
                    </div>
                </div>

                <div class="grid gap-2">
                    <p class="text-[13px] font-semibold">{{ $wantsReceipt ? $t('photo_wanted', ['amount' => \App\Support\Money\Money::fromDecimal((string) $receiptFrom, $spent->currency)->format($locale)]) : $t('photo') }}</p>
                    @if ($photoUrl !== null)
                        <div class="flex items-center gap-3 rounded-sm border border-line p-2.5">
                            <img src="{{ $photoUrl }}" alt="{{ $t('photo') }}" class="size-16 shrink-0 rounded-[6px] object-cover">
                            <p class="min-w-0 flex-1 text-[14px] font-bold text-success"><x-ui.icon name="check" :size="15" class="inline align-[-2px]" /> {{ $t('photo_taken') }}</p>
                            <button type="button" wire:click="dropPhoto" class="ng-press h-9 rounded-sm px-2.5 text-[14px] font-bold text-ink-muted hover:bg-surface-sunken hover:text-ink">{{ $t('photo_again') }}</button>
                        </div>
                    @else
                        <label @class(['ng-press flex h-12 cursor-pointer items-center justify-center gap-2 rounded-sm border-2 border-dashed text-[15px] font-bold hover:border-ink', 'border-warning text-warning' => $wantsReceipt, 'border-line-control' => ! $wantsReceipt])>
                            <x-ui.icon name="camera" :size="19" />{{ $t('photo_take') }}
                            <input type="file" accept="image/*" capture="environment" wire:model="photo" class="sr-only">
                        </label>
                        <p wire:loading wire:target="photo" class="text-[13px] text-ink-muted">{{ $t('photo_sending') }}</p>
                    @endif
                    @error('photo')<p role="alert" class="text-[13px] font-semibold text-danger">{{ $message }}</p>@enderror
                    @if ($err('photo'))<p role="alert" class="text-[13px] font-semibold text-danger">{{ $error }}</p>@endif
                    @if ($wantsReceipt && $photoUrl === null)<p class="text-[13px] text-ink-muted">{{ $t('photo_later') }}</p>@endif
                </div>

                @if ($kindNow === \App\Modules\Finance\Enums\ExpenseKind::Expense && count($branches) > 1)
                    <div class="grid gap-2">
                        <label class="flex cursor-pointer items-center gap-3">
                            <input type="checkbox" @checked($split) wire:click="toggleSplit" class="size-5 shrink-0 accent-ink">
                            <span class="font-bold">{{ $t('split') }}</span>
                        </label>
                        @if ($split)
                            <div class="grid gap-2 rounded-sm border border-line p-3">
                                @foreach ($branches as $id => $name)
                                    <div wire:key="share-{{ $id }}" class="flex items-center gap-3">
                                        <label for="share-{{ $id }}" class="min-w-0 flex-1 font-semibold">{{ $name }}</label>
                                        <input id="share-{{ $id }}" type="text" inputmode="numeric" wire:model.live.debounce.400ms="shares.{{ $id }}" class="h-10 w-16 rounded-sm border border-line-control bg-surface px-2 text-right tabular-nums">
                                        <span class="text-ink-muted">%</span>
                                        <span class="w-28 text-right text-[14px] tabular-nums text-ink-muted">{{ isset($splitParts[$id]) && $splitParts[$id] !== null ? $splitParts[$id]->format($locale) : '' }}</span>
                                    </div>
                                @endforeach
                                <p @class(['text-[13px] font-semibold', 'text-danger' => $splitTotal !== 100, 'text-ink-muted' => $splitTotal === 100])>{{ $t('split_total', ['total' => $splitTotal]) }}</p>
                            </div>
                        @endif
                        @if ($err('shares'))<p role="alert" class="text-[13px] font-semibold text-danger">{{ $error }}</p>@endif
                    </div>
                @endif

                <div class="grid gap-1.5">
                    <label for="e-note" class="text-[13px] font-semibold">{{ $t('note') }}</label>
                    <input id="e-note" type="text" wire:model="note" maxlength="255" autocomplete="off" class="{{ $field }}">
                </div>

                @if ($error !== '' && ! in_array($errorField, ['amount', 'date', 'account', 'category', 'label', 'photo', 'shares', 'propose', 'name', 'parent', 'list'], true))
                    <p role="alert" class="flex items-center gap-2 rounded-sm border border-danger/40 bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="18" class="shrink-0" />{{ $error }}</p>
                @endif

                @if ($decision !== null)
                    @php
                        $ap = fn (string $key, array $replace = []): string => __('finance::finance.approvals.'.$key, $replace);
                        $money = fn (int $v): string => \App\Support\Money\Money::fromDecimal((string) $v, $spent->currency)->format($locale);
                        $bounds = ['free' => $money($decision->free), 'manager' => $money($decision->manager), 'level' => $decision->level?->label() ?? ''];
                        $why = $ap('why_'.$decision->reason, $bounds);
                        [$boxTitle, $boxText] = match ($step) {
                            'before' => [$ap('box_before'), $why.' '.$ap('box_before_text', $bounds)],
                            'after' => [$ap('box_after'), $why.' '.$ap('box_after_text', $bounds)],
                            default => [$ap('box_free'), $decision->level === null ? $why : $why.' '.$ap('box_self')],
                        };
                    @endphp
                    <div role="status" @class(['flex items-start gap-3 rounded-sm border px-3 py-3', 'border-warning/40 bg-warning-soft text-warning' => $step !== 'free', 'border-success/30 bg-success-soft text-success' => $step === 'free'])>
                        <x-ui.icon :name="$step === 'free' ? 'circle-check' : 'stamp'" :size="18" class="mt-0.5 shrink-0" />
                        <div class="min-w-0">
                            <p class="text-[13px] font-bold uppercase tracking-wide">{{ $ap('box_title') }}</p>
                            <p class="font-extrabold">{{ $boxTitle }}</p>
                            <p class="text-[14px] text-ink">{{ $boxText }}</p>
                        </div>
                    </div>
                @endif

                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,photo" class="h-12 text-[16px]">
                    <x-ui.icon :name="$step === 'before' ? 'send' : 'check'" :size="18" />{{ $step === 'before' ? __('finance::finance.approvals.send') : $t('save_'.$kindNow->value) }}
                </x-ui.button>
            </form>
        @endif

        <section aria-labelledby="list-title" @class(['grid min-w-0 gap-4 rounded-md border border-line bg-surface p-4 sm:p-5', 'xl:col-span-2' => ! $canSpend])>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="list-title" class="text-[19px] font-extrabold first-letter:uppercase">{{ $t('month_title', ['month' => $monthStart->locale($locale)->isoFormat('MMMM YYYY')]) }}</h2>
                <div class="flex items-center gap-1">
                    <button type="button" wire:click="$set('month', '{{ $prevMonth }}')" class="ng-press flex size-10 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ $t('prev_month') }}"><x-ui.icon name="chevron-left" :size="18" /></button>
                    @if ($nextMonth !== null)
                        <button type="button" wire:click="$set('month', '{{ $nextMonth }}')" class="ng-press flex size-10 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ $t('next_month') }}"><x-ui.icon name="chevron-right" :size="18" /></button>
                    @endif
                </div>
            </div>
            <p class="-mt-2 text-[14px] text-ink-muted">{{ $t('spent', ['amount' => $spent->format($locale)]) }}</p>
            <div class="flex flex-wrap gap-2" role="group" aria-label="{{ $t('filter') }}">
                @foreach (['all', 'approval', 'no_receipt', 'drawer'] as $f)
                    @continue($f === 'approval' && $counts['approval'] === 0 && $filter !== 'approval')
                    <button type="button" wire:click="$set('filter', '{{ $f }}')" aria-pressed="{{ $filter === $f ? 'true' : 'false' }}" class="{{ $chip($filter === $f) }}">
                        {{ $t('filter_'.$f) }} <span class="tabular-nums opacity-75">{{ $counts[$f] }}</span>
                    </button>
                @endforeach
            </div>
            @if ($errorField === 'list' && $error !== '')
                <p role="alert" class="flex items-center gap-2 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="16" />{{ $error }}</p>
            @endif

            @if ($requests->isNotEmpty())
                <div class="grid gap-2">
                    <h3 class="text-[13px] font-bold uppercase tracking-wide text-ink-muted">{{ __('finance::finance.approvals.requests') }}</h3>
                    <ol class="grid divide-y divide-line border-y border-line">
                        @foreach ($requests as $r)
                            @php $state = $r->state(); @endphp
                            <li wire:key="rq-{{ $r->public_id }}" class="grid gap-1.5 py-3">
                                <div class="flex items-start gap-3">
                                    <div class="w-14 shrink-0 text-[13px] font-bold leading-tight">{{ $r->created_at->setTimezone($today->timezone)->locale($locale)->isoFormat('D MMM') }}</div>
                                    <div class="min-w-0 flex-1">
                                        <p @class(['break-words font-bold', 'line-through text-ink-muted' => in_array($state, ['refused', 'withdrawn'], true)])>{{ $r->label }}@if ($r->payee)<span class="font-semibold text-ink-muted"> · {{ $r->payee }}</span>@endif</p>
                                        <p class="text-[13px] text-ink-muted">{{ $r->category?->path() }} · {{ $r->account?->title() }}@if ($consolidated) · {{ $branches[$r->branch_id] ?? '' }}@endif</p>
                                        <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px]">
                                            @switch($state)
                                                @case('pending')
                                                    <span class="font-bold text-warning">{{ __('finance::finance.approvals.state_pending', ['name' => $people[$r->created_by] ?? '', 'level' => $r->level->label()]) }}</span>
                                                    @if ($r->created_by === $me)
                                                        <button type="button" wire:click="withdraw('{{ $r->public_id }}')" class="font-bold text-ink-muted hover:text-ink hover:underline">{{ __('finance::finance.approvals.withdraw') }}</button>
                                                    @endif
                                                    @break
                                                @case('granted')
                                                    <span class="font-bold text-success">{{ __('finance::finance.approvals.state_granted', ['name' => $people[$r->approval?->decided_by] ?? '']) }}</span>
                                                    @if ($canAttach && $paying !== $r->public_id)
                                                        <button type="button" wire:click="startPay('{{ $r->public_id }}')" class="font-bold text-brand-ink hover:underline">{{ __('finance::finance.approvals.pay') }}</button>
                                                    @endif
                                                    @break
                                                @case('refused')
                                                    <span class="font-bold text-danger">{{ __('finance::finance.approvals.state_refused', ['name' => $people[$r->approval?->decided_by] ?? '']) }}</span>
                                                    @break
                                                @default
                                                    <span class="font-bold text-ink-muted">{{ __('finance::finance.approvals.state_withdrawn') }}</span>
                                            @endswitch
                                            @if ($r->approval?->note)<span class="basis-full text-ink-muted">« {{ $r->approval->note }} »</span>@endif
                                        </div>
                                        @if ($paying === $r->public_id)
                                            <div class="mt-2 grid gap-2 rounded-sm border border-line-control p-3">
                                                <label for="pay-account" class="text-[13px] font-semibold">{{ $t('paid_with') }}</label>
                                                <select id="pay-account" wire:model="payAccount" class="{{ $field }}">
                                                    <option value="">{{ __('finance::finance.approvals.pick_account') }}</option>
                                                    @foreach ($payAccounts as $a)
                                                        <option value="{{ $a->public_id }}">{{ $a->title() }}</option>
                                                    @endforeach
                                                </select>
                                                <div class="flex flex-wrap gap-2">
                                                    <x-ui.button wire:click="pay" class="h-10"><x-ui.icon name="check" :size="16" />{{ __('finance::finance.approvals.pay_go', ['amount' => $r->amount()->format($locale)]) }}</x-ui.button>
                                                    <x-ui.button variant="ghost" wire:click="$set('paying', '')" class="h-10">{{ __('finance::finance.cancel') }}</x-ui.button>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                    <p @class(['shrink-0 font-extrabold tabular-nums', 'line-through text-ink-muted' => in_array($state, ['refused', 'withdrawn'], true)])>{{ "\u{2212}" }}{{ $r->amount()->format($locale) }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>
            @endif

            @if ($rows->isEmpty() && $requests->isEmpty())
                <p class="rounded-sm bg-surface-sunken px-4 py-8 text-center text-ink-muted">{{ $t('empty') }}</p>
            @elseif ($rows->isNotEmpty())
                <ol class="grid divide-y divide-line border-y border-line">
                    @foreach ($rows as $e)
                        @php
                            $gone = $e->isCancelled();
                            $lacks = in_array($e->id, $missing, true);
                            $receiptUrl = $e->photo_path !== null ? route('finance.expense_receipt', $e->public_id) : ($e->fromDrawer() && $e->photo_added_at !== null ? route('drawer.out_photo', $e->source_ref) : null);
                        @endphp
                        <li wire:key="x-{{ $e->public_id }}" class="grid gap-1.5 py-3">
                            <div class="flex items-start gap-3">
                                <div class="w-14 shrink-0 text-[13px] font-bold leading-tight">{{ $e->occurred_on->locale($locale)->isoFormat('D MMM') }}</div>
                                <div class="min-w-0 flex-1">
                                    <p @class(['break-words font-bold', 'line-through text-ink-muted' => $gone])>{{ $e->label }}@if ($e->payee)<span class="font-semibold text-ink-muted"> · {{ $e->payee }}</span>@endif</p>
                                    <p class="text-[13px] text-ink-muted">
                                        {{ $e->category?->path() ?? $e->kind->label() }}
                                        · {{ $e->fromDrawer() ? $t('drawer') : ($e->account?->title() ?? '') }}
                                        @if ($consolidated) · {{ $branches[$e->branch_id] ?? '' }}@endif
                                        @if ($e->shares->count() > 1) · {{ $e->shares->map(fn ($s) => ($branches[$s->branch_id] ?? '').' '.$s->percent.' %')->implode(', ') }}@endif
                                    </p>
                                    @if ($e->note)<p class="text-[13px] text-ink-muted">{{ $e->note }}</p>@endif
                                    <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px]">
                                        @if ($gone && $e->correction)
                                            <span class="font-bold text-warning">{{ __('finance::finance.correct.state_corrected', ['name' => $people[$e->correction->created_by] ?? '']) }}</span>
                                            <span class="basis-full text-warning">« {{ $e->correction->reason }} »</span>
                                        @elseif ($gone)
                                            <span class="font-bold text-ink-muted">{{ $t('state_cancelled') }}</span>
                                        @elseif ($e->fromDrawer())
                                            <span class="font-semibold text-ink-muted">{{ $t('state_drawer') }}</span>
                                        @else
                                            <span class="text-ink-muted">{{ $t('state_ok', ['by' => $people[$e->created_by] ?? '']) }}</span>
                                            @if ($e->corrects)<span class="font-semibold text-warning">{{ __('finance::finance.correct.state_replacement') }}</span>@endif
                                            @if ($e->request_id !== null)
                                                <span class="font-semibold text-success">{{ __('finance::finance.approvals.state_granted_before', ['name' => $people[$e->request?->approval?->decided_by] ?? '']) }}</span>
                                            @elseif ($e->awaitsApproval())
                                                <span class="font-bold text-warning">{{ __('finance::finance.approvals.state_waiting', ['level' => $e->approval_level?->label() ?? '']) }}</span>
                                            @elseif ($e->approval !== null && $e->approval->decision === 'yes')
                                                <span class="font-semibold text-success">{{ __('finance::finance.approvals.state_validated', ['name' => $people[$e->approval->decided_by] ?? '']) }}</span>
                                            @elseif ($e->approval !== null)
                                                <span class="font-bold text-danger">{{ __('finance::finance.approvals.state_refused_paid', ['name' => $people[$e->approval->decided_by] ?? '']) }}</span>
                                                @if ($e->approval->note)<span class="basis-full text-ink-muted">« {{ $e->approval->note }} »</span>@endif
                                            @endif
                                        @endif
                                        @if ($receiptUrl !== null)
                                            <a href="{{ $receiptUrl }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-bold text-brand-ink hover:underline"><x-ui.icon name="paperclip" :size="14" />{{ $t('receipt') }}</a>
                                        @elseif ($lacks)
                                            @if ($attaching === $e->public_id)
                                                <label class="inline-flex cursor-pointer items-center gap-1 font-bold text-brand-ink">
                                                    <x-ui.icon name="camera" :size="14" />{{ $t('photo_take') }}
                                                    <input type="file" accept="image/*" capture="environment" wire:model="attachPhoto" class="sr-only">
                                                </label>
                                                <span wire:loading wire:target="attachPhoto" class="text-ink-muted">{{ $t('photo_sending') }}</span>
                                            @else
                                                <span class="font-semibold text-warning">{{ $t('no_receipt') }}</span>
                                                @if ($canAttach && ! $e->fromDrawer())
                                                    <button type="button" wire:click="startAttach('{{ $e->public_id }}')" class="font-bold text-brand-ink hover:underline">{{ $t('add_receipt') }}</button>
                                                @endif
                                            @endif
                                        @endif
                                        @if (in_array($e->id, $cancellable, true))
                                            <button type="button" wire:click="cancelExpense('{{ $e->public_id }}')" wire:confirm="{{ $t('cancel_confirm') }}" class="font-bold text-ink-muted hover:text-ink hover:underline">{{ $t('cancel') }}</button>
                                        @elseif (in_array($e->id, $correctable, true) && $correcting !== $e->public_id)
                                            <button type="button" wire:click="startCorrect('{{ $e->public_id }}')" class="inline-flex items-center gap-1 font-bold text-ink-muted hover:text-ink hover:underline"><x-ui.icon name="pencil" :size="13" />{{ __('finance::finance.correct.open') }}</button>
                                        @endif
                                    </div>
                                    @if ($correcting === $e->public_id)
                                        @include('finance::partials.correct-panel', ['e' => $e])
                                    @endif
                                </div>
                                <p @class(['shrink-0 font-extrabold tabular-nums', 'line-through text-ink-muted' => $gone, 'text-success' => ! $gone && $e->kind->sign() > 0])>{{ $e->kind->sign() > 0 ? '+' : "\u{2212}" }}{{ $abs($e->amount()) }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
            <p class="text-[13px] text-ink-muted">{{ $t('footer') }}</p>
        </section>
    </div>
</div>
