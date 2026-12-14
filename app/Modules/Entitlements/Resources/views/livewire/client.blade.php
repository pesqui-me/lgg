{{-- Formule en cours (et celle qui suit, si elle est déjà payée), où elle en est, ses gestes ; les
     formules passées se déplient. Même gabarit que les autres blocs de la fiche client. --}}
<section aria-labelledby="ent-title" class="rounded-md border border-line bg-surface">
    <h2 id="ent-title" class="border-b border-line px-4 py-3 text-lg font-extrabold sm:px-5">{{ __('entitlements::entitlements.panel.current_title') }}</h2>
    @if ($error !== '')
        <div class="px-4 pt-4 sm:px-5"><x-ui.alert tone="danger">{{ $error }}</x-ui.alert></div>
    @endif

    @php
        $isCurrent = fn ($e): bool => in_array($e->statusOn($todayFor($e->branch_id)), [\App\Modules\Entitlements\Enums\EntitlementStatus::Active, \App\Modules\Entitlements\Enums\EntitlementStatus::Paused, \App\Modules\Entitlements\Enums\EntitlementStatus::Scheduled], true);
        $current = $entitlements->filter($isCurrent)->sortBy('starts_on')->values();
        $past = $entitlements->reject($isCurrent)->values();
        $day = fn ($d): string => $d->settings(['locale' => $locale])->isoFormat('D MMM YYYY');
        $btn = 'ng-press inline-flex h-9 items-center gap-1.5 rounded-sm border border-line-control bg-surface px-3 text-sm font-semibold hover:border-ink';
    @endphp
    @if ($current->isEmpty())
        <p class="px-4 py-5 text-ink-muted sm:px-5">{{ $entitlements->isEmpty() ? __('entitlements::entitlements.panel.none') : __('entitlements::entitlements.panel.none_current') }}</p>
    @else
        <ul class="divide-y divide-line">
            @foreach ($current as $e)
                @php
                    $today = $todayFor($e->branch_id);
                    $status = $e->statusOn($today);
                    $ends = $e->endsOn();
                    $pausing = $e->pauses->first(fn ($p) => $p->ends_on->gte($today));
                    $left = $pauseMax($e->branch_id) - $e->pausedDays();
                    $mine = $currentBranch === null || $currentBranch === $e->branch_id;
                    $total = $ends ? (int) $e->starts_on->diffInDays($ends) + 1 : null;
                    $done = $total && $status !== \App\Modules\Entitlements\Enums\EntitlementStatus::Scheduled ? min($total, (int) $e->starts_on->diffInDays($today) + 1) : 0;
                    $remaining = $ends ? (int) $today->diffInDays($ends, false) : null;
                @endphp
                <li wire:key="ent-{{ $e->public_id }}" class="grid gap-3 px-4 py-4 sm:px-5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[17px] font-extrabold">{{ $e->offer_name }}</span>
                        <x-ui.badge :tone="$status->tone()">{{ __('entitlements::entitlements.status.'.$status->value) }}</x-ui.badge>
                        @if ($e->all_branches)
                            <x-ui.badge tone="brand">{{ __('entitlements::entitlements.panel.all_branches') }}</x-ui.badge>
                        @endif
                    </div>
                    <p class="-mt-2 text-sm text-ink-muted">
                        {{ $branches[$e->branch_id] ?? '' }} ·
                        @if ($ends)
                            {{ __('entitlements::entitlements.panel.period', ['from' => $day($e->starts_on), 'to' => $day($ends)]) }}
                        @else
                            {{ __('entitlements::entitlements.panel.from', ['from' => $day($e->starts_on)]) }}
                        @endif
                        @if ($e->sessions_total)
                            · {{ trans_choice('entitlements::entitlements.panel.sessions', $e->sessions_total, ['count' => $e->sessions_total]) }}
                        @endif
                        @if ($e->pausedDays() > 0)
                            · {{ trans_choice('entitlements::entitlements.panel.paused_days', $e->pausedDays(), ['count' => $e->pausedDays()]) }}
                        @endif
                    </p>
                    @if ($total && $done > 0)
                        {{-- Où en est la formule : jours écoulés sur la durée, orange dans la dernière semaine. --}}
                        <div class="grid gap-1.5">
                            <div class="h-2 overflow-hidden rounded-full bg-surface-sunken" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $done }}" aria-label="{{ __('entitlements::entitlements.panel.progress', ['done' => $done, 'total' => $total]) }}">
                                <div @class(['h-full rounded-full', 'bg-warning' => $remaining !== null && $remaining <= 7, 'bg-brand' => $remaining === null || $remaining > 7]) style="width: {{ max(2, (int) round($done * 100 / $total)) }}%"></div>
                            </div>
                            <p class="text-[13px] text-ink-muted">{{ __('entitlements::entitlements.panel.progress', ['done' => $done, 'total' => $total]) }}</p>
                        </div>
                    @endif
                    @if ($pausing)
                        <p class="text-sm font-semibold text-info">{{ __('entitlements::entitlements.panel.pause_period', ['from' => $day($pausing->starts_on), 'to' => $day($pausing->ends_on)]) }}</p>
                    @endif

                    @if ($mine && ($canPause || $canCancel))
                        <div class="flex flex-wrap gap-2">
                            @if ($canPause && $e->kind === \App\Modules\Catalog\Enums\OfferKind::Membership && $e->base_ends_on)
                                @if ($pausing)
                                    <button type="button" wire:click="resume('{{ $e->public_id }}')" class="{{ $btn }}"><x-ui.icon name="refresh-cw" :size="15" />{{ __('entitlements::entitlements.actions.resume') }}</button>
                                @elseif ($left > 0)
                                    <button type="button" wire:click="open('{{ $e->public_id }}', 'pause')" class="{{ $btn }}"><x-ui.icon name="pause" :size="15" />{{ __('entitlements::entitlements.actions.pause') }}</button>
                                @endif
                            @endif
                            @if ($canCancel)
                                <button type="button" wire:click="open('{{ $e->public_id }}', 'cancel')" class="{{ $btn }} text-danger hover:border-danger"><x-ui.icon name="circle-x" :size="15" />{{ __('entitlements::entitlements.actions.cancel') }}</button>
                            @endif
                        </div>
                    @endif

                    @if ($openId === $e->public_id && $openAction === 'pause')
                        <form wire:submit="pause" class="grid gap-3 rounded-sm bg-surface-sunken p-4 sm:grid-cols-3 sm:items-end">
                            <x-ui.input name="pauseStart" type="date" wire:model="pauseStart" :label="__('entitlements::entitlements.pause.start')" />
                            <x-ui.input name="pauseDays" type="number" min="1" :max="$left" wire:model="pauseDays" :label="__('entitlements::entitlements.pause.days')" :hint="trans_choice('entitlements::entitlements.pause.left', $left, ['count' => $left])" />
                            <x-ui.input name="reason" wire:model="reason" :label="__('entitlements::entitlements.pause.reason')" />
                            <div class="flex gap-3 sm:col-span-3">
                                <x-ui.button type="submit">{{ __('entitlements::entitlements.actions.confirm_pause') }}</x-ui.button>
                                <x-ui.button variant="ghost" wire:click="close">{{ __('entitlements::entitlements.actions.close') }}</x-ui.button>
                            </div>
                        </form>
                    @endif
                    @if ($openId === $e->public_id && $openAction === 'cancel')
                        <form wire:submit="cancel" class="grid gap-3 rounded-sm bg-surface-sunken p-4">
                            <x-ui.input name="reason" wire:model="reason" :label="__('entitlements::entitlements.cancel.reason')" :hint="__('entitlements::entitlements.cancel.hint')" />
                            <div class="flex gap-3">
                                <x-ui.button type="submit" variant="danger">{{ __('entitlements::entitlements.actions.confirm_cancel') }}</x-ui.button>
                                <x-ui.button variant="ghost" wire:click="close">{{ __('entitlements::entitlements.actions.close') }}</x-ui.button>
                            </div>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
        @php $last = $current->last(); @endphp
        @if ($last && $last->kind === \App\Modules\Catalog\Enums\OfferKind::Membership && $last->statusOn($todayFor($last->branch_id)) !== \App\Modules\Entitlements\Enums\EntitlementStatus::Scheduled)
            <p class="border-t border-line px-4 py-2.5 text-[13px] text-ink-muted sm:px-5">{{ __('entitlements::entitlements.panel.no_next') }}</p>
        @endif
    @endif

    @if ($past->isNotEmpty())
        <details class="group border-t border-line">
            <summary class="flex cursor-pointer list-none items-center gap-2 px-4 py-3 text-sm font-semibold text-brand-ink hover:bg-surface-sunken/60 sm:px-5">
                <x-ui.icon name="chevron-right" :size="16" class="transition-transform group-open:rotate-90" />{{ trans_choice('entitlements::entitlements.panel.past', $past->count(), ['count' => $past->count()]) }}
            </summary>
            <ul class="divide-y divide-line border-t border-line">
                @foreach ($past as $e)
                    @php $status = $e->statusOn($todayFor($e->branch_id)); @endphp
                    <li wire:key="past-{{ $e->public_id }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5 text-sm sm:px-5">
                        <span class="font-semibold">{{ $e->offer_name }}</span>
                        <span class="text-ink-muted">{{ $e->endsOn() ? __('entitlements::entitlements.panel.period', ['from' => $day($e->starts_on), 'to' => $day($e->endsOn())]) : __('entitlements::entitlements.panel.from', ['from' => $day($e->starts_on)]) }}</span>
                        <x-ui.badge :tone="$status->tone()">{{ __('entitlements::entitlements.status.'.$status->value) }}</x-ui.badge>
                        @if ($e->cancelled_at)<span class="basis-full text-[13px] text-ink-muted">{{ __('entitlements::entitlements.panel.cancelled', ['reason' => $e->cancel_reason]) }}</span>@endif
                    </li>
                @endforeach
            </ul>
        </details>
    @endif

    @if ($canGrant)
        <form wire:submit="grant" class="grid gap-3 border-t border-line px-4 py-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end sm:px-5">
            @if ($currentBranch === null)
                <div class="grid gap-1.5 sm:col-span-3">
                    <label for="f-ent-branch" class="text-[13px] font-semibold tracking-wide">{{ __('entitlements::entitlements.grant.branch') }}</label>
                    <select id="f-ent-branch" wire:model.live="branchId" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
                        <option value="">—</option>
                        @foreach ($branches as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="grid gap-1.5">
                <label for="f-ent-offer" class="text-[13px] font-semibold tracking-wide">{{ __('entitlements::entitlements.grant.offer') }}</label>
                <select id="f-ent-offer" wire:model="offer" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-base">
                    <option value="">—</option>
                    @foreach ($offers as $o)
                        <option value="{{ $o->publicId }}">{{ $o->name }} · {{ $o->price->format($locale) }}</option>
                    @endforeach
                </select>
                @error('offer') <p class="text-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <x-ui.input name="startsOn" type="date" wire:model="startsOn" :label="__('entitlements::entitlements.grant.starts_on')" />
            <x-ui.button type="submit" variant="secondary">{{ __('entitlements::entitlements.grant.action') }}</x-ui.button>
            <p class="text-sm text-ink-muted sm:col-span-3">{{ __('entitlements::entitlements.grant.hint') }}</p>
        </form>
    @endif
</section>
