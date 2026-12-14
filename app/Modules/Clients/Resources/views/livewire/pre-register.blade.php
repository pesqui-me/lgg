{{-- Pré-inscription sur le téléphone du client (affiche à QR code du club). --}}
@php
    $p = fn (string $key, array $replace = []): string => __('clients::clients.pre.'.$key, $replace);
    $field = 'h-12 w-full rounded-sm border border-line-control bg-surface px-3.5 text-[17px] font-medium text-ink placeholder:text-ink-muted aria-invalid:border-danger';
@endphp
<div class="grid gap-5">
    @if ($step === 'form' || ! $pre)
        <header class="grid gap-1.5 text-center">
            <p class="text-[13px] font-bold uppercase tracking-wider text-brand-ink">{{ $branchName }}</p>
            <h1 class="text-[32px] font-extrabold leading-tight tracking-tight ng-condensed">{{ $p('title') }}</h1>
            <p class="text-[15px] text-ink-muted">{{ $p('intro') }}</p>
        </header>

        <form wire:submit="submit" class="grid gap-4 rounded-md border border-line bg-surface p-5 shadow-sm">
            <div class="grid grid-cols-2 gap-3">
                <div class="grid gap-1.5">
                    <label for="p-first" class="text-[13px] font-bold">{{ __('clients::clients.fields.first_name') }}</label>
                    <input id="p-first" wire:model="firstName" autocomplete="given-name" autocapitalize="words" required maxlength="80"
                           @error('firstName') aria-invalid="true" aria-describedby="p-first-error" @enderror class="{{ $field }}">
                    @error('firstName')<p id="p-first-error" class="text-sm text-danger">{{ $message }}</p>@enderror
                </div>
                <div class="grid gap-1.5">
                    <label for="p-last" class="text-[13px] font-bold">{{ __('clients::clients.fields.last_name') }}</label>
                    <input id="p-last" wire:model="lastName" autocomplete="family-name" autocapitalize="words" required maxlength="80"
                           @error('lastName') aria-invalid="true" aria-describedby="p-last-error" @enderror class="{{ $field }}">
                    @error('lastName')<p id="p-last-error" class="text-sm text-danger">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid gap-1.5">
                <label for="p-phone" class="text-[13px] font-bold">{{ $p('phone') }}</label>
                <div class="flex h-12 overflow-hidden rounded-sm border border-line-control bg-surface focus-within:outline-2 focus-within:outline-focus @error('phone') border-danger @enderror">
                    @if ($prefix !== '')
                        <span class="flex items-center border-r border-line bg-ground px-3 text-[15px] font-semibold text-ink-muted">{{ $prefix }}</span>
                    @endif
                    <input id="p-phone" type="tel" inputmode="tel" wire:model="phone" autocomplete="tel-national" required maxlength="32"
                           @error('phone') aria-invalid="true" aria-describedby="p-phone-error" @enderror
                           class="min-w-0 flex-1 bg-transparent px-3.5 text-[17px] font-medium text-ink focus:outline-none">
                </div>
                @error('phone')<p id="p-phone-error" class="text-sm text-danger">{{ $message }}</p>@enderror
            </div>

            <div class="grid gap-1.5">
                <label for="p-birth" class="text-[13px] font-bold">{{ __('clients::clients.fields.birth_date') }} <span class="font-normal text-ink-muted">{{ $p('optional') }}</span></label>
                <input id="p-birth" type="date" wire:model="birthDate" autocomplete="bday" max="{{ now()->subDay()->toDateString() }}"
                       @error('birthDate') aria-invalid="true" @enderror class="{{ $field }}">
                @error('birthDate')<p class="text-sm text-danger">{{ $message }}</p>@enderror
            </div>

            {{-- Pot de miel : invisible pour les personnes, rempli par les robots. --}}
            <div aria-hidden="true" class="absolute -left-[9999px] h-px w-px overflow-hidden">
                <label for="p-website">Website</label>
                <input id="p-website" wire:model="website" tabindex="-1" autocomplete="off">
            </div>

            <div class="grid gap-2 rounded-sm bg-ground p-3.5 text-sm">
                <p>{{ $p('consent') }}</p>
                <details class="group">
                    <summary class="cursor-pointer font-semibold text-brand-ink underline underline-offset-2">{{ $p('privacy_link') }}</summary>
                    <p class="mt-2 text-ink-muted">{{ $p('privacy_body') }}</p>
                </details>
            </div>

            <label class="flex items-start gap-3 text-[15px]">
                <input type="checkbox" wire:model="whatsappOffers" class="mt-0.5 size-5 shrink-0 accent-[var(--ng-brand)]">
                <span>{{ $p('whatsapp_offers') }}</span>
            </label>

            <button type="submit" wire:loading.attr="disabled" class="ng-press flex h-14 items-center justify-center gap-2 rounded-sm bg-brand text-[17px] font-extrabold text-on-brand hover:bg-brand-strong disabled:opacity-70">
                <span wire:loading.remove wire:target="submit">{{ $p('continue') }}</span>
                <span wire:loading wire:target="submit" class="inline-flex items-center gap-2"><x-ui.icon name="loader-circle" :size="20" class="animate-spin" />{{ $p('saving') }}</span>
            </button>
        </form>
    @elseif ($step === 'photo')
        <section x-data="ngSelfie()" class="grid gap-5">
            <header class="grid gap-1.5 text-center">
                <h1 class="text-[32px] font-extrabold leading-tight tracking-tight ng-condensed">{{ $p('photo_title') }}</h1>
                <p class="text-[15px] text-ink-muted">{{ $p('photo_intro') }}</p>
            </header>

            <div class="mx-auto grid justify-items-center gap-3">
                <div class="relative size-56 overflow-hidden rounded-full border-4 bg-[#2a2a28]" :class="verdict && verdict !== 'good' ? 'border-warning' : verdict ? 'border-success' : 'border-line'">
                    <template x-if="preview"><img :src="preview" alt="" class="size-full object-cover"></template>
                    <template x-if="!preview">
                        <svg viewBox="0 0 200 200" aria-hidden="true" class="size-full"><circle cx="100" cy="84" r="38" fill="#4a4a46"/><ellipse cx="100" cy="190" rx="70" ry="56" fill="#4a4a46"/></svg>
                    </template>
                </div>
                <p x-show="!preview" class="text-sm font-semibold text-ink-muted">{{ $p('photo_hint') }}</p>
                <div x-show="verdict" x-cloak class="w-full max-w-xs rounded-sm p-3 text-center text-sm" :class="verdict === 'good' ? 'bg-success-soft text-success' : 'bg-warning-soft text-warning'">
                    <p class="font-extrabold" x-text="{ good: @js($p('verdict.good')), dark: @js($p('verdict.dark')), bright: @js($p('verdict.bright')), blurry: @js($p('verdict.blurry')) }[verdict]"></p>
                </div>
            </div>

            <p x-show="failed" x-cloak role="alert" class="rounded-sm bg-danger-soft px-3.5 py-3 text-sm font-semibold text-danger"
               x-text="{ small: @js($p('failed_small')), unreadable: @js($p('failed_unreadable')), upload: @js($p('failed_upload')) }[failed] ?? ''"></p>
            @error('photo')<p role="alert" class="rounded-sm bg-danger-soft px-3.5 py-3 text-sm font-semibold text-danger">{{ $message }}</p>@enderror

            <div class="grid gap-2.5">
                <label x-show="!preview" class="ng-press flex h-14 cursor-pointer items-center justify-center gap-2.5 rounded-sm bg-brand text-[17px] font-extrabold text-on-brand hover:bg-brand-strong focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-focus">
                    <x-ui.icon name="camera" :size="22" />{{ $p('take_selfie') }}
                    <input type="file" accept="image/*" capture="user" class="sr-only" x-on:change="pick($event)">
                </label>
                <button type="button" x-show="preview" x-cloak x-on:click="send()" :disabled="busy"
                        class="ng-press relative h-14 overflow-hidden rounded-sm bg-brand text-[17px] font-extrabold text-on-brand hover:bg-brand-strong disabled:opacity-80">
                    <span class="absolute inset-y-0 left-0 bg-brand-strong transition-[width]" :style="`width: ${busy ? progress : 0}%`" aria-hidden="true"></span>
                    <span class="relative" x-text="busy ? @js($p('sending')) : @js($p('send_photo'))"></span>
                </button>
                <button type="button" x-show="preview" x-cloak x-on:click="retake()" :disabled="busy" class="ng-press h-12 rounded-sm border border-line-control bg-surface text-[16px] font-bold">{{ $p('retake') }}</button>
                <button type="button" wire:click="skipPhoto" class="h-11 text-[15px] font-semibold text-ink-muted underline underline-offset-2">{{ $p('later') }}</button>
            </div>
        </section>
    @else
        <section class="grid gap-5">
            <header class="grid justify-items-center gap-2 text-center">
                <span class="flex size-14 items-center justify-center rounded-full bg-success text-ink-inverse"><x-ui.icon name="check" :size="28" :stroke="2.5" /></span>
                <h1 class="text-[32px] font-extrabold leading-tight tracking-tight ng-condensed">{{ $p('done_title', ['name' => $pre->first_name]) }}</h1>
                <p class="text-[15px] text-ink-muted">{{ $p('done_intro') }}</p>
            </header>

            <article class="grid justify-items-center gap-3 rounded-md border border-line bg-surface p-5 text-center shadow-sm">
                <p class="text-[13px] font-bold uppercase tracking-wider text-brand-ink">{{ $p('card_label') }} · {{ $branchName }}</p>
                <p class="text-[22px] font-extrabold">{{ $pre->fullName() }}</p>
                <div wire:ignore x-data x-init="ngQrInto($el, @js($qrValue))" role="img" aria-label="{{ $p('qr_label') }}" class="size-48 [&>svg]:size-full"></div>
                <p class="font-mono text-[22px] font-bold tracking-[0.08em]">{{ $qrValue }}</p>
                <p class="text-sm text-ink-muted">{{ $p('valid_until', ['date' => $until]) }}</p>
            </article>

            <a href="https://wa.me/?text={{ rawurlencode($p('whatsapp_text', ['club' => $branchName, 'code' => $qrValue, 'date' => $until])) }}" target="_blank" rel="noopener"
               class="ng-press flex h-14 items-center justify-center gap-2.5 rounded-sm bg-success text-[17px] font-extrabold text-ink-inverse">
                <x-ui.icon name="message-circle" :size="22" />{{ $p('keep_whatsapp') }}
            </a>
            <p class="text-center text-sm text-ink-muted">{{ $p('phone_also') }}</p>
        </section>
    @endif
</div>
