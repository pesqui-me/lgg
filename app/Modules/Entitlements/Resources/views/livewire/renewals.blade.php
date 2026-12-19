{{--
    Relances : quatre listes (finit bientôt, pauses, carnets presque finis, réponses notées), le
    message WhatsApp déjà écrit, « Sa réponse » en deux touches, et à côté le mois de la succursale.
--}}
@php
    $r = fn (string $key, array $replace = []): string => preg_replace('/(?<=\p{L})\.\./u', '.', __('entitlements::entitlements.renewals.'.$key, $replace)) ?? '';
    $btn = 'ng-press inline-flex min-h-11 items-center justify-center gap-2 rounded-sm px-3.5 py-1.5 text-sm font-semibold';
    $chip = 'ng-press inline-flex min-h-10 items-center rounded-full border border-line-control bg-surface px-3.5 text-[14px] font-semibold hover:border-ink';
    $tones = ['danger' => 'text-danger', 'warning' => 'text-warning', 'ink' => 'text-ink'];
@endphp
<div class="grid gap-5">
    <div class="grid gap-4">
        <div class="flex flex-wrap items-end justify-between gap-x-4 gap-y-3">
            <div class="min-w-0">
                <h1 class="text-[28px] font-bold leading-tight tracking-tight">{{ $r('title') }}</h1>
                <p class="mt-1 max-w-[70ch] text-ink-muted">{{ $r('intro') }}</p>
            </div>
            @if ($canReport)
                <a href="{{ route('entitlements.weekly') }}" wire:navigate class="ng-press inline-flex min-h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-3.5 text-sm font-semibold hover:bg-surface-sunken">
                    <x-ui.icon name="chart-column" :size="18" />{{ $r('weekly') }}
                </a>
            @endif
        </div>

        <div role="tablist" aria-label="{{ $r('lists') }}" class="flex gap-1 overflow-x-auto border-b border-line">
            @foreach ($tabs as $key => $t)
                <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="show('{{ $key }}')"
                        @class(['ng-press -mb-px inline-flex h-11 shrink-0 items-center gap-2 border-b-2 px-3.5 text-[15px] font-semibold', 'border-ink text-ink' => $tab === $key, 'border-transparent text-ink-muted hover:text-ink' => $tab !== $key])>
                    {{ $r('tabs.'.$key) }}
                    <span @class(['inline-flex h-[22px] min-w-[22px] items-center justify-center rounded-full px-1.5 text-xs font-extrabold ng-tabular', 'bg-brand text-on-brand' => $t['alert'] && $t['count'] > 0, 'bg-surface-sunken text-ink-muted' => ! ($t['alert'] && $t['count'] > 0)])>{{ $t['count'] }}</span>
                </button>
            @endforeach
        </div>
    </div>

    @if ($error !== '')
        <p role="alert" class="flex items-center gap-2 rounded-sm border border-danger/40 bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger">
            <x-ui.icon name="circle-alert" :size="18" class="shrink-0" />{{ $error }}
        </p>
    @endif

    <div class="grid grid-cols-1 items-start gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div id="panel-{{ $tab }}" role="tabpanel" aria-labelledby="tab-{{ $tab }}" class="grid min-w-0 gap-2.5" wire:loading.class="opacity-60" wire:target="show">

            @if ($tab === 'pauses')
                <h2 class="text-[13px] font-extrabold uppercase tracking-[.06em] text-ink-muted">{{ $r('requests_title') }}</h2>
                @forelse ($requests as $personId)
                    <livewire:entitlements.client-requests :person-id="$personId" :with-name="true" :key="'req-'.$personId" />
                @empty
                    <p class="rounded-md border border-dashed border-line-control bg-surface px-4 py-3.5 text-[15px] text-ink-muted">{{ $r('requests_none') }}</p>
                @endforelse

                <h2 class="mt-3 text-[13px] font-extrabold uppercase tracking-[.06em] text-ink-muted">{{ $r('paused_title') }}</h2>
                @forelse ($paused as $row)
                    <article wire:key="paused-{{ $row['id'] }}" class="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-md border border-line bg-surface px-4 py-3.5">
                        @include('entitlements::livewire.partials.renewal-avatar', ['row' => $row, 'muted' => true])
                        <div class="min-w-0 flex-[1_1_16rem]">
                            <p class="text-base font-extrabold"><a href="{{ $row['client'] }}" wire:navigate class="hover:underline">{{ $row['name'] }}</a> · <span class="font-semibold">{{ $row['back'] }}</span></p>
                            <p class="mt-0.5 text-sm text-ink-muted">{{ $row['meta'] }}</p>
                            @if ($row['auto'])
                                <p @class(['mt-1 flex items-center gap-1.5 text-[13px]', 'font-semibold text-warning' => $row['auto']['warn'], 'text-ink-muted' => ! $row['auto']['warn']])><x-ui.icon name="mail" :size="15" class="shrink-0" />{{ $row['auto']['text'] }}</p>
                            @endif
                        </div>
                        @if ($canResume)
                            <button type="button" wire:click="resume('{{ $row['id'] }}')" wire:loading.attr="disabled" wire:target="resume('{{ $row['id'] }}')" class="{{ $btn }} border border-line-control bg-surface hover:bg-surface-sunken">
                                @if ($row['started'])
                                    <x-ui.icon name="play" :size="16" />{{ $r('resume_today') }}
                                @else
                                    <x-ui.icon name="x" :size="16" />{{ $r('cancel_pause') }}
                                @endif
                            </button>
                        @endif
                    </article>
                @empty
                    <p class="rounded-md border border-dashed border-line-control bg-surface px-4 py-3.5 text-[15px] text-ink-muted">{{ $r('paused_none') }}</p>
                @endforelse

            @elseif ($tab === 'invites')
                <p class="text-[14px] text-ink-muted">{{ $r('guests_hint') }}</p>
                @forelse ($guests as $row)
                    <article wire:key="guest-{{ $row['id'] }}" class="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-md border border-line bg-surface px-4 py-3.5">
                        @include('entitlements::livewire.partials.renewal-avatar', ['row' => $row, 'muted' => false])
                        <div class="min-w-0 flex-[1_1_16rem]">
                            <p class="flex flex-wrap items-baseline gap-x-2"><a href="{{ $row['client'] }}" wire:navigate class="text-base font-extrabold hover:underline">{{ $row['name'] }}</a><span class="text-xs text-ink-muted ng-tabular">{{ $row['code'] }}</span></p>
                            <p class="mt-0.5 text-sm text-ink-muted">{{ $row['came'] }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @if ($row['tel'])
                                <a href="{{ $row['tel'] }}" class="ng-press inline-flex size-11 items-center justify-center rounded-sm border border-line-control bg-surface hover:bg-surface-sunken" title="{{ $r('call', ['phone' => (string) $row['phone']]) }}">
                                    <x-ui.icon name="phone" :size="18" /><span class="sr-only">{{ $r('call', ['phone' => (string) $row['phone']]) }}</span>
                                </a>
                            @endif
                            @if ($row['sell'])
                                <a href="{{ $row['sell'] }}" wire:navigate class="{{ $btn }} bg-brand font-bold text-on-brand hover:bg-brand-strong"><x-ui.icon name="shopping-bag" :size="16" />{{ $r('guest_sell') }}</a>
                            @endif
                        </div>
                    </article>
                @empty
                    <p class="rounded-md border border-dashed border-line-control bg-surface px-4 py-4 text-[15px] text-ink-muted">{{ $r('guests_none') }}</p>
                @endforelse

            @elseif ($tab === 'notees')
                @forelse ($answered as $row)
                    <article wire:key="answered-{{ $row['id'] }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-md border border-line bg-surface px-4 py-3.5">
                        @include('entitlements::livewire.partials.renewal-avatar', ['row' => $row, 'muted' => true])
                        <div class="min-w-0 flex-[1_1_14rem]">
                            <p class="flex flex-wrap items-baseline gap-x-2"><a href="{{ $row['client'] }}" wire:navigate class="text-base font-extrabold hover:underline">{{ $row['name'] }}</a><span class="text-xs text-ink-muted ng-tabular">{{ $row['code'] }}</span></p>
                            <p class="mt-0.5 text-sm text-ink-muted">{{ $row['offer'] }}</p>
                            <p class="mt-0.5 text-[13px] text-ink-muted">{{ $row['noted'] }}</p>
                        </div>
                        <div class="flex min-w-0 flex-[1_1_14rem] flex-col items-start gap-1.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <x-ui.badge :tone="$row['tone']" class="min-h-7 text-[13px]">{{ $row['summary'] }}</x-ui.badge>
                                @if ($row['renewed'])
                                    <x-ui.badge tone="success" class="min-h-7 text-[13px]"><x-ui.icon name="check" :size="14" />{{ $r('renewed') }}</x-ui.badge>
                                @endif
                            </div>
                            @if (! $row['renewed'] && $row['back'])
                                <p class="text-[13px] text-ink-muted">{{ $row['back'] }}</p>
                            @endif
                        </div>
                        @if ($canAnswer && ! $row['renewed'])
                            <button type="button" wire:click="change('{{ $row['id'] }}')" class="{{ $btn }} text-ink-muted hover:bg-surface-sunken hover:text-ink">{{ $r('change') }}</button>
                        @endif
                    </article>
                @empty
                    <p class="rounded-md border border-dashed border-line-control bg-surface px-4 py-4 text-[15px] text-ink-muted">{{ $r('answered_none') }}</p>
                @endforelse

            @else
                @if ($tab === 'absents')
                    <p class="text-[14px] text-ink-muted">{{ $r('absent_hint') }}</p>
                @endif
                @forelse ($rows as $row)
                    <article wire:key="row-{{ $row['id'] }}" x-data="{ open: @js($answering === $row['id']), kind: 'will_renew', other: false, day: '' }"
                             :class="open ? 'border-ink-muted' : 'border-line'" class="overflow-hidden rounded-md border bg-surface">
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-3 px-4 py-3.5">
                            @include('entitlements::livewire.partials.renewal-avatar', ['row' => $row, 'muted' => false])
                            <div class="min-w-0 flex-[1_1_11rem]">
                                <p class="flex flex-wrap items-baseline gap-x-2"><a href="{{ $row['client'] }}" wire:navigate class="text-base font-extrabold hover:underline">{{ $row['name'] }}</a><span class="text-xs text-ink-muted ng-tabular">{{ $row['code'] }}</span></p>
                                <p class="mt-0.5 text-sm text-ink-muted">{{ $row['offer'] }}</p>
                            </div>
                            <div class="min-w-0 flex-[1_1_13rem]">
                                <p class="text-[15px] font-extrabold {{ $tones[$row['tone']] ?? 'text-ink' }}">{{ $row['end'] }}</p>
                                <p class="text-[13px] text-ink-muted">@if ($row['sub'])<span class="whitespace-nowrap">{{ $row['sub'] }}</span> · @endif{{ $row['visits'] }}@if ($row['less'])<span class="font-semibold text-warning"> · {{ $r('comes_less') }}</span>@endif</p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @if ($row['tel'])
                                    <a href="{{ $row['tel'] }}" class="ng-press inline-flex size-11 items-center justify-center rounded-sm border border-line-control bg-surface hover:bg-surface-sunken" title="{{ $r('call', ['phone' => $row['phone']]) }}">
                                        <x-ui.icon name="phone" :size="18" /><span class="sr-only">{{ $r('call', ['phone' => $row['phone']]) }}</span>
                                    </a>
                                @endif
                                @if ($row['phone'])
                                    <button type="button" wire:click="whatsApp('{{ $row['id'] }}')" aria-expanded="{{ $writing === $row['id'] ? 'true' : 'false' }}" aria-label="{{ $r('whatsapp_to', ['name' => $row['first']]) }}"
                                            class="{{ $btn }} border border-line-control bg-surface hover:bg-surface-sunken">
                                        <x-ui.icon name="message-circle" :size="18" wire:loading.remove wire:target="whatsApp('{{ $row['id'] }}')" />
                                        <x-ui.icon name="loader-circle" :size="18" class="animate-spin" wire:loading wire:target="whatsApp('{{ $row['id'] }}')" />
                                        {{ $r('whatsapp') }}
                                    </button>
                                @endif
                                @if ($canAnswer)
                                    <button type="button" x-on:click="open = ! open" :aria-expanded="open.toString()" aria-controls="answer-{{ $row['id'] }}" class="{{ $btn }} bg-chrome text-on-chrome font-bold hover:bg-[#3a3a37]">{{ $r('answer') }}</button>
                                @endif
                            </div>
                        </div>

                        @if ($row['due'] || $row['auto'])
                            <div class="grid gap-1 px-4 pb-3 sm:pl-[4.75rem]">
                                @if ($row['due'])
                                    <p class="flex items-center gap-1.5 text-[13px] font-semibold text-warning"><x-ui.icon name="bell-ring" :size="15" class="shrink-0" />{{ $row['due'] }}</p>
                                @endif
                                @if ($row['auto'])
                                    <p @class(['flex items-center gap-1.5 text-[13px]', 'font-semibold text-warning' => $row['auto']['warn'], 'text-ink-muted' => ! $row['auto']['warn']])><x-ui.icon name="mail" :size="15" class="shrink-0" />{{ $row['auto']['text'] }}</p>
                                @endif
                            </div>
                        @endif

                        @if ($writing === $row['id'])
                            <div class="flex flex-wrap items-end gap-3 border-t border-line bg-surface-sunken/60 px-4 py-3.5" x-data="{ copied: false }">
                                <p class="flex-[1_1_18rem] whitespace-pre-line rounded-[10px_10px_10px_2px] bg-[#dcf8c6] px-3 py-2.5 text-[14px] leading-snug text-[#1d1d1b]">{{ $message }}</p>
                                <div class="flex flex-wrap gap-2">
                                    @if ($waLink !== null)
                                        <a href="{{ $waLink }}" target="_blank" rel="noopener" class="{{ $btn }} bg-success text-ink-inverse font-bold"><x-ui.icon name="send" :size="16" />{{ $r('open_whatsapp') }}</a>
                                    @else
                                        <p class="w-full max-w-[34ch] text-[13px] text-ink-muted">{{ $r('copy_hint') }}</p>
                                    @endif
                                    <button type="button" class="{{ $btn }} border border-line-control bg-surface hover:bg-surface-sunken"
                                            x-on:click="navigator.clipboard.writeText(@js($message)).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                                        <x-ui.icon name="copy" :size="16" /><span x-text="copied ? @js($r('copied')) : @js($r('copy'))">{{ $r('copy') }}</span>
                                    </button>
                                </div>
                            </div>
                        @endif

                        @if ($canAnswer)
                            <div id="answer-{{ $row['id'] }}" x-show="open" x-cloak x-transition.opacity.duration.150ms class="grid gap-3 border-t border-line bg-surface-sunken/60 px-4 py-3.5">
                                <div role="group" aria-label="{{ $r('answer') }}" class="grid w-full grid-cols-3 gap-1 rounded-sm bg-surface p-1 ring-1 ring-line-control sm:inline-flex sm:w-fit">
                                    @foreach ($answers as $a)
                                        <button type="button" x-on:click="kind = '{{ $a->value }}'; other = false" :aria-pressed="(kind === '{{ $a->value }}').toString()"
                                                class="ng-press min-h-11 rounded-xs px-2 text-[13px] font-semibold leading-tight text-ink-muted hover:text-ink aria-pressed:bg-ink aria-pressed:text-ink-inverse sm:min-h-10 sm:px-3.5 sm:text-sm">{{ $a->label() }}</button>
                                    @endforeach
                                </div>
                                @foreach ($answers as $a)
                                    <div x-show="kind === '{{ $a->value }}'" class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-bold">{{ $r('ask.'.$a->value) }}</span>
                                        @if ($a->details() === [])
                                            @foreach ($callDays as $day)
                                                <button type="button" wire:click="answer('{{ $row['id'] }}', '{{ $a->value }}', '{{ $day['value'] }}')" class="{{ $chip }}">{{ $day['label'] }}</button>
                                            @endforeach
                                            <button type="button" x-show="! other" x-on:click="other = true; $nextTick(() => $refs.day.showPicker?.())" class="{{ $chip }} border-dashed">{{ $r('other_day') }}</button>
                                            <span x-show="other" x-cloak class="flex items-center gap-2">
                                                <label for="day-{{ $row['id'] }}" class="sr-only">{{ $r('other_day') }}</label>
                                                <input id="day-{{ $row['id'] }}" x-ref="day" type="date" x-model="day" min="{{ $callDays[0]['value'] ?? '' }}" max="{{ $callMax }}"
                                                       class="h-10 rounded-sm border border-line-control bg-surface px-3 text-[15px]">
                                                <button type="button" x-bind:disabled="day === ''" x-on:click="$wire.answer('{{ $row['id'] }}', '{{ $a->value }}', day)" class="{{ $btn }} min-h-10 bg-ink text-ink-inverse disabled:opacity-40">{{ $r('note') }}</button>
                                            </span>
                                        @else
                                            @foreach ($a->details() as $detail)
                                                <button type="button" wire:click="answer('{{ $row['id'] }}', '{{ $a->value }}', '{{ $detail }}')" class="{{ $chip }}">{{ $a->detailLabel($detail) }}</button>
                                            @endforeach
                                        @endif
                                    </div>
                                @endforeach
                                @if ($row['renew'])
                                    <a href="{{ $row['renew'] }}" wire:navigate class="inline-flex w-fit items-center gap-1.5 text-sm font-semibold underline-offset-2 hover:underline"><x-ui.icon name="shopping-cart" :size="16" />{{ $r('renew_desk') }}</a>
                                @endif
                            </div>
                        @endif
                    </article>
                @empty
                    <p class="rounded-md border border-dashed border-line-control bg-surface px-4 py-4 text-[15px] text-ink-muted">{{ $r('none.'.$tab) }}</p>
                @endforelse
            @endif
        </div>

        @if ($month !== null)
            <aside class="grid min-w-0 gap-4 xl:sticky xl:top-20">
                <section aria-labelledby="month-title" class="rounded-md border border-line bg-surface px-[18px] py-4">
                    <h2 id="month-title" class="text-[17px] font-extrabold">{{ $month['title'] }}</h2>
                    @if ($month['due'] === 0)
                        <p class="mt-2 text-sm text-ink-muted">{{ $r('month_none') }}</p>
                    @else
                        <p class="mt-2.5 flex items-baseline gap-2">
                            <span class="text-[34px] font-extrabold leading-none ng-condensed ng-tabular">{{ $month['renewed'] }}</span>
                            <span class="text-sm text-ink-muted">{{ trans_choice('entitlements::entitlements.renewals.month_renewed', $month['renewed'], ['due' => $month['due']]) }}</span>
                        </p>
                        <div role="meter" aria-label="{{ $r('month_rate') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $month['rate'] }}" aria-valuetext="{{ $month['rate'] }} %" class="mt-2.5 h-2.5 overflow-hidden rounded-full bg-surface-sunken">
                            <div class="h-full rounded-full bg-success" style="width: {{ $month['rate'] }}%"></div>
                        </div>
                        <p class="mt-1.5 text-[13px] text-ink-muted">{{ preg_replace('/(?<=\p{L})\.\./u', '.', $month['period']) }}</p>
                    @endif

                    <h3 class="mt-4 mb-2 text-[13px] font-extrabold text-ink-muted">{{ $r('reasons_title') }}</h3>
                    @if ($month['reasons'] === [])
                        <p class="text-sm text-ink-muted">{{ $r('reasons_none') }}</p>
                    @else
                        <ul class="grid gap-2">
                            @foreach ($month['reasons'] as $reason)
                                <li class="grid grid-cols-[7rem_minmax(0,1fr)_1.5rem] items-center gap-2 text-sm">
                                    <span class="truncate">{{ $reason['label'] }}</span>
                                    <span class="h-2.5 rounded-r-xs bg-surface-sunken"><span class="block h-full rounded-r-xs bg-ink-muted" style="width: {{ $reason['width'] }}%"></span></span>
                                    <span class="text-right font-extrabold ng-tabular">{{ $reason['count'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <p class="mt-3.5 text-[13px] text-ink-muted">{{ $r('reasons_hint') }}</p>
                </section>

                @if ($auto !== null)
                    {{-- Les rappels partis seuls : ici, il ne reste que les relances à faire à la main. --}}
                    <section aria-labelledby="auto-title" class="rounded-md border border-line bg-surface px-[18px] py-4">
                        <h2 id="auto-title" class="flex items-center gap-2 text-[17px] font-extrabold"><x-ui.icon name="mail" :size="17" />{{ $r('auto.title') }}</h2>
                        @if ($auto['total'] === 0 && $auto['no_email'] === 0)
                            <p class="mt-2 text-sm text-ink-muted">{{ $r('auto.none') }}</p>
                        @else
                            <p class="mt-2 text-[13px] text-ink-muted">{{ $r('auto.week') }}</p>
                            <ul class="mt-2 grid gap-1.5 text-sm">
                                @foreach (['ends', 'pauses', 'passes'] as $group)
                                    <li class="flex items-baseline justify-between gap-3"><span>{{ $r('auto.groups.'.$group) }}</span><span class="font-extrabold ng-tabular">{{ $auto[$group] }}</span></li>
                                @endforeach
                            </ul>
                            @if ($auto['no_email'] > 0)
                                <p class="mt-3 flex items-start gap-1.5 rounded-sm bg-warning-soft px-2.5 py-2 text-[13px] font-semibold text-warning">
                                    <x-ui.icon name="circle-alert" :size="15" class="mt-px shrink-0" />{{ trans_choice('entitlements::entitlements.renewals.auto.no_email_count', $auto['no_email'], ['count' => $auto['no_email']]) }}
                                </p>
                            @endif
                        @endif
                        <p class="mt-3 text-[13px] text-ink-muted">{{ $r('auto.hint') }}</p>
                        @if ($canRules)
                            <a href="{{ route('settings.entitlements') }}" wire:navigate class="ng-press mt-2 inline-flex min-h-9 items-center gap-1.5 rounded-sm text-[13px] font-bold text-brand-ink hover:underline">
                                {{ $r('auto.settings') }}<x-ui.icon name="arrow-right" :size="15" />
                            </a>
                        @endif
                    </section>
                @endif
            </aside>
        @endif
    </div>

    {{-- « C'est noté » : un message bref en bas de l'écran, qui ne fait pas bouger la page. --}}
    @if ($notice !== '')
        <div wire:key="notice-{{ md5($notice.microtime()) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 2600)" x-show="show" x-transition.opacity.duration.300ms
             class="pointer-events-none fixed inset-x-0 bottom-6 z-50 flex justify-center px-4">
            <p role="status" class="flex items-center gap-2 rounded-sm bg-success px-4 py-3 text-[15px] font-semibold text-ink-inverse shadow-lg">
                <x-ui.icon name="check" :size="18" :stroke="2" class="shrink-0" />{{ $notice }}
            </p>
        </div>
    @endif
</div>
