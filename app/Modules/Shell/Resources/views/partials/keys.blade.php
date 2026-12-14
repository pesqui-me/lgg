{{-- Touches d'un raccourci : « mod » devient Ctrl, ou ⌘ sur Mac ; « shift » Maj, etc. --}}
<span @class(['items-center gap-1', $class ?? 'inline-flex'])>
    @foreach ($keys as $key)
        <kbd class="inline-flex h-6 min-w-6 items-center justify-center rounded-xs border border-line bg-surface px-1.5 font-sans text-xs font-semibold text-ink-muted"
             @if ($key === 'mod') x-data x-text="window.ngModKey ? window.ngModKey() : 'Ctrl'" @endif>{{ match ($key) {
                'mod' => 'Ctrl',
                'shift' => __('shell::shell.command.keys.shift'),
                'enter' => __('shell::shell.command.keys.enter'),
                'esc' => __('shell::shell.command.keys.esc'),
                default => mb_strtoupper($key),
            } }}</kbd>
    @endforeach
</span>
