<div class="grid gap-6">
    <x-ui.card>
        <div class="grid gap-1 text-center">
            <p class="text-sm text-ink-muted">{{ $payment->description }}</p>
            <p class="text-[32px] font-bold tabular-nums tracking-tight">{{ $payment->amount->format($locale) }}</p>
        </div>
    </x-ui.card>

    @if ($paid)
        <x-ui.alert tone="success">
            <p class="font-semibold">{{ __('payments::payments.checkout.paid') }}</p>
            <p class="text-sm">{{ __('payments::payments.checkout.paid_hint', ['provider' => $payment->provider?->label() ?? '']) }}</p>
        </x-ui.alert>
        @if ($payment->return_url)
            <x-ui.button :href="$payment->return_url">{{ __('payments::payments.checkout.continue') }}</x-ui.button>
        @endif
    @elseif (! $open)
        <x-ui.alert tone="warning">{{ __('payments::payments.checkout.expired') }}</x-ui.alert>
        @if ($payment->return_url)
            <x-ui.button variant="secondary" :href="$payment->return_url">{{ __('payments::payments.checkout.back') }}</x-ui.button>
        @endif
    @else
        @if ($returned)
            <x-ui.alert tone="info">{{ __('payments::payments.checkout.not_confirmed') }}</x-ui.alert>
        @endif
        @if ($error !== '')
            <x-ui.alert tone="danger">{{ $error }}</x-ui.alert>
        @endif

        @if ($providers === [])
            <x-ui.alert tone="warning">{{ __('payments::payments.checkout.unavailable') }}</x-ui.alert>
        @else
            <div class="grid gap-3">
                <p class="text-center font-semibold">{{ count($providers) > 1 ? __('payments::payments.checkout.choose') : __('payments::payments.checkout.pay_with') }}</p>
                @foreach ($providers as $provider)
                    <button type="button" wire:click="choose('{{ $provider->value }}')" wire:loading.attr="disabled"
                        class="flex min-h-16 items-center justify-between gap-4 rounded-md border border-line-control bg-surface px-5 py-4 text-left hover:border-brand hover:bg-brand-soft disabled:opacity-50">
                        <span>
                            <span class="block text-lg font-bold">{{ $provider->label() }}</span>
                            <span class="block text-sm text-ink-muted">{{ __('payments::payments.providers.'.$provider->value) }}</span>
                        </span>
                        <span aria-hidden="true" class="text-xl">→</span>
                    </button>
                @endforeach
                <p class="text-center text-sm text-ink-muted" wire:loading>{{ __('payments::payments.checkout.redirecting') }}</p>
            </div>
        @endif
    @endif

    @if ($needsKkiapay && $open && ! $paid)
        <script src="https://cdn.kkiapay.me/k.js"></script>
        <script>
            window.addEventListener('payments-widget', (event) => {
                const params = event.detail.params;
                if (typeof openKkiapayWidget !== 'function') return;
                if (typeof addSuccessListener === 'function') {
                    addSuccessListener((response) => {
                        const id = response && (response.transactionId || response.transaction_id);
                        if (id) window.location.href = params.callback + '?transaction_id=' + encodeURIComponent(id);
                    });
                }
                openKkiapayWidget(params);
            });
        </script>
    @endif
</div>
