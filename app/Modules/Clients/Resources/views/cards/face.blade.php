{{--
    Une face de carte de membre au format carte bancaire (85,6 × 54 mm), cotes en millimètres :
    la même vue sert à l'impression (carte PVC ou planche A4), à l'aperçu et à la fiche.
    Variables : $card (MemberCardView), $brand, $side ('front' ou 'back'), $photo (bool),
    $live (bool : la photo suit l'interrupteur Alpine « photo » de la page des cartes).
--}}
@php
    $c = fn (string $key, array $replace = []): string => __('clients::clients.cards.'.$key, $replace);
    $live ??= false;
    $showPhoto = $photo && $card->hasPhoto();
    $x = min(0.5, 77.6 / max(1, $card->barcodeModules));
@endphp
<div class="relative h-[54mm] w-[85.6mm] shrink-0 overflow-hidden bg-[#fff] font-sans text-[#1d1d1b] [print-color-adjust:exact] [-webkit-print-color-adjust:exact]">
    @if ($side === 'front')
        <div class="absolute inset-x-0 top-0 h-[12mm] overflow-hidden" style="background: {{ $card->band }}; color: {{ $card->bandInk }}">
            <span aria-hidden="true" class="absolute -top-[4mm] right-[27mm] h-[20mm] w-[4.8mm] -skew-x-12 opacity-90" style="background: {{ $card->stripe }}"></span>
            <div class="absolute top-[2.6mm] left-[4mm] flex h-[6.8mm] max-w-[34mm] items-center">
                @if ($brand->logoUrl)
                    <img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" class="h-full max-w-full object-contain object-left">
                @else
                    <span class="truncate text-[4.2mm] leading-none font-black italic ng-condensed">{{ $brand->name }}</span>
                @endif
            </div>
            <span class="absolute top-[4.4mm] right-[4mm] text-[2.3mm] leading-none font-extrabold tracking-[0.1em] uppercase">{{ $card->convention === null ? $c('kind_member') : $c('kind_convention') }}</span>
        </div>

        @if ($card->hasPhoto() && ($showPhoto || $live))
            <img src="{{ $card->photoUrl }}" alt="" @if ($live) x-show="photo" @endif
                 class="absolute top-[15mm] left-[4mm] size-[21.6mm] rounded-[1.2mm] bg-[#eeece7] object-cover">
        @endif
        <div class="absolute top-[15.4mm] right-[4mm] {{ $showPhoto ? 'left-[29.6mm]' : 'left-[4mm]' }}"
             @if ($live && $card->hasPhoto()) x-bind:style="{ left: photo ? '29.6mm' : '4mm' }" @endif>
            <p class="line-clamp-2 text-[4.4mm] leading-[1.05] font-extrabold break-words ng-condensed">{{ $card->name }}</p>
            <p class="mt-[0.8mm] text-[3.1mm] leading-none font-bold tracking-[0.06em]">{{ $card->code }}</p>
            <p class="mt-[0.9mm] text-[2.1mm] leading-tight text-[#5d5a53]">{{ $c('since', ['date' => $card->since]) }}</p>
            @if ($card->convention !== null)
                <p class="mt-[1.6mm] inline-block max-w-full truncate rounded-[0.9mm] px-[2.2mm] py-[0.9mm] text-[1.9mm] leading-none font-extrabold tracking-[0.06em] uppercase" style="background: {{ $card->band }}; color: {{ $card->bandInk }}">{{ $card->convention }}</p>
            @endif
        </div>

        <svg viewBox="0 0 {{ $card->barcodeModules }} 1" preserveAspectRatio="none" shape-rendering="crispEdges" role="img" aria-label="{{ $c('barcode', ['code' => $card->code]) }}"
             class="absolute bottom-[3mm] left-1/2 h-[9mm] -translate-x-1/2" style="width: {{ round($card->barcodeModules * $x, 2) }}mm">
            <path d="{{ $card->barcodePath }}" fill="#000"></path>
        </svg>
    @else
        <div class="absolute inset-x-0 top-0 h-[3mm]" style="background: {{ $card->band }}"></div>
        <div class="absolute top-[8.5mm] left-[5mm] size-[30mm] bg-[#fff] [&>svg]:size-full" role="img" aria-label="{{ $c('qr') }}"
             @if ($card->phoneUrl !== null) data-ng-qr="{{ $card->phoneUrl }}" @endif></div>
        <div class="absolute top-[9.5mm] right-[5mm] left-[39mm]">
            <p class="text-[3.4mm] leading-tight font-extrabold">{{ $c('back_title') }}</p>
            <p class="mt-[1.2mm] text-[2.4mm] leading-[1.35] text-[#5d5a53]">{{ $c('back_body') }}</p>
            <p class="mt-[1.8mm] text-[2.2mm] leading-[1.35] text-[#5d5a53]">{{ $c('back_found') }}</p>
        </div>
        <div class="absolute right-[5mm] bottom-[4mm] left-[5mm] flex items-end justify-between gap-[3mm] border-t-[0.25mm] border-[#d6d2c9] pt-[1.6mm] text-[2.4mm] leading-none">
            <span class="truncate font-extrabold">{{ $brand->name }}</span>
            @if ($brand->contactPhone !== '')
                <span class="shrink-0 font-semibold">{{ $brand->contactPhone }}</span>
            @endif
        </div>
    @endif
</div>
