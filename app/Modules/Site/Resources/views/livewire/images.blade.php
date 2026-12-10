<x-ui.card :title="__('site::site.images.title')">
    <p class="-mt-2 mb-5 text-sm text-ink-muted">{{ __('site::site.images.intro', ['min' => $min]) }}</p>
    <ul class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($places as $item)
            @php([$rw, $rh] = $item['slot']->ratio())
            <li class="grid content-start gap-2" wire:key="img-{{ $item['field'] }}">
                <div class="relative aspect-[3/2] overflow-hidden rounded-sm border border-line bg-surface-sunken">
                    @if ($item['image'])
                        <img src="{{ $item['image']->smallest() }}" alt="" class="absolute inset-0 h-full w-full bg-ink object-contain" loading="lazy">
                    @else
                        <span class="absolute inset-0 grid place-items-center text-sm text-ink-muted">{{ __('site::site.images.empty') }}</span>
                    @endif
                    <div wire:loading.flex wire:target="files.{{ $item['field'] }}" class="absolute inset-0 items-center justify-center bg-ground/70 text-sm font-semibold">{{ __('site::site.images.uploading') }}</div>
                </div>
                <div>
                    <p class="font-semibold">{{ __('site::site.images.slots.'.$item['slot']->value, ['club' => $item['club']]) }}</p>
                    <p class="text-sm text-ink-muted">{{ __('site::site.images.hints.'.$item['slot']->value) }} · {{ $item['slot'] === \App\Modules\Site\Enums\ImageSlot::Share ? '1,91:1' : $rw.':'.$rh }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <label class="inline-flex h-9 w-fit cursor-pointer items-center rounded-sm border border-line-control bg-surface px-3 text-sm font-semibold hover:bg-surface-sunken">
                        <input type="file" wire:model="files.{{ $item['field'] }}" accept="image/png,image/jpeg,image/webp" class="sr-only">
                        {{ $item['image'] ? __('site::site.images.replace') : __('site::site.images.add') }}
                    </label>
                    @if ($item['image'])
                        <button type="button" wire:click="remove('{{ $item['field'] }}')" wire:confirm="{{ __('site::site.images.remove_confirm') }}" class="text-sm font-medium text-danger hover:underline">{{ __('site::site.images.remove') }}</button>
                    @endif
                    @if ($savedSlot === $item['field'])
                        <span class="text-sm text-success" role="status">{{ __('site::site.images.saved') }}</span>
                    @endif
                </div>
                @error('files.'.$item['field']) <p class="text-sm text-danger">{{ $message }}</p> @enderror
            </li>
        @endforeach
    </ul>
</x-ui.card>
