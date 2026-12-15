{{-- Tiroir « Transférer » (direction) : à droite sur ordinateur, en bas sur téléphone. À qui (un
     autre client, ou la même personne dans une autre salle), où, pourquoi, puis ce qui change pour
     chacun, lisible avant de confirmer. --}}
<div>
    @if ($right)
        @php
            $tt = fn (string $key, array $replace = []): string => \App\Modules\Entitlements\Exceptions\EntitlementRefused::oneDot(__('entitlements::entitlements.transfer.'.$key, $replace));
            $tc = fn (string $key, int $n, array $replace = []): string => \App\Modules\Entitlements\Exceptions\EntitlementRefused::oneDot(trans_choice('entitlements::entitlements.transfer.'.$key, $n, $replace + ['count' => $n]));
            $chip = 'ng-press inline-flex min-h-10 items-center gap-1.5 rounded-sm border px-3 py-1.5 text-sm font-bold';
            $on = 'border-ink bg-ink text-ink-inverse';
            $off = 'border-line-control bg-surface hover:border-ink';
            $nb = fn (string $text): string => str_replace(' ', "\u{00A0}", $text);
            $wday = fn ($d): string => $nb($d->settings(['locale' => $locale])->isoFormat('ddd D MMM'));
            $multi = count($branches) > 1;
            $isPass = $right->kind === \App\Modules\Catalog\Enums\OfferKind::Pass;
            $source = $person?->name ?? '';
            $target = $recipient?->name ?? '';
            $toName = $branches[(int) $toBranch] ?? '';
            $ready = $blocked === null && $plan !== null && $plan->refusal === null && $recipient !== null;
            $fromBranch = $right->branch_id;
            $sameBranch = (int) $toBranch === $fromBranch;
            // Dans la même salle, les jours d'une fermeture à venir restent : ils ne partent ni ne reviennent.
            $kept = $plan && $sameBranch ? min($plan->closureDays, $plan->dropped) : 0;
            $gain = $plan ? $plan->closureDays - $kept : 0;
            $drop = $plan ? $plan->dropped - $kept : 0;
            $span = $plan && $plan->endsOn ? (int) $plan->startsOn->diffInDays($plan->endsOn) + 1 : 0;
            $term = trim($search);
        @endphp
        <div wire:key="transfer-drawer" class="fixed inset-0 z-40 flex items-end justify-end bg-scrim sm:items-stretch" role="dialog" aria-modal="true" aria-labelledby="transfer-title" x-on:keydown.escape.window="$wire.close()">
            <form wire:submit="transfer" x-trap.noscroll="true" class="flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-lg bg-surface shadow-2xl sm:h-full sm:max-h-none sm:max-w-md sm:rounded-none">
                <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
                    <div class="min-w-0">
                        <h2 id="transfer-title" class="text-xl font-extrabold">{{ $tt('title') }}</h2>
                        <p class="mt-0.5 truncate text-[13px] text-ink-muted">{{ $right->offer_name }} · {{ $branches[$right->branch_id] ?? '' }}</p>
                    </div>
                    <button type="button" wire:click="close" class="ng-press inline-flex size-10 shrink-0 items-center justify-center rounded-sm hover:bg-surface-sunken" aria-label="{{ __('entitlements::entitlements.actions.close') }}"><x-ui.icon name="x" :size="20" /></button>
                </div>

                <div class="grid content-start gap-5 overflow-y-auto px-5 py-4">
                    @if ($blocked !== null)
                        <div role="alert" class="grid gap-1 rounded-sm border border-danger/40 bg-danger-soft p-4 text-[14px] text-danger">
                            <p class="font-extrabold">{{ $tt('blocked') }}</p>
                            <p>{{ $blocked->getMessage() }}</p>
                        </div>
                    @else
                    <fieldset class="grid gap-2">
                        <legend class="mb-2 text-[13px] font-bold tracking-wide">{{ $tt('who') }}</legend>
                        @if ($multi)
                            <div class="flex flex-wrap gap-2">
                                <button type="button" wire:click="$set('to', 'other')" aria-pressed="{{ $to === 'other' ? 'true' : 'false' }}" class="{{ $chip }} {{ $to === 'other' ? $on : $off }}"><x-ui.icon name="user-plus" :size="15" />{{ $tt('to_other') }}</button>
                                <button type="button" wire:click="$set('to', 'self')" aria-pressed="{{ $to === 'self' ? 'true' : 'false' }}" class="{{ $chip }} {{ $to === 'self' ? $on : $off }}"><x-ui.icon name="building" :size="15" />{{ $tt('to_self', ['name' => $person?->firstName ?: $source]) }}</button>
                            </div>
                        @endif
                        @if ($to === 'other')
                            @if ($recipient)
                                <div class="flex items-center gap-3 rounded-sm border border-ink bg-surface px-3.5 py-2.5">
                                    <x-ui.icon name="user-check" :size="18" class="shrink-0 text-success" />
                                    <p class="min-w-0 flex-1"><span class="block font-bold">{{ $recipient->name }}</span><span class="font-mono text-[13px] text-ink-muted">{{ $recipient->code }}</span>@if ($recipient->phone)<span class="text-[13px] text-ink-muted"> · {{ $recipient->phone }}</span>@endif</p>
                                    <button type="button" wire:click="unpick" class="ng-press inline-flex min-h-9 items-center rounded-sm px-2.5 text-sm font-bold text-brand-ink hover:underline">{{ $tt('change') }}</button>
                                </div>
                            @else
                                <label class="flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-3 focus-within:border-ink">
                                    <x-ui.icon name="search" :size="17" class="shrink-0 text-ink-muted" />
                                    <span class="sr-only">{{ $tt('search_label') }}</span>
                                    <input type="search" id="transfer-search" wire:model.live.debounce.300ms="search" autocomplete="off" placeholder="{{ $tt('search') }}" class="min-w-0 flex-1 bg-transparent text-[15px] outline-none">
                                </label>
                                @if ($matches !== [])
                                    <ul class="divide-y divide-line rounded-sm border border-line">
                                        @foreach ($matches as $m)
                                            <li wire:key="tm-{{ $m->publicId }}">
                                                <button type="button" wire:click="pick('{{ $m->publicId }}')" class="grid w-full gap-0.5 px-3.5 py-2.5 text-left hover:bg-surface-sunken">
                                                    <span class="font-semibold">{{ $m->name }}</span>
                                                    <span class="text-[13px] text-ink-muted"><span class="font-mono">{{ $m->code }}</span>@if ($m->phone) · {{ $m->phone }}@endif</span>
                                                </button>
                                            </li>
                                        @endforeach
                                    </ul>
                                @elseif (mb_strlen($term) >= 2)
                                    <p class="text-sm text-ink-muted">{{ $tt('no_match') }}</p>
                                @else
                                    <p class="text-[13px] text-ink-muted">{{ $tt('search_hint') }}</p>
                                @endif
                            @endif
                        @endif
                    </fieldset>

                    @if ($multi)
                        <fieldset class="grid gap-2">
                            <legend class="mb-2 text-[13px] font-bold tracking-wide">{{ $tt('where') }}</legend>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($branches as $id => $name)
                                    @continue($to === 'self' && $id === $fromBranch)
                                    <button type="button" wire:key="tb-{{ $id }}" wire:click="$set('toBranch', '{{ $id }}')" aria-pressed="{{ (int) $toBranch === $id ? 'true' : 'false' }}" class="{{ $chip }} {{ (int) $toBranch === $id ? $on : $off }}">{{ $name }}</button>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif

                    <fieldset class="grid gap-2">
                        <legend class="mb-2 text-[13px] font-bold tracking-wide">{{ $tt('why') }}</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($reasons as $r)
                                <button type="button" wire:key="tw-{{ $r->value }}" wire:click="$set('why', '{{ $r->value }}')" aria-pressed="{{ $why === $r->value ? 'true' : 'false' }}" class="{{ $chip }} {{ $why === $r->value ? $on : $off }}">{{ $r->label() }}</button>
                            @endforeach
                        </div>
                    </fieldset>

                    <x-ui.input name="detail" wire:model="detail" :label="$why === 'other' ? $tt('detail_required') : $tt('detail')" maxlength="255" />

                    @if ($plan && $plan->refusal !== null)
                        <div role="alert" class="grid gap-1 rounded-sm border border-danger/40 bg-danger-soft p-4 text-[14px] text-danger">
                            <p class="font-extrabold">{{ $tt('blocked') }}</p>
                            <p>{{ $plan->refusal->getMessage() }}</p>
                        </div>
                    @elseif ($ready)
                        <div class="grid gap-2.5 rounded-sm border border-line bg-surface-sunken/50 p-4 text-[14px]" aria-live="polite">
                            <p class="font-extrabold">{{ $tt('changes') }}</p>
                            <p class="flex items-start gap-2">
                                <x-ui.icon name="user-minus" :size="17" class="mt-0.5 shrink-0 text-ink-muted" />
                                <span>
                                    <span class="font-bold">{{ $source }}</span> :
                                    @if ($plan->oldEnd !== null)
                                        {{ $tt('old_cut', ['offer' => $right->offer_name, 'date' => $wday($plan->oldEnd)]) }}
                                    @else
                                        {{ $tt('old_whole', ['offer' => $right->offer_name]) }}
                                    @endif
                                </span>
                            </p>
                            <p class="flex items-start gap-2">
                                <x-ui.icon name="user-plus" :size="17" class="mt-0.5 shrink-0 text-success" />
                                <span>
                                    <span class="font-bold">{{ $target }}</span> :
                                    @if ($isPass)
                                        {{ $plan->endsOn ? $tc('new_pass', (int) $plan->sessions, ['offer' => $right->offer_name, 'date' => $wday($plan->endsOn)]) : $tc('new_pass_open', (int) $plan->sessions, ['offer' => $right->offer_name]) }}
                                    @elseif ($plan->endsOn)
                                        {{ $tc('new_days', $span, ['offer' => $right->offer_name, 'from' => $wday($plan->startsOn), 'to' => $wday($plan->endsOn)]) }}
                                    @else
                                        {{ $tt('new_open', ['offer' => $right->offer_name, 'from' => $wday($plan->startsOn)]) }}
                                    @endif
                                    @if ($multi) · {{ $toName }}@endif
                                </span>
                            </p>
                            @if ($plan->follows || $gain > 0 || $drop > 0)
                                <ul class="grid list-disc gap-1 pl-5 text-[13px] text-ink-muted marker:text-line-control">
                                    @if ($plan->follows)<li>{{ $tt('follows') }}</li>@endif
                                    @if ($gain > 0)<li>{{ $tc('closure_gain', $gain, ['branch' => $toName]) }}</li>@endif
                                    @if ($drop > 0)<li>{{ $tc('closure_dropped', $drop, ['branch' => $branches[$fromBranch] ?? '']) }}</li>@endif
                                </ul>
                            @endif
                            <p class="text-[13px] text-ink-muted">{{ $tt('no_money') }}</p>
                        </div>
                    @endif
                    @endif
                    @error('detail') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                    @if ($error !== '')
                        <p role="alert" class="text-sm font-bold text-danger">{{ $error }}</p>
                    @endif
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3 border-t border-line px-5 py-4">
                    <x-ui.button variant="ghost" wire:click="close">{{ __('entitlements::entitlements.actions.close') }}</x-ui.button>
                    @if ($blocked === null)
                        <x-ui.button type="submit" :disabled="! $ready">
                            <x-ui.icon name="arrow-right-left" :size="16" />{{ $recipient && $to === 'other' ? $tt('confirm_to', ['name' => $recipient->firstName ?: $recipient->name]) : $tt('confirm') }}
                        </x-ui.button>
                    @endif
                </div>
            </form>
        </div>
    @endif
</div>
