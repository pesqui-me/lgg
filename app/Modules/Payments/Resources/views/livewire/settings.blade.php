<div class="grid gap-6">
    <div>
        <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ __('payments::payments.settings.title') }}</h1>
        <p class="mt-1 text-ink-muted">{{ __('payments::payments.settings.intro') }}</p>
    </div>

    @if (session('payments.saved'))
        <x-ui.alert tone="success">{{ __('payments::payments.settings.saved') }}</x-ui.alert>
    @endif
    @if (! $licensed)
        <x-ui.alert tone="warning">{{ __('payments::payments.settings.not_licensed') }}</x-ui.alert>
    @endif
    @if ($error !== '')
        <x-ui.alert tone="danger">{{ $error }}</x-ui.alert>
    @endif

    <x-ui.card :title="__('payments::payments.settings.providers')">
        <form wire:submit="save" class="grid gap-4">
            <ul class="grid gap-3">
                @foreach ($states as $i => $state)
                    <li wire:key="provider-{{ $state->provider->value }}" class="grid gap-3 rounded-sm border border-line p-4">
                        <label class="flex items-start gap-3">
                            <input type="checkbox" wire:model="enabled.{{ $state->provider->value }}" class="mt-1 size-5 accent-[var(--ng-brand)]">
                            <span>
                                <span class="block text-lg font-bold">{{ $state->provider->label() }}</span>
                                <span class="block text-sm text-ink-muted">{{ __('payments::payments.providers.'.$state->provider->value) }}</span>
                            </span>
                        </label>
                        <div class="flex flex-wrap gap-2">
                            @if ($state->configured)
                                <x-ui.badge tone="success">{{ __('payments::payments.settings.keys_ok') }}</x-ui.badge>
                            @else
                                <x-ui.badge tone="danger">{{ __('payments::payments.settings.keys_missing') }}</x-ui.badge>
                            @endif
                            <x-ui.badge :tone="$state->sandbox ? 'warning' : 'brand'">{{ $state->sandbox ? __('payments::payments.settings.sandbox') : __('payments::payments.settings.live') }}</x-ui.badge>
                            @unless ($supports[$i])
                                <x-ui.badge tone="danger">{{ __('payments::payments.settings.currency_unsupported', ['currency' => $currency]) }}</x-ui.badge>
                            @endunless
                        </div>
                        <div class="grid gap-1">
                            <p class="text-[13px] font-semibold">{{ __('payments::payments.settings.webhook') }}</p>
                            <code class="block overflow-x-auto rounded-xs bg-surface-sunken px-3 py-2 text-sm">{{ $state->webhookUrl }}</code>
                        </div>
                    </li>
                @endforeach
            </ul>
            <p class="text-sm text-ink-muted">{{ __('payments::payments.settings.keys_hint') }}</p>
            <div class="flex flex-wrap gap-3">
                <x-ui.button type="submit" wire:loading.attr="disabled">{{ __('payments::payments.settings.save') }}</x-ui.button>
                @if ($usable !== [])
                    <x-ui.button variant="secondary" wire:click="test" wire:loading.attr="disabled">{{ __('payments::payments.settings.test') }}</x-ui.button>
                @endif
            </div>
        </form>
    </x-ui.card>

    <x-ui.card :title="__('payments::payments.settings.recent')" flush>
        @if ($payments->isEmpty())
            <p class="p-6 text-ink-muted">{{ __('payments::payments.settings.none') }}</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($payments as $p)
                    <li wire:key="payment-{{ $p->public_id }}" class="grid gap-1 px-4 py-3 sm:grid-cols-[1fr_auto] sm:items-center sm:px-6">
                        <div class="min-w-0">
                            <p class="truncate font-medium">{{ $p->description }}</p>
                            <p class="text-sm text-ink-muted">{{ $p->created_at->setTimezone($timezone)->format('d/m/Y H:i') }} · {{ $p->provider?->label() ?? '—' }}@if ($p->customer['name'] ?? null) · {{ $p->customer['name'] }}@endif</p>
                        </div>
                        <div class="flex items-center gap-3 sm:justify-end">
                            <span class="font-semibold tabular-nums">{{ $p->amount->format($locale) }}</span>
                            @if ($p->status === \App\Modules\Payments\Enums\PaymentStatus::Succeeded)
                                <x-ui.badge tone="success">{{ __('payments::payments.status.succeeded') }}</x-ui.badge>
                            @elseif ($p->isOpen())
                                <x-ui.badge tone="info">{{ __('payments::payments.status.pending') }}</x-ui.badge>
                            @else
                                <x-ui.badge>{{ __('payments::payments.status.expired') }}</x-ui.badge>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>
</div>
