{{-- « Mes venues » : un carré par jour, les 30 derniers jours, plein les jours de venue. --}}
@php
    $m = fn (string $key, array $replace = []): string => __('entitlements::entitlements.member.'.$key, $replace);
@endphp
{{-- Jamais venu : le bloc ne prend pas de place dans la page. --}}
<div @class(['hidden' => $days === null])>
    @if ($days !== null)
        <section aria-labelledby="visits-title" class="grid gap-2.5 rounded-[16px] border border-line bg-surface px-4 py-3.5">
            <div class="flex items-baseline gap-2">
                <h2 id="visits-title" class="me-auto text-[17px] font-extrabold">{{ $m('visits') }}</h2>
                <span class="text-[14px] text-ink-muted"><b class="text-[20px] text-ink ng-tabular">{{ $days['count'] }}</b> {{ $m('visits_in', ['days' => count($days['days'])]) }}</span>
            </div>
            <div role="img" aria-label="{{ trans_choice('entitlements::entitlements.member.visits_aria', $days['count'], ['days' => count($days['days'])]) }}" class="grid grid-cols-15 gap-[3px]">
                @foreach ($days['days'] as $came)
                    <span @class(['aspect-square rounded-[3px]', 'bg-brand' => $came, 'bg-surface-sunken' => ! $came])></span>
                @endforeach
            </div>
            <div aria-hidden="true" class="flex justify-between text-[12px] text-ink-muted">
                <span>{{ str_replace(' ', "\u{00A0}", $days['first']->settings(['locale' => $locale])->isoFormat('D MMM')) }}</span>
                <span>{{ $m('today') }}</span>
            </div>
        </section>
    @endif
</div>
