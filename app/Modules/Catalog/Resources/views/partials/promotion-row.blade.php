{{-- Une promotion en une ligne : nom, état, remise, prix visés, dates, ventes. --}}
@php($tag = $canManage ? 'a' : 'div')
<{{ $tag }} @if ($canManage) href="{{ route('catalog.promotions.edit', $promo['publicId']) }}" wire:navigate @endif
    @class([
        'flex min-w-0 items-center gap-3.5 rounded-md border px-4 py-3.5',
        'ng-press hover:shadow-[0_2px_10px_rgba(0,0,0,.06)]' => $canManage,
        'border-brand/40 bg-brand-soft/60' => in_array($promo['state'], ['running', 'scheduled'], true),
        'border-line bg-surface' => ! in_array($promo['state'], ['running', 'scheduled'], true),
    ])>
    <span @class(['flex size-10 shrink-0 items-center justify-center rounded-sm', 'bg-brand text-on-brand' => $promo['state'] === 'running', 'bg-surface-sunken text-ink' => $promo['state'] !== 'running'])><x-ui.icon name="percent" :size="20" /></span>
    <span class="min-w-0 flex-1">
        <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <span class="truncate text-[16px] font-extrabold">{{ $promo['name'] }}</span>
            <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[12px] font-bold {{ $promo['tone'] }}"><span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ $promo['stateLabel'] }}</span>
            @if ($promo['code'] !== null)<span class="rounded-xs bg-surface px-1.5 py-0.5 font-mono text-[12px] font-bold text-ink">{{ $promo['code'] }}</span>@endif
        </span>
        <span class="mt-0.5 block text-[13.5px] text-ink-muted">{{ $promo['line'] }}</span>
    </span>
    @if ($canManage)<x-ui.icon name="chevron-right" :size="18" class="shrink-0 text-ink-muted" />@endif
</{{ $tag }}>
