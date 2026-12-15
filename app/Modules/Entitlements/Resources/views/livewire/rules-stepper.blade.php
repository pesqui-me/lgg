{{-- Une durée en jours : − / nombre tapable / +. La clé change avec la valeur pour que le champ
     montre toujours la valeur enregistrée (elle peut avoir été ajustée). --}}
<span wire:key="stepper-{{ $field }}-{{ $value }}" class="inline-flex h-11 items-center overflow-hidden rounded-sm border border-line-control bg-surface focus-within:border-ink">
    <button type="button" wire:click="step('{{ $field }}', -1)" wire:loading.attr="disabled" wire:target="step, put" @disabled($value <= $floor)
            aria-label="{{ __('entitlements::entitlements.rules.less', ['what' => $label]) }}"
            class="ng-press flex h-full w-10 items-center justify-center hover:bg-surface-sunken disabled:opacity-35"><x-ui.icon name="minus" :size="16" /></button>
    <input type="text" inputmode="numeric" autocomplete="off" value="{{ $value }}" aria-label="{{ $label }}"
           wire:change="put('{{ $field }}', $event.target.value)" x-on:keydown.enter.prevent="$el.blur()"
           class="h-full w-12 border-x border-line bg-transparent text-center text-base font-extrabold tabular-nums outline-none">
    <button type="button" wire:click="step('{{ $field }}', 1)" wire:loading.attr="disabled" wire:target="step, put" @disabled($value >= $ceil)
            aria-label="{{ __('entitlements::entitlements.rules.more', ['what' => $label]) }}"
            class="ng-press flex h-full w-10 items-center justify-center hover:bg-surface-sunken disabled:opacity-35"><x-ui.icon name="plus" :size="16" /></button>
</span>
