@props(['label', 'name', 'type' => 'text', 'hint' => null])
@php($id = $attributes->get('id', 'f-'.$name))
<div class="grid gap-1.5">
    <label for="{{ $id }}" class="text-[13px] font-semibold tracking-wide text-ink">{{ $label }}</label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
        @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror
        {{ $attributes->except('id')->class('h-11 rounded-sm border border-line-control bg-surface px-3 text-base text-ink placeholder:text-ink-muted aria-invalid:border-danger') }}>
    @if ($hint)
        <p class="text-sm text-ink-muted">{{ $hint }}</p>
    @endif
    @error($name)
        <p id="{{ $id }}-error" class="text-sm text-danger">{{ $message }}</p>
    @enderror
</div>
