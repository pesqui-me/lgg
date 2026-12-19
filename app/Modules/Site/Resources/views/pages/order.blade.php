@extends('site::layout', ['title' => __('site::site.order.title')])

@section('content')
    <section class="mx-auto grid max-w-xl gap-6 px-4 py-16 sm:px-6">
        @if ($order->isReservation())
            <div class="grid gap-3 rounded-md border border-line bg-surface p-6 text-center sm:p-10">
                <p @class(['text-sm font-bold uppercase tracking-wide', 'text-success' => ! $lapsed, 'text-warning' => $lapsed])>{{ $lapsed ? __('site::site.order.reservation_lapsed') : __('site::site.order.reservation_saved') }}</p>
                <h1 class="text-4xl font-black uppercase italic ng-condensed">{{ $order->customer_name === '' ? __('site::site.order.thanks_plain') : __('site::site.order.thanks', ['name' => $order->customer_name]) }}</h1>
                <p class="text-ink-muted">{{ __('site::site.order.code_label') }}</p>
                <p class="font-mono text-4xl font-bold tracking-[0.3em] text-brand">{{ $order->code }}</p>
                <p class="text-lg font-semibold">{{ $lapsed ? __('site::site.order.reservation_lapsed_hint', ['club' => $club?->name ?? '']) : __('site::site.order.pay_at_desk', ['amount' => $order->total()->format($locale), 'club' => $club?->name ?? '', 'until' => $until]) }}</p>
                <p class="text-ink-muted">{{ __('site::site.order.reserved_next', ['club' => $club?->name ?? '']) }}</p>
                @if ($order->customer_email !== '')
                    <p class="text-sm text-ink-muted">{{ __('site::site.order.recap_sent', ['email' => $order->customer_email]) }}</p>
                @endif
            </div>
        @elseif ($order->isPaid())
            <div class="grid gap-3 rounded-md border border-line bg-surface p-6 text-center sm:p-10">
                <p class="text-sm font-bold uppercase tracking-wide text-success">{{ $order->total()->isZero() ? __('site::site.order.reserved') : __('site::site.order.paid') }}</p>
                <h1 class="text-4xl font-black uppercase italic ng-condensed">{{ $order->customer_name === '' ? __('site::site.order.thanks_plain') : __('site::site.order.thanks', ['name' => $order->customer_name]) }}</h1>
                <p class="text-ink-muted">{{ __('site::site.order.code_label') }}</p>
                <p class="font-mono text-4xl font-bold tracking-[0.3em] text-brand">{{ $order->code }}</p>
                <p class="text-ink-muted">{{ $next }}</p>
                @if ($order->customer_email !== '')
                    <p class="text-sm text-ink-muted">{{ __('site::site.order.email_sent', ['email' => $order->customer_email]) }}</p>
                @endif
            </div>
        @else
            <div class="grid gap-3 rounded-md border border-line bg-surface p-6 text-center sm:p-10">
                <p class="text-sm font-bold uppercase tracking-wide text-warning">{{ __('site::site.order.pending') }}</p>
                <h1 class="text-3xl font-black uppercase italic ng-condensed">{{ __('site::site.order.pending_title') }}</h1>
                <p class="text-ink-muted">{{ __('site::site.order.pending_hint') }}</p>
                @if ($payUrl)
                    <a href="{{ $payUrl }}" class="mx-auto mt-2 inline-flex h-12 items-center rounded-sm bg-brand px-6 font-bold uppercase tracking-wide text-on-brand hover:bg-brand-strong">{{ __('site::site.order.pay') }}</a>
                @endif
            </div>
        @endif
        <dl class="grid gap-2 rounded-md border border-line p-6 text-sm">
            <div class="flex justify-between gap-4"><dt class="text-ink-muted">{{ __('site::site.order.offer') }}</dt><dd class="text-right font-semibold">{{ $order->offer_name }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-ink-muted">{{ __('site::site.order.club') }}</dt><dd class="text-right font-semibold">{{ $club?->name }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-ink-muted">{{ $order->isReservation() && $order->registrationFee() === null ? __('site::site.order.total_due') : __('site::site.order.amount') }}</dt><dd class="text-right font-semibold tabular-nums">{{ $order->amount->isZero() ? __('site::site.order.free') : $order->amount->format($locale) }}@if ($order->price_label !== null && $order->listPrice() !== null)<span class="block text-[13px] font-normal text-ink-muted">{{ __('site::site.order.price_rule', ['label' => $order->price_label, 'price' => $order->listPrice()->format($locale)]) }}</span>@endif</dd></div>
            @if ($order->registrationFee() !== null)
                <div class="flex justify-between gap-4"><dt class="text-ink-muted">{{ __('site::site.order.fee') }}</dt><dd class="text-right font-semibold tabular-nums">@if ($order->registrationFeeOffered() !== null){{ __('site::site.order.free') }}<span class="block text-[13px] font-normal text-ink-muted">{{ __('site::site.order.fee_offered', ['label' => (string) $order->registration_fee_label, 'price' => $order->registrationFeeOffered()->format($locale)]) }}</span>@else{{ $order->registrationFee()->format($locale) }}@endif</dd></div>
                <div class="flex justify-between gap-4 border-t border-line pt-2"><dt class="font-semibold">{{ $order->isReservation() ? __('site::site.order.total_due') : __('site::site.order.total') }}</dt><dd class="text-right font-bold tabular-nums">{{ $order->total()->format($locale) }}</dd></div>
            @endif
        </dl>
    </section>
@endsection
