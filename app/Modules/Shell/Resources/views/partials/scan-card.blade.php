@php
    /** @var \App\Modules\Shell\Data\ScanCard $card */
    $banner = fn (string $result): string => match ($result) {
        'allowed' => 'bg-success-soft text-success',
        'refused' => 'bg-danger-soft text-danger',
        default => 'bg-warning-soft text-warning',
    };
    $icon = fn (string $result): string => match ($result) {
        'allowed' => 'circle-check',
        'refused' => 'circle-x',
        default => 'scan-line',
    };
    $factTone = fn (string $tone): string => match ($tone) {
        'warning' => 'text-warning',
        'danger' => 'text-danger',
        default => 'text-ink',
    };
    $ago = fn (int $at): string => \Carbon\CarbonImmutable::createFromTimestamp($at)->settings(['locale' => app()->getLocale()])->diffForHumans(['short' => true]);
    $compact = $compact ?? false;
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
        {{-- La photo viendra avec le module Clients ; en attendant, les initiales. --}}
        <div @class([
            'flex items-center justify-center rounded-md bg-brand-soft font-black text-brand-ink ng-condensed',
            'hidden size-[104px] text-[44px] sm:flex' => ! $compact,
            'size-14 text-2xl' => $compact,
        ]) aria-hidden="true">{{ $card->initials }}</div>
        <div class="min-w-0">
            <p @class(['truncate font-extrabold leading-tight tracking-tight ng-condensed', 'text-[30px] sm:text-[34px]' => ! $compact, 'text-2xl' => $compact])>{{ $card->name }}</p>
            <p class="mt-0.5 truncate text-[15px] text-ink-muted">{{ $card->subtitle }}</p>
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
            @if ($action->url !== null)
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
