{{-- Tiroir « Compte » (direction) : type, opérateur, nom, numéro, salle ou commun, qui le voit, solde de
     départ. Archiver garde l'historique. --}}
@php
    $field = fn (string $name): string => 'h-12 w-full rounded-sm border bg-surface px-3 text-[15px] outline-none focus:border-ink '.($errorField === $name ? 'border-danger' : 'border-line-control');
    $label = 'mb-1 block text-[13px] font-semibold';
    $err = fn (string $name): bool => $errorField === $name && $error !== '';
@endphp
<div wire:key="account-drawer" class="fixed inset-0 z-40 flex items-end justify-end bg-scrim sm:items-stretch" role="dialog" aria-modal="true" aria-labelledby="account-title" x-on:keydown.escape.window="$wire.close()">
    <form wire:submit="saveAccount" x-trap.noscroll="true" class="flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-lg bg-surface shadow-2xl sm:h-full sm:max-h-none sm:max-w-md sm:rounded-none">
        <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            <div class="min-w-0">
                <h2 id="account-title" class="text-xl font-extrabold">{{ $current !== null ? $current->title() : $t('form.new') }}</h2>
                @if ($current !== null && $currentBalance !== null)
                    <p class="mt-0.5 text-[13px] text-ink-muted">{{ $t('form.balance_now', ['amount' => $currentBalance->format($locale)]) }}</p>
                @endif
            </div>
            <button type="button" wire:click="close" class="ng-press inline-flex size-10 shrink-0 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ $t('form.close') }}"><x-ui.icon name="x" :size="20" /></button>
        </div>

        <div class="grid content-start gap-5 overflow-y-auto px-5 py-4">
            @if ($error !== '' && ! in_array($errorField, ['name', 'detail', 'opening', 'branch', 'provider'], true))
                <p role="alert" class="flex items-center gap-2 rounded-sm border border-danger/40 bg-danger-soft px-3 py-2 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="16" class="shrink-0" />{{ $error }}</p>
            @endif
            <div>
                <p class="{{ $label }}">{{ $t('form.kind') }}</p>
                <div role="group" aria-label="{{ $t('form.kind') }}" class="grid grid-cols-2 gap-1.5 sm:grid-cols-3">
                    @foreach ($kinds as $k)
                        <button type="button" wire:key="k-{{ $k->value }}" wire:click="pickKind('{{ $k->value }}')" aria-pressed="{{ $kind === $k->value ? 'true' : 'false' }}"
                                @class(['ng-press flex min-h-11 items-center gap-2 rounded-sm border px-2.5 text-[14px] font-bold', 'border-ink bg-ink text-ink-inverse' => $kind === $k->value, 'border-line-control hover:border-ink' => $kind !== $k->value])>
                            <x-ui.icon :name="$k->icon()" :size="16" />{{ $k->label() }}
                        </button>
                    @endforeach
                </div>
            </div>
            @if ($providers !== [])
                <div>
                    <label for="a-provider" class="{{ $label }}">{{ $t('form.provider') }}</label>
                    <select id="a-provider" wire:model.live="provider" class="{{ $field('provider') }}">
                        <option value="">{{ $t('form.provider_none') }}</option>
                        @foreach ($providers as $p)
                            <option value="{{ $p->value }}">{{ $p->label() }}</option>
                        @endforeach
                    </select>
                    @if ($err('provider'))<p role="alert" class="mt-1 text-[13px] font-semibold text-danger">{{ $error }}</p>@endif
                </div>
            @endif
            <div>
                <label for="a-name" class="{{ $label }}">{{ $t('form.name') }}</label>
                <input id="a-name" type="text" wire:model="name" maxlength="40" autocomplete="off" placeholder="{{ $t('form.name_placeholder') }}" class="{{ $field('name') }}" @if ($err('name')) aria-invalid="true" @endif>
                @if ($err('name'))<p role="alert" class="mt-1 text-[13px] font-semibold text-danger">{{ $error }}</p>@else<p class="mt-1 text-[13px] text-ink-muted">{{ $t('form.name_hint') }}</p>@endif
            </div>
            <div>
                <label for="a-detail" class="{{ $label }}">{{ $kind === 'mobile_money' ? $t('form.number') : $t('form.detail') }}</label>
                <input id="a-detail" type="text" wire:model="detail" maxlength="40" autocomplete="off" inputmode="{{ $kind === 'mobile_money' ? 'tel' : 'text' }}" placeholder="{{ $kind === 'mobile_money' ? '97 00 00 01' : '' }}" class="{{ $field('detail') }} tabular-nums" @if ($err('detail')) aria-invalid="true" @endif>
                @if ($err('detail'))<p role="alert" class="mt-1 text-[13px] font-semibold text-danger">{{ $error }}</p>@endif
            </div>
            <div>
                <label for="a-branch" class="{{ $label }}">{{ $t('form.branch') }}</label>
                <select id="a-branch" wire:model.live="branch" class="{{ $field('branch') }}">
                    <option value="">{{ $t('form.common') }}</option>
                    @foreach ($branches as $id => $branchName)
                        <option value="{{ $id }}">{{ $branchName }}</option>
                    @endforeach
                </select>
                @if ($err('branch'))<p role="alert" class="mt-1 text-[13px] font-semibold text-danger">{{ $error }}</p>@else<p class="mt-1 text-[13px] text-ink-muted">{{ $branch === '' ? $t('form.common_hint') : $t('form.branch_hint') }}</p>@endif
            </div>
            @if ($branch === '')
                <label class="flex items-start gap-3">
                    <input type="checkbox" wire:model="managersSee" class="mt-1 size-5 accent-ink">
                    <span><span class="block font-bold">{{ $t('form.managers_see') }}</span><span class="block text-[13px] text-ink-muted">{{ $t('form.managers_see_hint') }}</span></span>
                </label>
            @endif
            <div>
                <label for="a-opening" class="{{ $label }}">{{ $t('form.opening') }}</label>
                <div class="flex items-center gap-2">
                    <input id="a-opening" type="text" wire:model="opening" inputmode="numeric" autocomplete="off" placeholder="0" class="{{ $field('opening') }} text-right tabular-nums" @if ($err('opening')) aria-invalid="true" @endif>
                    <span class="shrink-0 font-semibold text-ink-muted">{{ $symbol }}</span>
                </div>
                @if ($err('opening'))<p role="alert" class="mt-1 text-[13px] font-semibold text-danger">{{ $error }}</p>@else<p class="mt-1 text-[13px] text-ink-muted">{{ $current !== null ? $t('form.opening_fix_hint') : $t('form.opening_hint') }}</p>@endif
            </div>
        </div>

        <div class="mt-auto flex flex-wrap items-center gap-2 border-t border-line px-5 py-4">
            @if ($current !== null)
                <button type="button" wire:click="archive('{{ $current->public_id }}')" wire:confirm="{{ $currentBalance !== null && ! $currentBalance->isZero() ? $t('form.archive_confirm_balance', ['amount' => $currentBalance->format($locale)]) : $t('form.archive_confirm') }}"
                        class="ng-press inline-flex min-h-11 items-center gap-1.5 rounded-sm px-2 text-[14px] font-bold text-ink-muted hover:text-danger"><x-ui.icon name="archive" :size="16" />{{ $t('form.archive') }}</button>
            @endif
            <div class="ml-auto flex gap-2">
                <x-ui.button type="button" variant="ghost" wire:click="close" class="h-12">{{ $t('form.cancel') }}</x-ui.button>
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="saveAccount" class="h-12"><x-ui.icon name="check" :size="18" />{{ $current !== null ? $t('form.save') : $t('form.create') }}</x-ui.button>
            </div>
        </div>
    </form>
</div>
