@props(['title' => null])
<section {{ $attributes->class('rounded-md border border-line bg-surface p-4 sm:p-6') }}>
    @if ($title)
        <h2 class="mb-4 text-xl font-[650] leading-tight">{{ $title }}</h2>
    @endif
    {{ $slot }}
</section>
