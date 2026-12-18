@php
    /** @var \App\Modules\Shell\Data\ScanCard $card */
    $banner = fn (string $result): string => match ($result) {
        'allowed' => 'bg-success-soft text-success',
        'refused' => 'bg-danger-soft text-danger',
        'pending' => 'bg-brand-soft text-brand-ink',
        'undone' => 'bg-surface-sunken text-ink',
        'exited' => 'bg-ink text-ink-inverse',
        default => 'bg-warning-soft text-warning',
    };
    $icon = fn (string $result): string => match ($result) {
        'allowed' => 'circle-check',
        'refused' => 'circle-x',
        'pending' => 'user-plus',
        'undone' => 'undo-2',
        'exited' => 'log-out',
        default => 'scan-line',
    };
    $factTone = fn (string $tone): string => match ($tone) {
        'warning' => 'text-warning',
        'danger' => 'text-danger',
        default => 'text-ink',
    };
    $ago = fn (int $at): string => \Carbon\CarbonImmutable::createFromTimestamp($at)->settings(['locale' => app()->getLocale()])->diffForHumans(['short' => true]);
    $compact = $compact ?? false;
    $infoTone = fn (string $tone): string => match ($tone) {
        'warning' => 'border-brand bg-brand-soft text-ink',
        'success' => 'border-success bg-success-soft text-ink',
        'danger' => 'border-danger bg-danger-soft text-ink',
        default => 'border-line bg-surface-sunken text-ink',
    };
