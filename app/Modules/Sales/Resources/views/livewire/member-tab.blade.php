{{-- « Mon ardoise » sur le téléphone du client : ce qu'il doit, le plafond, ce qu'il a pris. Rien sans ardoise ouverte. --}}
@php
    $m = fn (string $key, array $replace = []): string => __('sales::sales.tab.member.'.$key, $replace);
@endphp
<div @class(['grid gap-4', 'hidden' => $tabs === []])>
    @foreach ($tabs as $tab)
        <section wire:key="member-tab-{{ $tab['id'] }}" aria-labelledby="tab-{{ $tab['id'] }}-title" class="grid gap-3">
            <div class="grid gap-2 rounded-[16px] border border-line bg-surface p-[18px]">
                <h2 id="tab-{{ $tab['id'] }}-title" class="text-[14px] font-bold text-ink-muted">{{ $m('title') }}@if ($tab['branch'] !== '') · {{ $tab['branch'] }}@endif</h2>
                <p class="text-[40px] leading-none font-extrabold tabular-nums ng-condensed">{{ $tab['due']->format($locale) }}</p>
                <div role="img" aria-label="{{ $m('gauge', ['due' => $tab['due']->format($locale), 'limit' => $tab['limit']->format($locale)]) }}" class="mt-1 h-2.5 overflow-hidden rounded-full bg-surface-sunken">
                    <div @class(['h-full rounded-full', 'bg-danger' => $tab['percent'] >= 90, 'bg-brand' => $tab['percent'] < 90]) style="width: {{ $tab['percent'] }}%"></div>
                </div>
                <p class="text-[13px] text-ink-muted">{{ $m('limit', ['limit' => $tab['limit']->format($locale), 'date' => str_replace(' ', "\u{00A0}", $tab['opened'])]) }}</p>
                <p class="rounded-[10px] bg-brand-soft px-3 py-2.5 text-[14px] leading-snug">{{ $m('how') }}</p>
            </div>
            <div class="overflow-hidden rounded-[16px] border border-line bg-surface">
                <h3 class="border-b border-line px-4 py-3 text-[15px] font-extrabold">{{ $m('taken') }}</h3>
                <ul class="divide-y divide-line text-[14px]">
                    @foreach ($tab['rows'] as $row)
                        <li wire:key="member-row-{{ $row['id'] }}" class="flex gap-2.5 px-4 py-2.5">
                            <span class="w-[4.75rem] shrink-0 text-ink-muted">{{ $row['when'] }}</span>
                            <span class="min-w-0 flex-1">{{ $row['label'] }}</span>
                            <b class="shrink-0 whitespace-nowrap tabular-nums">{{ $row['amount']->format($locale) }}</b>
                        </li>
                    @endforeach
                    @foreach ($tab['payments'] as $i => $payment)
                        <li wire:key="member-pay-{{ $i }}" class="flex gap-2.5 px-4 py-2.5 text-success">
                            <span class="w-[4.75rem] shrink-0">{{ $payment['when'] }}</span>
                            <span class="min-w-0 flex-1">{{ $m('paid', ['method' => $payment['method']]) }}</span>
                            <b class="shrink-0 whitespace-nowrap tabular-nums">−{{ $payment['amount']->format($locale) }}</b>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endforeach
</div>
