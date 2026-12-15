<div class="grid grid-cols-1 gap-4">
    <header class="flex flex-wrap items-end gap-x-5 gap-y-3">
        <div class="min-w-0">
            <a href="{{ route('catalog.offers') }}" wire:navigate class="text-[13px] font-semibold text-brand-ink hover:underline">{{ __('catalog::catalog.list.title') }}</a>
            <h1 class="text-[34px] font-extrabold leading-none tracking-tight ng-condensed">{{ __('catalog::catalog.promotions.all') }}</h1>
            <p class="mt-1 text-[13px] text-ink-muted">{{ __('catalog::catalog.promotions.all_intro') }}</p>
        </div>
        @if ($canManage)
            <x-ui.button :href="route('catalog.promotions.create')" wire:navigate class="ml-auto h-12"><x-ui.icon name="percent" :size="18" />{{ __('catalog::catalog.promotions.new') }}</x-ui.button>
        @endif
    </header>
    @if ($rows === [])
        <div class="flex flex-col items-center gap-2 rounded-md border border-line bg-surface px-5 py-10 text-center">
            <p class="text-lg font-extrabold">{{ __('catalog::catalog.promotions.none') }}</p>
            <p class="max-w-[52ch] text-sm text-ink-muted">{{ __('catalog::catalog.promotions.none_hint') }}</p>
        </div>
    @else
        @foreach (['live' => $live, 'closed' => $closed] as $section => $list)
            @if ($list !== [])
                <section class="grid max-w-4xl grid-cols-1 gap-2.5" aria-labelledby="promos-{{ $section }}">
                    <h2 id="promos-{{ $section }}" class="mt-2 text-[13px] font-semibold uppercase tracking-wider text-ink-muted">{{ __('catalog::catalog.promotions.section_'.$section) }}</h2>
                    @foreach ($list as $promo)
                        <div wire:key="promo-{{ $promo['publicId'] }}" class="min-w-0">@include('catalog::partials.promotion-row', ['promo' => $promo, 'canManage' => $canManage])</div>
                    @endforeach
                </section>
            @endif
        @endforeach
    @endif
</div>
