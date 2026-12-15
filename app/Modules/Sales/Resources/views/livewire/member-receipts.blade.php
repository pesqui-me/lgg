{{-- « Mes reçus » sur le téléphone du client : ses derniers achats, chacun ouvre son reçu en ligne. --}}
<div @class(['hidden' => $receipts === []])>
    @if ($receipts !== [])
        <section aria-labelledby="receipts-title" class="grid gap-2.5">
            <h2 id="receipts-title" class="text-[17px] font-extrabold">{{ __('sales::sales.tab.member.receipts') }}</h2>
            <ul class="grid gap-2">
                @foreach ($receipts as $r)
                    <li wire:key="receipt-{{ $r['id'] }}">
                        <a href="{{ $r['url'] }}" class="ng-press flex items-center gap-3 rounded-[14px] border border-line bg-surface p-3.5">
                            <span aria-hidden="true" class="flex size-10 shrink-0 items-center justify-center rounded-[10px] bg-surface-sunken"><x-ui.icon name="receipt" :size="20" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-[15px] font-extrabold">{{ $r['what'] }}</span>
                                <span class="block truncate text-[13px] text-ink-muted">{{ $r['when'] }} · {{ $r['reference'] }}@if ($r['note'] !== '') · {{ $r['note'] }}@endif</span>
                            </span>
                            <span class="shrink-0 text-[15px] font-extrabold whitespace-nowrap tabular-nums">{{ $r['amount'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
