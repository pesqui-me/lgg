{{-- Trésorerie › À payer : les échéances du mois (payer en un geste, sauter), puis, pour la direction,
     les dépenses qui reviennent. Rien ne part tout seul. --}}
@php
    $t = fn (string $key, array $replace = []): string => __('finance::finance.bills.'.$key, $replace);
    $field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[16px] focus:border-ink focus:outline-none aria-invalid:border-danger';
    $err = fn (string $f): bool => $error !== '' && $errorField === $f;
    $every = fn (int $n): string => $n === 1 ? $t('every_1') : $t('every_n', ['n' => $n]);
@endphp
<div class="grid grid-cols-1 gap-5">
    <header class="grid gap-3">
        <div class="grid max-w-[62ch] gap-1">
            <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ __('finance::finance.title') }}</h1>
            <p class="text-ink-muted">{{ $t('intro') }}</p>
        </div>
        @include('finance::partials.tabs', ['current' => 'finance.bills'])
    </header>

    @if ($notice !== '')
        <div wire:key="notice-{{ md5($notice.microtime()) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 2600)" x-show="show" x-transition.opacity.duration.300ms
             class="pointer-events-none fixed inset-x-0 bottom-6 z-50 flex justify-center px-4">
            <p role="status" class="flex items-center gap-2 rounded-sm bg-ink px-4 py-3 text-[15px] font-semibold text-ink-inverse shadow-lg">
                <x-ui.icon name="check" :size="18" :stroke="2" class="shrink-0" />{{ $notice }}
            </p>
        </div>
    @endif

    <section aria-labelledby="bills-title" class="grid min-w-0 gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="bills-title" class="text-[19px] font-extrabold first-letter:uppercase">{{ $t('month_title', ['month' => $monthStart->locale($locale)->isoFormat('MMMM YYYY')]) }}</h2>
            <div class="flex items-center gap-1">
                <button type="button" wire:click="$set('month', '{{ $prevMonth }}')" class="ng-press flex size-10 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ __('finance::finance.expenses.prev_month') }}"><x-ui.icon name="chevron-left" :size="18" /></button>
                <button type="button" wire:click="$set('month', '{{ $nextMonth }}')" class="ng-press flex size-10 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ __('finance::finance.expenses.next_month') }}"><x-ui.icon name="chevron-right" :size="18" /></button>
            </div>
        </div>
        <p class="-mt-2 text-[14px] text-ink-muted">{{ $t('summary', ['left' => $left->format($locale), 'paid' => $paidTotal->format($locale)]) }}</p>
        @if ($errorField === 'pay' && $error !== '')
            <p role="alert" class="flex items-center gap-2 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="16" />{{ $error }}</p>
        @endif

        @if ($bills->isEmpty())
            <p class="rounded-sm bg-surface-sunken px-4 py-8 text-center text-ink-muted">{{ $direction ? $t('empty_direction') : $t('empty') }}</p>
        @else
            <ol class="grid divide-y divide-line border-y border-line">
                @foreach ($bills as $b)
                    @php
                        $r = $b->recurring;
                        $key = $b->key();
                        $lastPaid = $last[$r->id] ?? null;
                        $where = array_filter([
                            $consolidated ? ($branches[$r->branch_id] ?? '') : null,
                            $r->shares !== null && count($r->shares) > 1 ? collect($r->shares)->map(fn ($p, $id) => ($branches[(int) $id] ?? '').' '.$p.' %')->implode(', ') : null,
                            $r->account?->title(),
                            $r->variable ? ($lastPaid !== null ? $t('variable_last', ['amount' => $lastPaid->format($locale)]) : $t('variable')) : null,
                            $r->every_months > 1 ? $every($r->every_months) : null,
                        ]);
                        $late = $b->state === 'late';
                        $shown = $b->state === 'paid' && $b->expense ? $b->expense->amount()->format($locale) : (($r->variable && $b->open()) ? '≈ ' : '').$r->amount()->format($locale);
                    @endphp
                    <li wire:key="bill-{{ $key }}" class="grid gap-2 py-3">
                        <div class="flex items-start gap-3">
                            <div @class(['w-12 shrink-0 text-[13px] sm:w-16 font-bold leading-tight', 'text-danger' => $late, 'text-warning' => $b->state === 'soon'])>{{ $b->due->locale($locale)->isoFormat('D MMM') }}</div>
                            <div class="min-w-0 flex-1">
                                <p @class(['break-words font-bold', 'text-ink-muted' => in_array($b->state, ['skipped'], true)])>{{ $r->label }}@if ($r->payee)<span class="font-semibold text-ink-muted"> · {{ $r->payee }}</span>@endif</p>
                                <p @class(['font-extrabold tabular-nums sm:hidden', 'text-ink-muted line-through' => $b->state === 'skipped'])>{{ $shown }}</p>
                                <p class="text-[13px] text-ink-muted">{{ $r->category?->path() }}@if ($where !== []) · {{ implode(' · ', $where) }}@endif</p>
                                <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px]">
                                    @switch($b->state)
                                        @case('paid')
                                            <span class="font-semibold text-success"><x-ui.icon name="check" :size="14" class="inline align-[-2px]" /> {{ $t('state_paid', ['when' => $b->expense?->occurred_on->locale($locale)->isoFormat('D MMM') ?? '', 'name' => $people[$b->expense?->created_by] ?? '']) }}</span>
                                            @break
                                        @case('asked')
                                            <span class="font-bold text-warning">{{ $t('state_asked', ['name' => $people[$b->request?->created_by] ?? '']) }}</span>
                                            <a href="{{ route('finance.expenses', ['voir' => 'approval']) }}" wire:navigate class="font-bold text-brand-ink hover:underline">{{ $t('see_request') }}</a>
                                            @break
                                        @case('skipped')
                                            <span class="font-semibold text-ink-muted">{{ $t('state_skipped', ['name' => $people[$b->skip?->created_by] ?? '']) }}@if ($b->skip?->note) · « {{ $b->skip->note }} »@endif</span>
                                            @if ($canPay)<button type="button" wire:click="unskip('{{ $key }}')" class="font-bold text-brand-ink hover:underline">{{ $t('unskip') }}</button>@endif
                                            @break
                                        @case('late')
                                            <span class="font-bold text-danger">{{ $t('state_late') }}</span>
                                            @break
                                        @case('soon')
                                            <span class="font-bold text-warning">{{ $t('state_soon') }}</span>
                                            @break
                                    @endswitch
                                </div>
                            </div>
                            <p @class(['hidden shrink-0 font-extrabold tabular-nums sm:block', 'text-ink-muted line-through' => $b->state === 'skipped'])>{{ $shown }}</p>
                        </div>

                        @if ($b->open() && $canPay)
                            @if ($paying === $key)
                                <div class="grid gap-3 rounded-sm border border-line-control p-3 sm:ml-[4.75rem]">
                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <div class="grid gap-1.5">
                                            <label for="pay-amount" class="text-[13px] font-semibold">{{ $r->variable ? $t('amount_variable') : $t('amount') }}</label>
                                            <div class="flex items-center gap-2">
                                                <input id="pay-amount" type="text" wire:model.live.debounce.400ms="payAmount" inputmode="numeric" autocomplete="off" placeholder="{{ $r->variable ? '' : '0' }}" class="{{ $field }} text-right text-[18px] font-extrabold tabular-nums" @if ($err('amount')) aria-invalid="true" @endif>
                                                <span class="shrink-0 text-[14px] font-semibold text-ink-muted">F</span>
                                            </div>
                                        </div>
                                        <div class="grid gap-1.5">
                                            <label for="pay-account" class="text-[13px] font-semibold">{{ __('finance::finance.expenses.paid_with') }}</label>
                                            <select id="pay-account" wire:model="payAccount" class="{{ $field }}" @if ($err('account')) aria-invalid="true" @endif>
                                                <option value="">{{ __('finance::finance.approvals.pick_account') }}</option>
                                                @foreach ($payAccounts as $a)
                                                    <option value="{{ $a->public_id }}">{{ $a->title() }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div class="grid gap-1.5">
                                        <label for="pay-note" class="text-[13px] font-semibold">{{ __('finance::finance.expenses.note') }}</label>
                                        <input id="pay-note" type="text" wire:model="note" maxlength="255" autocomplete="off" class="{{ $field }}">
                                    </div>
                                    @if ($err('amount') || $err('account') || $err('date') || $err('category'))
                                        <p role="alert" class="text-[13px] font-semibold text-danger">{{ $error }}</p>
                                    @endif
                                    @if ($step === 'before')
                                        <p class="flex items-start gap-2 text-[14px] font-semibold text-warning"><x-ui.icon name="stamp" :size="16" class="mt-0.5 shrink-0" />{{ $t('pay_ask') }}</p>
                                    @elseif ($step === 'after')
                                        <p class="flex items-start gap-2 text-[14px] text-ink-muted"><x-ui.icon name="stamp" :size="16" class="mt-0.5 shrink-0" />{{ $t('pay_validate') }}</p>
                                    @endif
                                    <div class="flex flex-wrap gap-2">
                                        <x-ui.button wire:click="pay" wire:loading.attr="disabled" class="h-11">
                                            <x-ui.icon :name="$step === 'before' ? 'send' : 'check'" :size="16" />{{ $step === 'before' ? __('finance::finance.approvals.send') : $t('pay_go') }}
                                        </x-ui.button>
                                        <x-ui.button variant="ghost" wire:click="$set('paying', '')" class="h-11">{{ __('finance::finance.cancel') }}</x-ui.button>
                                    </div>
                                </div>
                            @elseif ($skipping === $key)
                                <div class="grid gap-2 rounded-sm border border-line-control p-3 sm:ml-[4.75rem]">
                                    <label for="skip-note" class="text-[13px] font-semibold">{{ $t('skip_why') }}</label>
                                    <input id="skip-note" type="text" wire:model="note" maxlength="255" autocomplete="off" placeholder="{{ $t('skip_placeholder') }}" class="{{ $field }}">
                                    <div class="flex flex-wrap gap-2">
                                        <x-ui.button variant="secondary" wire:click="skip" class="h-11">{{ $t('skip_go') }}</x-ui.button>
                                        <x-ui.button variant="ghost" wire:click="$set('skipping', '')" class="h-11">{{ __('finance::finance.cancel') }}</x-ui.button>
                                    </div>
                                </div>
                            @else
                                <div class="flex flex-wrap gap-2 sm:ml-[4.75rem]">
                                    <x-ui.button wire:click="startPay('{{ $key }}')" class="h-10"><x-ui.icon name="check" :size="16" />{{ $t('pay') }}</x-ui.button>
                                    <x-ui.button variant="secondary" wire:click="startSkip('{{ $key }}')" class="h-10">{{ $t('skip') }}</x-ui.button>
                                </div>
                            @endif
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
        <p class="text-[13px] text-ink-muted">{{ $t('footer') }}</p>
    </section>

    @if ($direction)
        <section aria-labelledby="recurrings-title" class="grid min-w-0 gap-4 rounded-md border border-line bg-surface p-4 sm:p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="grid gap-1">
                    <h2 id="recurrings-title" class="flex items-center gap-2 text-[19px] font-extrabold"><x-ui.icon name="calendar-clock" :size="19" />{{ $t('recurrings') }}</h2>
                    <p class="max-w-[70ch] text-[14px] text-ink-muted">{{ $t('recurrings_hint') }}</p>
                </div>
                @if ($editing === '')
                    <x-ui.button variant="secondary" wire:click="edit('new')" class="h-11"><x-ui.icon name="plus" :size="16" />{{ $t('new') }}</x-ui.button>
                @endif
            </div>

            @if ($editing !== '')
                <form wire:submit="saveRecurring" class="grid gap-4 rounded-sm border border-line-control p-3 sm:p-4" aria-labelledby="r-form-title">
                    <h3 id="r-form-title" class="text-[16px] font-extrabold">{{ $editing === 'new' ? $t('new') : $t('edit_title') }}</h3>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-1.5">
                            <label for="r-label" class="text-[13px] font-semibold">{{ $t('label') }}</label>
                            <input id="r-label" type="text" wire:model="rLabel" maxlength="200" placeholder="{{ $t('label_placeholder') }}" class="{{ $field }}" @if ($err('label')) aria-invalid="true" @endif>
                        </div>
                        <div class="grid gap-1.5">
                            <label for="r-payee" class="text-[13px] font-semibold">{{ __('finance::finance.expenses.payee') }}</label>
                            <input id="r-payee" type="text" wire:model="rPayee" maxlength="120" placeholder="{{ $t('payee_placeholder') }}" class="{{ $field }}">
                        </div>
                        @if (count($branches) > 1)
                            <div class="grid gap-1.5">
                                <label for="r-branch" class="text-[13px] font-semibold">{{ __('finance::finance.expenses.branch') }}</label>
                                <select id="r-branch" wire:model.live="rBranch" class="{{ $field }}">
                                    @foreach ($branches as $id => $name)
                                        <option value="{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="grid gap-1.5">
                            <label for="r-category" class="text-[13px] font-semibold">{{ __('finance::finance.expenses.category') }}</label>
                            <select id="r-category" wire:model="rCategory" class="{{ $field }}" @if ($err('category')) aria-invalid="true" @endif>
                                <option value="">{{ $t('pick_category') }}</option>
                                @foreach ($categories as $c)
                                    <option value="{{ $c->public_id }}">{{ $c->path() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="grid content-start gap-1.5">
                            <label for="r-amount" class="text-[13px] font-semibold">{{ $rVariable ? $t('amount_estimate') : $t('amount') }}</label>
                            <div class="flex items-center gap-2">
                                <input id="r-amount" type="text" wire:model="rAmount" inputmode="numeric" autocomplete="off" class="{{ $field }} text-right font-bold tabular-nums" @if ($err('amount')) aria-invalid="true" @endif>
                                <span class="shrink-0 text-[14px] font-semibold text-ink-muted">F</span>
                            </div>
                            <label class="mt-1 flex cursor-pointer items-center gap-2 text-[14px]">
                                <input type="checkbox" wire:model.live="rVariable" class="size-5 shrink-0 accent-ink">{{ $t('variable_check') }}
                            </label>
                        </div>
                        <div class="grid content-start gap-1.5">
                            <label for="r-account" class="text-[13px] font-semibold">{{ $t('account') }}</label>
                            <select id="r-account" wire:model="rAccount" class="{{ $field }}" @if ($err('account')) aria-invalid="true" @endif>
                                <option value="">{{ $t('account_none') }}</option>
                                @foreach ($formAccounts as $a)
                                    <option value="{{ $a->public_id }}">{{ $a->title() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="grid gap-1.5">
                                <label for="r-day" class="text-[13px] font-semibold">{{ $t('day') }}</label>
                                <select id="r-day" wire:model="rDay" class="{{ $field }}" @if ($err('day')) aria-invalid="true" @endif>
                                    @foreach (range(1, 28) as $d)
                                        <option value="{{ $d }}">{{ $t('day_n', ['n' => $d]) }}</option>
                                    @endforeach
                                    <option value="31">{{ $t('day_last') }}</option>
                                </select>
                            </div>
                            <div class="grid gap-1.5">
                                <label for="r-every" class="text-[13px] font-semibold">{{ $t('every') }}</label>
                                <select id="r-every" wire:model="rEvery" class="{{ $field }}">
                                    @foreach (\App\Modules\Finance\Models\Recurring::EVERY as $n)
                                        <option value="{{ $n }}">{{ $every($n) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="grid gap-1.5">
                                <label for="r-starts" class="text-[13px] font-semibold">{{ $t('starts') }}</label>
                                <input id="r-starts" type="month" wire:model="rStarts" class="{{ $field }}" @if ($err('starts')) aria-invalid="true" @endif>
                            </div>
                            <div class="grid gap-1.5">
                                <label for="r-ends" class="text-[13px] font-semibold">{{ $t('ends') }}</label>
                                <input id="r-ends" type="month" wire:model="rEnds" class="{{ $field }}" @if ($err('ends')) aria-invalid="true" @endif>
                            </div>
                        </div>
                    </div>
                    @if (count($branches) > 1)
                        <div class="grid gap-2">
                            <label class="flex cursor-pointer items-center gap-3">
                                <input type="checkbox" @checked($rSplit) wire:click="toggleSplit" class="size-5 shrink-0 accent-ink">
                                <span class="font-bold">{{ __('finance::finance.expenses.split') }}</span>
                            </label>
                            @if ($rSplit)
                                <div class="grid gap-2 sm:grid-cols-2">
                                    @foreach ($branches as $id => $name)
                                        <div class="flex items-center gap-2">
                                            <label for="r-share-{{ $id }}" class="min-w-0 flex-1 font-semibold">{{ $name }}</label>
                                            <input id="r-share-{{ $id }}" type="text" inputmode="numeric" wire:model="rShares.{{ $id }}" class="h-11 w-20 rounded-sm border border-line-control bg-surface px-3 text-right text-[16px] tabular-nums focus:border-ink focus:outline-none">
                                            <span class="text-ink-muted">%</span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif
                    @if ($error !== '' && $errorField !== 'pay')
                        <p role="alert" class="flex items-center gap-2 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="16" />{{ $error }}</p>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button type="submit" class="h-11"><x-ui.icon name="check" :size="16" />{{ __('finance::finance.settings.form.save') }}</x-ui.button>
                        <x-ui.button variant="ghost" wire:click="$set('editing', '')" class="h-11">{{ __('finance::finance.cancel') }}</x-ui.button>
                    </div>
                </form>
            @endif

            @if ($recurrings->isEmpty() && $editing === '')
                <p class="rounded-sm bg-surface-sunken px-4 py-6 text-center text-ink-muted">{{ $t('none') }}</p>
            @endif
            <ul class="grid divide-y divide-line">
                @foreach ($recurrings as $r)
                    <li wire:key="rec-{{ $r->public_id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                        <div class="min-w-0 flex-1">
                            <p @class(['break-words font-bold', 'text-ink-muted' => $r->isArchived()])>{{ $r->label }}@if ($r->payee)<span class="font-semibold text-ink-muted"> · {{ $r->payee }}</span>@endif @if ($r->isArchived())<span class="text-[13px] font-semibold text-ink-muted"> · {{ $t('stopped_tag') }}</span>@endif</p>
                            <p class="text-[13px] text-ink-muted">
                                {{ $r->day === 31 ? $t('day_last') : $t('day_n', ['n' => $r->day]) }} · {{ $every($r->every_months) }} · {{ $branches[$r->branch_id] ?? '' }} · {{ $r->category?->path() }}@if ($r->account) · {{ $r->account->title() }}@endif
                            </p>
                        </div>
                        <p class="font-extrabold tabular-nums">{{ $r->variable ? '≈ ' : '' }}{{ $r->amount()->format($locale) }}</p>
                        <div class="flex gap-1">
                            <button type="button" wire:click="edit('{{ $r->public_id }}')" class="ng-press h-9 rounded-sm px-2.5 text-[14px] font-bold text-ink-muted hover:bg-surface-sunken hover:text-ink">{{ __('finance::finance.settings.edit') }}</button>
                            <button type="button" wire:click="stop('{{ $r->public_id }}', {{ $r->isArchived() ? 'false' : 'true' }})" class="ng-press h-9 rounded-sm px-2.5 text-[14px] font-bold text-ink-muted hover:bg-surface-sunken hover:text-ink">{{ $r->isArchived() ? $t('restart') : $t('stop') }}</button>
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($stoppedCount > 0)
                <button type="button" wire:click="$toggle('showStopped')" class="justify-self-start text-[14px] font-bold text-brand-ink hover:underline">{{ $showStopped ? $t('hide_stopped') : trans_choice('finance::finance.bills.show_stopped', $stoppedCount, ['count' => $stoppedCount]) }}</button>
            @endif
        </section>
    @endif
</div>
