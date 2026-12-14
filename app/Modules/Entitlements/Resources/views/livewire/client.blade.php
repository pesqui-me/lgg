{{-- Même gabarit que les autres blocs de la fiche client : titre sur une bande, lignes bord à bord. --}}
<section aria-labelledby="ent-title" class="rounded-md border border-line bg-surface">
    <h2 id="ent-title" class="border-b border-line px-4 py-3 text-lg font-extrabold sm:px-5">{{ __('entitlements::entitlements.panel.title') }}</h2>
    @if ($error !== '')
        <div class="px-4 pt-4 sm:px-5"><x-ui.alert tone="danger">{{ $error }}</x-ui.alert></div>
    @endif

    @if ($entitlements->isEmpty())
        <p class="px-4 py-5 text-ink-muted sm:px-5">{{ __('entitlements::entitlements.panel.none') }}</p>
    @else
        <ul class="divide-y divide-line">
            @foreach ($entitlements as $e)
                @php
                    $today = $todayFor($e->branch_id);
                    $status = $e->statusOn($today);
                    $ends = $e->endsOn();
                    $current = $e->pauses->first(fn ($p) => $p->ends_on->gte($today));
                    $left = $pauseMax($e->branch_id) - $e->pausedDays();
                    $mine = $currentBranch === null || $currentBranch === $e->branch_id;
                @endphp
                <li wire:key="ent-{{ $e->public_id }}" class="grid gap-2 px-4 py-4 sm:px-5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold">{{ $e->offer_name }}</span>
                        <x-ui.badge :tone="$status->tone()">{{ __('entitlements::entitlements.status.'.$status->value) }}</x-ui.badge>
                        @if ($e->all_branches)
                            <x-ui.badge tone="brand">{{ __('entitlements::entitlements.panel.all_branches') }}</x-ui.badge>
                        @endif
                    </div>
                    <p class="text-sm text-ink-muted">
                        {{ $branches[$e->branch_id] ?? '' }} ·
                        @if ($ends)
                            {{ __('entitlements::entitlements.panel.period', ['from' => $e->starts_on->format('d/m/Y'), 'to' => $ends->format('d/m/Y')]) }}
                        @else
                            {{ __('entitlements::entitlements.panel.from', ['from' => $e->starts_on->format('d/m/Y')]) }}
                        @endif
                        @if ($e->sessions_total)
                            · {{ trans_choice('entitlements::entitlements.panel.sessions', $e->sessions_total, ['count' => $e->sessions_total]) }}
                        @endif
                        @if ($e->pausedDays() > 0)
                            · {{ trans_choice('entitlements::entitlements.panel.paused_days', $e->pausedDays(), ['count' => $e->pausedDays()]) }}
                        @endif
                    </p>
                    @if ($current)
                        <p class="text-sm">{{ __('entitlements::entitlements.panel.pause_period', ['from' => $current->starts_on->format('d/m/Y'), 'to' => $current->ends_on->format('d/m/Y')]) }}</p>
                    @endif
                    @if ($e->cancelled_at)
                        <p class="text-sm text-ink-muted">{{ __('entitlements::entitlements.panel.cancelled', ['reason' => $e->cancel_reason]) }}</p>
                    @endif

                    @if ($mine && ! $e->cancelled_at && $status !== \App\Modules\Entitlements\Enums\EntitlementStatus::Expired)
                        <div class="flex flex-wrap gap-4 text-sm">
                            @if ($canPause && $e->kind === \App\Modules\Catalog\Enums\OfferKind::Membership && $e->base_ends_on)
                                @if ($current)
                                    <button type="button" wire:click="resume('{{ $e->public_id }}')" class="font-medium text-brand-ink hover:underline">{{ __('entitlements::entitlements.actions.resume') }}</button>
                                @elseif ($left > 0)
                                    <button type="button" wire:click="open('{{ $e->public_id }}', 'pause')" class="font-medium text-brand-ink hover:underline">{{ __('entitlements::entitlements.actions.pause') }}</button>
                                @endif
                            @endif
                            @if ($canCancel)
                                <button type="button" wire:click="open('{{ $e->public_id }}', 'cancel')" class="font-medium text-danger hover:underline">{{ __('entitlements::entitlements.actions.cancel') }}</button>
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
