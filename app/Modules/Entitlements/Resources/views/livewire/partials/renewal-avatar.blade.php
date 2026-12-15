{{-- La photo du client sur Relances, sinon ses initiales (foncées : à relancer ; claires : traité). --}}
@if ($row['photo'])
    <img src="{{ $row['photo'] }}" alt="" loading="lazy" class="size-11 shrink-0 rounded-full object-cover">
@else
    <span @class(['flex size-11 shrink-0 items-center justify-center rounded-full text-[15px] font-extrabold', 'bg-surface-sunken text-ink-muted' => $muted, 'bg-chrome text-on-chrome' => ! $muted]) aria-hidden="true">{{ $row['initials'] }}</span>
@endif
