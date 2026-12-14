@php
    $r = fn (string $key, array $replace = []): string => __('clients::clients.register.'.$key, $replace);
    $field = 'h-12 w-full rounded-sm border border-line-control bg-surface px-3.5 text-[17px] font-medium text-ink placeholder:text-ink-muted aria-invalid:border-danger';
    $primary = $canSell ? 'createAndSell' : 'create';
@endphp
<div class="grid gap-5" x-data="ngPhoto({ model: 'photo', initial: @js($prePhotoUrl), who: () => [$wire.firstName, $wire.lastName] })"
     x-on:ng-photo-preset.window="preview = $event.detail.url">
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
        <div>
            <a href="{{ route('clients.index') }}" wire:navigate class="text-[13px] font-semibold text-brand-ink hover:underline">{{ __('clients::clients.list.title') }}</a>
            <h1 class="text-[34px] font-extrabold leading-none tracking-tight ng-condensed">{{ $r('title') }}</h1>
        </div>
        <p class="text-sm text-ink-muted">{{ $r('required_hint') }}</p>
    </header>

    @error('pre')<p role="alert" class="rounded-sm bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger">{{ $message }}</p>@enderror

    @if ($pre)
        <section role="status" aria-label="{{ $r('pre.resumed_label') }}" class="flex flex-wrap items-center gap-3.5 rounded-md border border-brand bg-brand-soft px-4 py-3.5">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand text-on-brand" aria-hidden="true"><x-ui.icon name="qr-code" :size="20" /></span>
            <div class="min-w-0 flex-[1_1_260px]">
                <p class="font-extrabold">{{ $r('pre.resumed', ['name' => $pre->fullName()]) }}</p>
                <p class="text-[13px] text-ink-muted">{{ $r('pre.resumed_meta', ['code' => \App\Modules\Clients\Models\PreRegistration::QR_PREFIX.$pre->code, 'since' => $preSince]) }}</p>
            </div>
            <x-ui.button variant="ghost" wire:click="forgetPre"><x-ui.icon name="x" :size="18" />{{ $r('pre.forget') }}</x-ui.button>
        </section>
    @elseif ($waiting !== [])
        <section aria-labelledby="r-waiting-title" class="grid gap-2.5 rounded-md border border-line bg-surface px-4 py-3.5">
            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <h2 id="r-waiting-title" class="text-[15px] font-extrabold">{{ trans_choice('clients::clients.register.pre.waiting', $waitingCount, ['count' => $waitingCount]) }}</h2>
                <p class="text-[13px] text-ink-muted">{{ $r('pre.waiting_hint') }}</p>
            </div>
            <ul class="flex flex-wrap gap-2">
                @foreach ($waiting as $w)
                    <li wire:key="pre-{{ $w['code'] }}">
                        <button type="button" wire:click="resume('{{ $w['code'] }}')" wire:loading.attr="disabled" wire:target="resume('{{ $w['code'] }}')"
                                class="ng-press flex min-h-14 items-center gap-3 rounded-sm border border-line-control bg-surface py-2 pl-2 pr-3.5 text-left hover:border-brand hover:bg-brand-soft">
                            @if ($w['photoUrl'])
                                <img src="{{ $w['photoUrl'] }}" alt="" class="size-10 shrink-0 rounded-full object-cover">
                            @else
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-soft text-sm font-black text-brand-ink" aria-hidden="true">{{ \App\Support\Ui\Initials::of($w['name']) }}</span>
                            @endif
                            <span class="grid">
                                <span class="font-bold leading-tight">{{ $w['name'] }}</span>
                                <span class="text-[13px] text-ink-muted">{{ $w['since'] }}</span>
                            </span>
                        </button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <form wire:submit="{{ $primary }}" class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(320px,380px)]">
        <section aria-label="{{ $r('identity') }}" class="grid gap-4 rounded-md border border-line bg-surface p-5 sm:p-6">
            <div class="grid gap-3.5 sm:grid-cols-2">
                <div class="grid gap-1.5">
                    <label for="r-first" class="text-[13px] font-bold">{{ __('clients::clients.fields.first_name') }}</label>
                    <input id="r-first" wire:model.blur="firstName" autocomplete="off" autocapitalize="words" required maxlength="80" autofocus
                           @error('firstName') aria-invalid="true" aria-describedby="r-first-error" @enderror class="{{ $field }}">
                    @error('firstName')<p id="r-first-error" class="text-sm text-danger">{{ $message }}</p>@enderror
                </div>
                <div class="grid gap-1.5">
                    <label for="r-last" class="text-[13px] font-bold">{{ __('clients::clients.fields.last_name') }}</label>
                    <input id="r-last" wire:model.blur="lastName" autocomplete="off" autocapitalize="words" required maxlength="80"
                           @error('lastName') aria-invalid="true" aria-describedby="r-last-error" @enderror class="{{ $field }}">
                    @error('lastName')<p id="r-last-error" class="text-sm text-danger">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid gap-1.5">
                <label for="r-phone" class="text-[13px] font-bold">{{ __('clients::clients.fields.phone') }}</label>
                <div class="flex h-12 overflow-hidden rounded-sm border-2 border-line-control bg-surface focus-within:border-brand @error('phone') border-danger @enderror">
                    @if ($prefix !== '')
                        <span class="flex items-center border-r border-line bg-ground px-3 text-[15px] font-semibold text-ink-muted">{{ $prefix }}</span>
                    @endif
                    <input id="r-phone" type="tel" inputmode="tel" wire:model.live.debounce.350ms="phone" autocomplete="off" maxlength="32" data-scan-field
                           @error('phone') aria-invalid="true" @enderror aria-describedby="r-phone-hint"
                           class="min-w-0 flex-1 bg-transparent px-3.5 text-[17px] font-medium text-ink focus:outline-none">
                </div>
                <p id="r-phone-hint" class="text-sm text-ink-muted" aria-live="polite">{{ $phoneShown !== null ? $r('phone_saved_as', ['phone' => $phoneShown]) : '' }}</p>
                @error('phone')<p class="text-sm font-semibold text-danger">{{ $message }}</p>@enderror
            </div>

            @if ($phoneMatch)
                <div role="status" class="flex flex-wrap items-center gap-3.5 rounded-sm border border-brand bg-brand-soft p-3.5">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand text-on-brand" aria-hidden="true"><x-ui.icon name="smartphone" :size="20" /></span>
                    <p class="min-w-0 flex-[1_1_220px]"><span class="font-extrabold">{{ $r('pre.phone_match', ['name' => $phoneMatch['name']]) }}</span>
                        <span class="block text-[13px] text-ink-muted">{{ $r('pre.phone_match_meta', ['since' => $phoneMatch['since']]) }}</span></p>
                    <x-ui.button variant="dark" wire:click="resume('{{ $phoneMatch['code'] }}')">{{ $r('pre.resume') }}</x-ui.button>
                </div>
            @endif

            @foreach ($lookalikes as $d)
                <div wire:key="dup-{{ $d['id'] }}" role="status" class="flex flex-wrap items-center gap-3.5 rounded-sm border border-[#f3c27a] bg-warning-soft p-3.5">
                    @if ($d['photoUrl'])
                        <img src="{{ $d['photoUrl'] }}" alt="" class="size-14 shrink-0 rounded-sm object-cover">
                    @else
                        <span class="flex size-14 shrink-0 items-center justify-center rounded-sm bg-brand-soft text-xl font-black text-brand-ink ng-condensed" aria-hidden="true">{{ \App\Support\Ui\Initials::of($d['name']) }}</span>
                    @endif
                    <div class="min-w-0 flex-[1_1_220px]">
                        <p class="font-extrabold">{{ $r('dup.'.$d['reason'], ['name' => $d['name']]) }}</p>
                        <p class="mt-0.5 text-[13px] text-ink-muted">{{ $r('dup_meta', ['code' => $d['code'], 'since' => $d['since']]) }}{{ $d['phone'] !== '' ? ' · '.$d['phone'] : '' }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button variant="dark" :href="route('clients.show', $d['publicId'])" wire:navigate>{{ $r('open') }}</x-ui.button>
                        <x-ui.button variant="secondary" wire:click="notThem({{ $d['id'] }})">{{ $r('not_them') }}</x-ui.button>
                    </div>
                </div>
            @endforeach

            @php
                $later = ['email' => 'mail', 'birth' => 'cake', 'emergency' => 'heart-pulse', 'referrer' => 'users', 'source' => 'megaphone'];
                if ($conventions->isNotEmpty()) { $later['convention'] = 'shield'; }
                if ($tags->isNotEmpty()) { $later['tags'] = 'tag'; }
            @endphp
            <div x-data="{ more: { email: @js($email !== ''), birth: @js($birthDate !== ''), emergency: @js($emergencyName !== '' || $emergencyPhone !== ''), referrer: @js($referrerId !== null), source: @js($source !== ''), convention: @js($conventionId !== ''), tags: @js($tagIds !== []) } }" class="grid gap-3.5">
                <div>
                    <p class="mb-2 text-[13px] font-bold">{{ $r('later') }}</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($later as $key => $icon)
                            <button type="button" x-show="!more.{{ $key }}" x-on:click="more.{{ $key }} = true; $nextTick(() => $refs.{{ $key }}?.focus())"
                                    class="ng-press inline-flex h-10 items-center gap-1.5 rounded-full border border-dashed border-line-control bg-surface px-3.5 text-sm font-semibold hover:bg-surface-sunken">
                                <x-ui.icon name="plus" :size="16" />{{ $r('more.'.$key) }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="grid gap-3.5 sm:grid-cols-2">
                    <div x-show="more.email" x-cloak class="grid gap-1.5">
                        <label for="r-email" class="text-[13px] font-bold">{{ __('clients::clients.fields.email') }}</label>
                        <input id="r-email" x-ref="email" type="email" wire:model.blur="email" autocomplete="off" maxlength="190" class="{{ $field }}" @error('email') aria-invalid="true" @enderror>
                        @error('email')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                    </div>
                    <div x-show="more.birth" x-cloak class="grid gap-1.5">
                        <label for="r-birth" class="text-[13px] font-bold">{{ __('clients::clients.fields.birth_date') }}</label>
                        <input id="r-birth" x-ref="birth" type="date" wire:model.blur="birthDate" max="{{ now()->subDay()->toDateString() }}" class="{{ $field }}" @error('birthDate') aria-invalid="true" @enderror>
                        @error('birthDate')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                    </div>
                    <div x-show="more.emergency" x-cloak class="grid gap-1.5">
                        <label for="r-em-name" class="text-[13px] font-bold">{{ __('clients::clients.fields.emergency_name') }}</label>
                        <input id="r-em-name" x-ref="emergency" wire:model.blur="emergencyName" autocomplete="off" maxlength="120" class="{{ $field }}">
                    </div>
                    <div x-show="more.emergency" x-cloak class="grid gap-1.5">
                        <label for="r-em-phone" class="text-[13px] font-bold">{{ __('clients::clients.fields.emergency_phone') }}</label>
                        <input id="r-em-phone" type="tel" inputmode="tel" wire:model.blur="emergencyPhone" autocomplete="off" maxlength="32" class="{{ $field }}">
                    </div>
                    <div x-show="more.referrer" x-cloak class="relative grid gap-1.5 sm:col-span-2">
                        <label for="r-referrer" class="text-[13px] font-bold">{{ __('clients::clients.fields.referrer') }}</label>
                        @if ($referrer)
                            <div class="flex h-12 items-center gap-3 rounded-sm border border-line bg-ground px-3">
                                <x-ui.icon name="users" :size="18" class="text-ink-muted" />
                                <span class="min-w-0 flex-1 truncate font-semibold">{{ $referrer->fullName() }} <span class="font-normal text-ink-muted">· {{ $referrer->code }}</span></span>
                                <button type="button" wire:click="clearReferrer" class="text-sm font-semibold text-brand-ink hover:underline">{{ $r('referrer_remove') }}</button>
                            </div>
                        @else
                            <input id="r-referrer" x-ref="referrer" type="search" wire:model.live.debounce.300ms="referrerSearch" placeholder="{{ $r('referrer_search') }}" autocomplete="off" class="{{ $field }}">
                            @if (mb_strlen(trim($referrerSearch)) >= 2)
                                <ul class="divide-y divide-line overflow-hidden rounded-sm border border-line bg-surface shadow-float">
                                    @forelse ($referrerResults as $c)
                                        <li wire:key="ref-{{ $c['id'] }}">
                                            <button type="button" wire:click="pickReferrer({{ $c['id'] }})" class="flex min-h-12 w-full items-center gap-3 px-3 text-left hover:bg-surface-sunken">
                                                @if ($c['photoUrl'])
                                                    <img src="{{ $c['photoUrl'] }}" alt="" class="size-8 rounded-full object-cover">
                                                @else
                                                    <span class="flex size-8 items-center justify-center rounded-full bg-brand-soft text-xs font-black text-brand-ink" aria-hidden="true">{{ \App\Support\Ui\Initials::of($c['name']) }}</span>
                                                @endif
                                                <span class="font-semibold">{{ $c['name'] }}</span><span class="text-sm text-ink-muted">{{ $c['code'] }}</span>
                                            </button>
                                        </li>
                                    @empty
                                        <li class="px-3 py-3 text-sm text-ink-muted">{{ $r('referrer_none') }}</li>
                                    @endforelse
                                </ul>
                            @endif
                        @endif
                    </div>
                    <div x-show="more.source" x-cloak class="grid gap-1.5 sm:col-span-2">
                        <label for="r-source" class="text-[13px] font-bold">{{ __('clients::clients.fields.source') }}</label>
                        <select id="r-source" x-ref="source" wire:model="source" class="{{ $field }}">
                            <option value="">—</option>
                            @foreach ($sources as $s)
                                <option value="{{ $s->value }}">{{ __('clients::clients.sources.'.$s->value) }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($conventions->isNotEmpty())
                        <div x-show="more.convention" x-cloak class="grid gap-2 sm:col-span-2">
                            <p id="r-conv-label" class="text-[13px] font-bold">{{ __('clients::clients.groups.convention') }}</p>
                            <div role="radiogroup" aria-labelledby="r-conv-label" class="flex flex-wrap gap-2">
                                <button type="button" role="radio" x-ref="convention" aria-checked="{{ $conventionId === '' ? 'true' : 'false' }}" wire:click="$set('conventionId', '')"
                                        class="ng-press inline-flex h-10 items-center rounded-full border px-3.5 text-[15px] font-semibold {{ $conventionId === '' ? 'border-ink bg-ink text-ink-inverse' : 'border-line-control bg-surface hover:bg-surface-sunken' }}">{{ __('clients::clients.groups.none') }}</button>
                                @foreach ($conventions as $c)
                                    @php($on = $conventionId === $c->public_id)
                                    <button type="button" role="radio" aria-checked="{{ $on ? 'true' : 'false' }}" wire:key="r-conv-{{ $c->public_id }}" wire:click="$set('conventionId', '{{ $c->public_id }}')"
                                            class="ng-press inline-flex h-10 items-center gap-2 rounded-full border px-3.5 text-[15px] font-semibold {{ $on ? 'border-ink bg-ink text-ink-inverse' : 'border-line-control bg-surface hover:bg-surface-sunken' }}">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="{{ $on ? $c->color : 'none' }}" stroke="{{ $c->color }}" stroke-width="2" stroke-linejoin="round" aria-hidden="true" class="shrink-0">{!! \App\Support\Ui\Icons::paths('shield') !!}</svg>{{ $c->name->in() }}
                                    </button>
                                @endforeach
                            </div>
                            @if ($chosenConvention?->asks_reference)
                                <div class="grid max-w-sm gap-1.5">
                                    <label for="r-conv-ref" class="text-[13px] font-bold">{{ __('clients::clients.groups.reference') }}</label>
                                    <input id="r-conv-ref" wire:model.blur="conventionRef" maxlength="40" autocomplete="off" class="{{ $field }}" @error('conventionRef') aria-invalid="true" @enderror>
                                    @error('conventionRef')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                                </div>
                            @endif
                        </div>
                    @endif
                    @if ($tags->isNotEmpty())
                        <div x-show="more.tags" x-cloak class="grid gap-2 sm:col-span-2">
                            <p class="text-[13px] font-bold">{{ __('clients::clients.groups.tags') }}</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($tags as $t)
                                    @php($on = in_array($t->id, $tagIds, true))
                                    <button type="button" aria-pressed="{{ $on ? 'true' : 'false' }}" wire:key="r-tag-{{ $t->public_id }}" wire:click="toggleTag({{ $t->id }})" @if ($loop->first) x-ref="tags" @endif
                                            class="ng-press inline-flex h-10 items-center gap-1.5 rounded-full border px-3.5 text-[15px] font-semibold {{ $on ? 'border-ink bg-ink text-ink-inverse' : 'border-dashed border-line-control bg-surface hover:bg-surface-sunken' }}">
                                        <x-ui.icon :name="$on ? 'check' : 'plus'" :size="16" :stroke="2" />{{ $t->name->in() }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </section>

        <section aria-labelledby="r-photo-title" class="grid gap-3 rounded-md border border-line bg-surface p-5">
            <div class="flex items-baseline gap-2">
                <h2 id="r-photo-title" class="text-[17px] font-extrabold">{{ $r('photo') }}</h2>
                <span class="text-[13px] text-ink-muted" x-text="preview ? @js($r('photo_ready')) : @js($r('photo_sub'))"></span>
            </div>
            <div x-show="!preview" class="relative aspect-[4/3] overflow-hidden rounded-sm bg-[#2b2a27]">
                <svg viewBox="0 0 400 300" aria-hidden="true" class="absolute inset-0 size-full"><circle cx="200" cy="128" r="54" fill="#4a463f"/><path d="M90 300c10-70 56-100 110-100s100 30 110 100z" fill="#4a463f"/><ellipse cx="200" cy="140" rx="86" ry="112" fill="none" stroke="#f4f2ec" stroke-width="3" stroke-dasharray="10 8"/></svg>
                <p class="absolute inset-x-0 bottom-2.5 text-center text-[13px] font-semibold text-ink-inverse">{{ $r('photo_guide') }}</p>
            </div>
            <div x-show="preview" x-cloak class="relative mx-auto">
                <img :src="preview" alt="{{ $r('photo_alt') }}" class="size-56 rounded-md object-cover shadow-float">
                <span class="absolute -bottom-2.5 -right-2.5 flex size-10 items-center justify-center rounded-full border-4 border-surface bg-success text-ink-inverse"><x-ui.icon name="check" :size="20" :stroke="2.5" /></span>
            </div>
            @if ($pre && $usePrePhoto && ! $photo)
                <p x-show="preview" class="text-center text-[13px] font-semibold text-ink-muted">{{ $r('pre.selfie') }}</p>
            @endif
            <button type="button" x-show="!preview" x-on:click="open('webcam')" class="ng-press flex h-[52px] items-center justify-center gap-2 rounded-sm bg-brand text-base font-extrabold text-on-brand hover:bg-brand-strong">
                <x-ui.icon name="camera" />{{ $r('take') }}
            </button>
            <div class="grid grid-cols-2 gap-2">
                <x-ui.button variant="secondary" class="col-span-2" x-show="!preview" x-on:click="open('file')"><x-ui.icon name="upload" :size="18" />{{ $r('import') }}</x-ui.button>
                <x-ui.button variant="secondary" x-show="preview" x-cloak x-on:click="open('webcam')"><x-ui.icon name="camera" :size="18" />{{ $r('change') }}</x-ui.button>
                <x-ui.button variant="ghost" x-show="preview" x-cloak x-on:click="clear(); $wire.forgetPhoto()"><x-ui.icon name="trash-2" :size="18" />{{ $r('remove') }}</x-ui.button>
            </div>
            @error('photo')<p class="text-sm font-semibold text-danger">{{ $message }}</p>@enderror
        </section>

        <div class="sticky bottom-0 z-10 flex flex-wrap items-center gap-3 rounded-md border border-line bg-surface/95 px-5 py-4 shadow-float backdrop-blur lg:col-span-2">
            <p class="min-w-0 flex-[1_1_280px] text-sm text-ink-muted">
                {{ $codePrefix !== '' ? $r('code_hint_prefix', ['prefix' => $codePrefix]) : $r('code_hint') }}
                <span x-show="!preview">{{ $r('no_photo_hint') }}</span>
            </p>
            @if ($canSell)
                <x-ui.button variant="secondary" wire:click="create" wire:loading.attr="disabled" ::disabled="busy" class="h-[52px]">{{ $r('create') }}</x-ui.button>
                <x-ui.button type="submit" wire:loading.attr="disabled" ::disabled="busy" class="h-[52px] px-6 text-base">
                    <x-ui.icon name="loader-circle" :size="18" class="animate-spin" wire:loading wire:target="createAndSell" />{{ $r('create_sell') }}
                </x-ui.button>
            @else
                <x-ui.button type="submit" wire:loading.attr="disabled" ::disabled="busy" class="h-[52px] px-6 text-base">
                    <x-ui.icon name="loader-circle" :size="18" class="animate-spin" wire:loading wire:target="create" />{{ $r('create_alone') }}
                </x-ui.button>
            @endif
        </div>
    </form>

    @include('clients::partials.photo-dialog', ['title' => __('clients::clients.photo.title_new')])
</div>