@endphp
{{-- Les scans d'avant, puis le verdict de celui-ci, puis le client et ses gestes. --}}
@foreach (array_reverse($earlier ?? []) as $line)
    <div wire:key="scan-earlier-{{ $line['at'] }}-{{ $line['code'] }}" class="{{ $banner($line['result']) }} flex min-h-10 items-center gap-2.5 border-b border-surface/60 px-4 text-sm font-semibold opacity-75 sm:px-6">
        <x-ui.icon :name="$icon($line['result'])" :size="18" :stroke="2" />
        <span class="min-w-0 flex-1 truncate">{{ $line['name'] !== null ? $line['name'].' · ' : '' }}{{ $line['headline'] }}</span>
        <span class="shrink-0 text-xs font-bold ng-tabular" data-ago="{{ $line['at'] }}">{{ $ago($line['at']) }}</span>
    </div>
@endforeach

<div class="{{ $banner($card->result->value) }} flex min-h-12 items-center gap-2.5 px-4 font-bold sm:px-6" role="status">
    <x-ui.icon :name="$icon($card->result->value)" :size="20" :stroke="2" />
    <span class="min-w-0 flex-1">{{ $card->headline }}</span>
    @isset($at)
        <span class="shrink-0 text-xs font-bold ng-tabular" data-ago="{{ $at }}">{{ $ago($at) }}</span>
    @endisset
</div>

@if ($card->name !== null)
    <div @class(['grid gap-x-5 gap-y-4 p-4 sm:p-6', 'sm:grid-cols-[104px_minmax(0,1fr)]' => ! $compact, 'grid-cols-[56px_minmax(0,1fr)]' => $compact])>
        {{-- La photo pour reconnaître le client d'un coup d'œil ; sans photo, on le dit en orange. --}}
        @if ($card->photoUrl !== null)
            <img src="{{ $card->photoUrl }}" alt="" @class(['rounded-md object-cover', 'hidden size-[104px] sm:block' => ! $compact, 'size-14' => $compact])>
        @else
            <div @class([
                'flex flex-col items-center justify-center gap-1 rounded-md border-2 border-dashed border-brand bg-warning-soft text-warning',
                'hidden size-[104px] sm:flex' => ! $compact,
                'size-14' => $compact,
            ])>
                <span @class(['font-black leading-none ng-condensed', 'text-[40px]' => ! $compact, 'text-xl' => $compact]) aria-hidden="true">{{ $card->initials }}</span>
                @unless ($compact)
                    <span class="text-xs font-bold">{{ __('shell::shell.scan.no_photo') }}</span>
                @endunless
            </div>
        @endif
        <div class="min-w-0">
            <p @class(['truncate font-extrabold leading-tight tracking-tight ng-condensed', 'text-[30px] sm:text-[34px]' => ! $compact, 'text-2xl' => $compact])>{{ $card->name }}</p>
            <p class="mt-0.5 truncate text-[15px] text-ink-muted">{{ $card->subtitle }}</p>
            @if ($card->partner !== null || $card->photoUrl === null)
                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                    @if ($card->partner !== null)
                        <x-ui.partner :label="$card->partner" :color="(string) $card->partnerColor" :size="$compact ? 'sm' : 'md'" />
                    @endif
                    @if ($card->photoUrl === null)
                        <p @class(['inline-flex items-center gap-1 rounded-xs bg-warning-soft px-2 py-0.5 text-xs font-bold text-warning', 'sm:hidden' => ! $compact])><x-ui.icon name="camera" :size="14" />{{ __('shell::shell.scan.no_photo') }}</p>
                    @endif
                </div>
            @endif
            @if ($card->notes !== [] || $card->warnings !== [])
                {{-- À savoir : les pièces à renouveler, puis ce que l'équipe a écrit, à lire avant de laisser entrer. --}}
                <ul aria-label="{{ __('shell::shell.scan.to_know') }}" class="mt-3 grid gap-1.5">
                    @foreach ($card->warnings as $warning)
                        <li class="flex items-start gap-2 rounded-sm border border-danger bg-danger-soft px-2.5 py-1.5 text-[14px] font-semibold text-ink">
                            <x-ui.icon name="file-warning" :size="15" class="mt-0.5 text-danger" /><span class="line-clamp-2 min-w-0">{{ $warning }}</span>
                        </li>
                    @endforeach
                    @foreach (array_slice($card->notes, 0, $compact ? 2 : 3) as $note)
                        <li class="flex items-start gap-2 rounded-sm border border-brand bg-brand-soft px-2.5 py-1.5 text-[14px] font-semibold text-ink">
                            <x-ui.icon name="pin" :size="15" class="mt-0.5 text-brand-ink" /><span class="line-clamp-2 min-w-0">{{ $note }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($card->sessions !== null)
                {{-- Les séances du carnet en points : orange = restantes, gris = utilisées. --}}
                <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1.5">
                    <span class="flex flex-wrap gap-1" role="img" aria-label="{{ trans_choice('shell::shell.scan.entry.dots', $card->sessions['left'], ['count' => $card->sessions['left'], 'total' => $card->sessions['total']]) }}">
                        @for ($i = 0; $i < $card->sessions['total']; $i++)
                            <span @class(['size-3.5 rounded-full border-2', 'border-line bg-line' => $i < $card->sessions['total'] - $card->sessions['left'], 'border-brand-ink bg-brand' => $i >= $card->sessions['total'] - $card->sessions['left']])></span>
                        @endfor
                    </span>
                    <span @class(['text-[15px] font-extrabold', 'text-danger' => $card->sessions['left'] === 0, 'text-warning' => $card->sessions['left'] > 0 && $card->sessions['left'] <= 2])>{{ trans_choice('shell::shell.scan.entry.left', $card->sessions['left'], ['count' => $card->sessions['left']]) }}</span>
                </div>
            @endif
            @if ($card->info !== null)
                <p class="{{ $infoTone($card->infoTone) }} mt-3 rounded-sm border px-3 py-2 text-[14px] font-semibold">{{ $card->info }}</p>
            @endif
            @if ($card->facts !== [] && ! $compact)
                <dl class="mt-4 grid grid-cols-2 gap-x-6 gap-y-3 sm:grid-cols-3">
                    @foreach ($card->facts as $fact)
                        <div class="min-w-0">
                            <dt class="text-[13px] text-ink-muted">{{ $fact->label }}</dt>
                            <dd class="{{ $factTone($fact->tone) }} truncate text-xl font-bold ng-tabular">{{ $fact->value }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </div>
        @if ($card->facts !== [] && $compact)
            <dl class="col-span-2 grid grid-cols-3 gap-x-4">
                @foreach (array_slice($card->facts, 0, 3) as $fact)
                    <div class="min-w-0">
                        <dt class="truncate text-xs text-ink-muted">{{ $fact->label }}</dt>
                        <dd class="{{ $factTone($fact->tone) }} truncate font-bold ng-tabular">{{ $fact->value }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </div>
@endif

@if ($card->actions !== [])
    <div @class(['flex flex-wrap gap-2 px-4 pb-4 sm:px-6 sm:pb-6', 'pt-4 sm:pt-5' => $card->name === null])>
        @foreach ($card->actions as $action)
            @if ($action->call !== null)
                <x-ui.button :variant="$action->primary ? 'primary' : 'secondary'" wire:click="{{ $action->call }}" wire:loading.attr="disabled" class="{{ $compact ? 'grow sm:grow-0' : '' }}">
                    <x-ui.icon :name="$action->icon" :size="18" />{{ $action->label }}
                </x-ui.button>
            @elseif ($action->url !== null)
                <x-ui.button :variant="$action->primary ? 'primary' : 'secondary'" :href="$action->url" wire:navigate class="{{ $compact ? 'grow sm:grow-0' : '' }}">
                    <x-ui.icon :name="$action->icon" :size="18" />{{ $action->label }}
                </x-ui.button>
            @else
                <x-ui.button :variant="$action->primary ? 'primary' : 'secondary'" x-on:click="$dispatch('ng-command', { term: {{ \Illuminate\Support\Js::from($action->search) }} })" class="{{ $compact ? 'grow sm:grow-0' : '' }}">
                    <x-ui.icon :name="$action->icon" :size="18" />{{ $action->label }}
                </x-ui.button>
            @endif
        @endforeach
    </div>
@endif
@if (($letIn ?? null) !== null)
    {{-- « Laisser entrer quand même » : le motif, et le code du gérant quand la salle le demande. --}}
    @php
        $l = fn (string $key, array $replace = []): string => __('shell::shell.scan.let_in.'.$key, $replace);
        $rule = $letIn['rule'];
    @endphp
    <form wire:submit="confirmLetIn" class="mx-4 mb-4 grid gap-3 rounded-sm border-2 border-ink p-3.5 sm:mx-6 sm:mb-6 sm:p-4">
        <p class="text-[17px] font-extrabold">{{ $l('title', ['name' => $letIn['first']]) }}</p>
        <div class="grid gap-1.5">
            <p class="text-[14px] font-bold" id="let-why">{{ $l('why') }}</p>
            <div class="flex flex-wrap gap-1.5" role="group" aria-labelledby="let-why">
                @foreach (['renews', 'pays_on_exit', 'guest', 'other'] as $m)
                    <button type="button" wire:click="pickMotive('{{ $m }}')" aria-pressed="{{ $motive === $m ? 'true' : 'false' }}"
                            @class(['ng-press inline-flex min-h-10 items-center rounded-sm border px-3 text-sm font-bold', 'border-ink bg-ink text-ink-inverse' => $motive === $m, 'border-line-control bg-surface hover:border-ink' => $motive !== $m])>{{ $l('motives.'.$m) }}</button>
                @endforeach
            </div>
            @if ($motive === 'other')
                <label class="sr-only" for="f-let-note">{{ $l('note') }}</label>
                <input id="f-let-note" type="text" maxlength="200" wire:model="letNote" placeholder="{{ $l('note') }}"
                       class="h-11 w-full rounded-sm border border-line-control bg-surface px-3 text-[15px] focus:border-ink focus:outline-none">
            @endif
        </div>
        @if ($rule->needsCode)
            <div class="grid gap-2 rounded-sm bg-surface-sunken p-3">
                <p class="flex items-center gap-2 text-[14px] font-extrabold"><x-ui.icon name="key-round" :size="16" />{{ $rule->blocked ? $l('code_blocked') : $l('code_again', ['count' => $rule->usedThisMonth]) }}</p>
                @if ($letIn['approvers'] === [])
                    <p class="text-[13px] text-ink-muted">{{ $l('no_manager') }}</p>
                @else
                    <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_9rem]">
                        <label class="sr-only" for="f-let-approver">{{ $l('manager') }}</label>
                        <select id="f-let-approver" wire:model="approverId" class="h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[15px] focus:border-ink focus:outline-none">
                            <option value="">{{ $l('manager') }}</option>
                            @foreach ($letIn['approvers'] as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        <label class="sr-only" for="f-let-pin">{{ $l('pin') }}</label>
                        <input id="f-let-pin" type="password" inputmode="numeric" autocomplete="off" maxlength="8" wire:model="approverPin" placeholder="{{ $l('pin') }}"
                               class="h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-center text-[17px] tracking-[0.3em] placeholder:text-[14px] placeholder:tracking-normal focus:border-ink focus:outline-none">
                    </div>
                @endif
            </div>
        @endif
        <p class="text-[13px] text-ink-muted">
            @if ($rule->usedThisMonth === 0)
                {{ $l('first_time', ['month' => $letIn['month']]) }}
            @else
                {{ trans_choice('shell::shell.scan.let_in.already', $rule->usedThisMonth, ['count' => $rule->usedThisMonth, 'date' => $letIn['last']]) }}
            @endif
            {{ $rule->free === 0 ? $l('rule_always_code') : trans_choice('shell::shell.scan.let_in.rule', $rule->free, ['count' => $rule->free]) }}
        </p>
        @if ($letError !== '')
            <p role="alert" class="text-[13px] font-bold text-danger">{{ $letError }}</p>
        @endif
        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" variant="dark" wire:loading.attr="disabled" wire:target="confirmLetIn" :disabled="$motive === '' || ($rule->needsCode && $letIn['approvers'] === [])">
                <x-ui.icon name="user-check" :size="18" />{{ $l('confirm') }}
            </x-ui.button>
            <x-ui.button type="button" variant="secondary" wire:click="closeLetIn">{{ $l('cancel') }}</x-ui.button>
        </div>
        <p class="text-[13px] text-ink-muted">{{ $l('after') }}</p>
    </form>
@endif
@if (($guestForm ?? null) !== null)
    {{-- « Entrer avec un invité » : nom et téléphone, l'invité devient un client à relancer. --}}
    @php
        $g = fn (string $key, array $replace = []): string => __('shell::shell.scan.guest.'.$key, $replace);
        $field = 'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-[15px] focus:border-ink focus:outline-none';
    @endphp
    <form wire:submit="confirmGuest" class="mx-4 mb-4 grid gap-3 rounded-sm border-2 border-ink p-3.5 sm:mx-6 sm:mb-6 sm:p-4">
        <p class="text-[17px] font-extrabold">{{ $g('title', ['name' => $guestForm['first']]) }}</p>
        <p class="text-[13px] text-ink-muted">{{ trans_choice('shell::shell.scan.guest.left', $guestForm['rule']->left(), ['count' => $guestForm['rule']->left(), 'allowed' => $guestForm['rule']->allowed, 'month' => $guestForm['month']]) }}</p>
        <div class="grid gap-2 sm:grid-cols-2">
            <div class="grid gap-1">
                <label for="f-guest-first" class="text-[13px] font-bold">{{ $g('first') }}</label>
                <input id="f-guest-first" type="text" maxlength="80" autocomplete="off" wire:model="guestFirst" class="{{ $field }}">
            </div>
            <div class="grid gap-1">
                <label for="f-guest-last" class="text-[13px] font-bold">{{ $g('last') }}</label>
                <input id="f-guest-last" type="text" maxlength="80" autocomplete="off" wire:model="guestLast" class="{{ $field }}">
            </div>
            <div class="grid gap-1 sm:col-span-2">
                <label for="f-guest-phone" class="text-[13px] font-bold">{{ $g('phone') }}</label>
                <input id="f-guest-phone" type="tel" inputmode="tel" maxlength="30" autocomplete="off" wire:model="guestPhone" class="{{ $field }}">
            </div>
        </div>
        @if ($guestError !== '')
            <p role="alert" class="text-[13px] font-bold text-danger">{{ $guestError }}</p>
        @endif
        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" variant="dark" wire:loading.attr="disabled" wire:target="confirmGuest">
                <x-ui.icon name="user-plus" :size="18" />{{ $g('confirm') }}
            </x-ui.button>
            <x-ui.button type="button" variant="secondary" wire:click="closeGuest">{{ $g('cancel') }}</x-ui.button>
        </div>
        <p class="text-[13px] text-ink-muted">{{ $g('after') }}</p>
    </form>
@endif
@if ($card->foot !== null)
    <p @class(['px-4 pb-4 text-[13px] text-ink-muted sm:px-6 sm:pb-5', '-mt-1 sm:-mt-2' => $card->actions !== [], 'pt-4' => $card->actions === []])>{{ $card->foot }}</p>
@endif
