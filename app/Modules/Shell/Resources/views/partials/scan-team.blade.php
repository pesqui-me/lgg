{{-- Un badge d'équipe passé au scan : arrivée ou départ, à quelle heure. --}}
<div role="status" class="flex items-center gap-4 border-l-[6px] border-ink p-4 sm:px-6">
    <span class="flex size-11 shrink-0 items-center justify-center rounded-sm bg-surface-sunken text-ink" aria-hidden="true"><x-ui.icon name="{{ $team['arriving'] ? 'log-in' : 'log-out' }}" :size="22" /></span>
    <div class="min-w-0 flex-1">
        <p class="text-[12px] font-bold uppercase tracking-wide text-ink-muted">{{ __('shell::shell.scan.team.kicker') }} · {{ $team['arriving'] ? __('shell::shell.scan.team.in') : __('shell::shell.scan.team.out') }}</p>
        <p class="truncate text-[22px] font-extrabold leading-tight">{{ $team['name'] }}</p>
        <p class="text-[15px] text-ink-muted">
            @if ($team['repeat'])
                {{ __('shell::shell.scan.team.repeat', ['time' => $team['time']]) }}
            @elseif ($team['arriving'])
                {{ __('shell::shell.scan.team.in_at', ['time' => $team['time']]) }}
            @else
                {{ $team['since'] !== '' ? __('shell::shell.scan.team.out_since', ['time' => $team['time'], 'since' => $team['since']]) : __('shell::shell.scan.team.out_at', ['time' => $team['time']]) }}
            @endif
        </p>
    </div>
</div>
