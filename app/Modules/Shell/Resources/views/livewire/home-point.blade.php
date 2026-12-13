<div wire:poll.120s.visible x-data="{ copied: false, text: @js($text) }">
    <x-ui.panel :title="__('shell::shell.home.point.title')" :subtitle="__('shell::shell.home.point.subtitle')">
        <pre class="max-h-64 overflow-auto whitespace-pre-wrap rounded-sm bg-surface-sunken px-3 py-2.5 font-sans text-[13px] leading-relaxed">{{ $text }}</pre>
        <div class="mt-3 grid grid-cols-2 gap-2">
            <button type="button" class="ng-press inline-flex h-11 items-center justify-center gap-2 rounded-sm bg-chrome px-3 text-sm font-semibold text-on-chrome hover:bg-[#3a3a37]"
                    x-on:click="navigator.clipboard.writeText(text).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                <x-ui.icon x-show="! copied" name="copy" :size="18" /><x-ui.icon x-cloak x-show="copied" name="check" :size="18" />
                <span x-text="copied ? @js(__('shell::shell.home.point.copied')) : @js(__('shell::shell.home.point.copy'))">{{ __('shell::shell.home.point.copy') }}</span>
            </button>
            <a href="https://wa.me/?text={{ rawurlencode($text) }}" target="_blank" rel="noopener" class="ng-press inline-flex h-11 items-center justify-center gap-2 rounded-sm border border-line-control bg-surface px-3 text-sm font-semibold hover:bg-surface-sunken">
                <x-ui.icon name="message-circle" :size="18" />{{ __('shell::shell.home.point.share') }}
            </a>
        </div>
    </x-ui.panel>
</div>
