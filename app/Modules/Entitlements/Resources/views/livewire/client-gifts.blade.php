{{--
    En tête de la fiche : les jours offerts demandés à la direction par le gérant. La direction
    accorde ou refuse ; l'équipe voit la demande en attente et peut la retirer. Après l'accord,
    le lien WhatsApp pour prévenir le client.
--}}
@php
    $gt = fn (string $key, array $replace = []): string => preg_replace('/(?<=\p{L})\.\./u', '.', __('entitlements::entitlements.gift.'.$key, $replace)) ?? '';
    $d = fn (?\Carbon\CarbonImmutable $day, string $format = 'ddd D MMM'): string => $day === null ? '' : str_replace(' ', "\u{00A0}", $day->settings(['locale' => $locale])->isoFormat($format));
    $button = 'ng-press inline-flex min-h-10 items-center justify-center gap-2 rounded-sm px-3.5 py-1.5 text-sm font-semibold';
@endphp
{{-- Sans demande ni accord à annoncer, le bloc ne prend pas de place dans la grille de la fiche. --}}
<div id="jours-offerts" @class(['grid scroll-mt-24 gap-3', 'hidden' => $done === null && $rows === []])>
    @if ($done !== null)
        <section role="status" aria-labelledby="gift-done" class="grid gap-3 rounded-md border border-success/30 bg-success-soft p-4 sm:flex sm:items-center">
            <p id="gift-done" class="flex min-w-0 flex-1 items-start gap-2 text-[15px] font-semibold">
                <x-ui.icon name="gift" :size="18" class="mt-0.5 shrink-0" />
                <span>{{ preg_replace('/(?<=\p{L})\.\./u', '.', trans_choice('entitlements::entitlements.gift.done', $done->days, ['count' => $done->days, 'offer' => $done->entitlement->offer_name, 'date' => $d($done->entitlement->endsOn())])) }}</span>
            </p>
            <div class="flex flex-wrap gap-2">
                @if ($whatsapp !== null)
                    <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="{{ $button }} bg-ink text-ink-inverse"><x-ui.icon name="message-circle" :size="17" />{{ $gt('tell') }}</a>
                @endif
                <button type="button" wire:click="dismiss" class="{{ $button }} border border-line-control bg-surface">{{ __('entitlements::entitlements.requests.ok') }}</button>
            </div>
        </section>
    @endif

    @foreach ($rows as $row)
        @php
            $request = $row['request'];
            $right = $row['right'];
        @endphp
        <section wire:key="gift-{{ $request->public_id }}" aria-labelledby="gift-{{ $request->public_id }}" @class(['grid gap-3 rounded-md p-4 sm:p-5', 'border-2 border-brand bg-surface' => $canDecide, 'border border-line bg-surface' => ! $canDecide])>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <h2 id="gift-{{ $request->public_id }}" class="flex items-center gap-2 text-lg font-extrabold"><x-ui.icon name="gift" :size="18" />{{ $canDecide ? $gt('request_title') : $gt('request_waiting') }}</h2>
                <span class="text-[13px] text-ink-muted">{{ $row['by'] !== '' ? $gt('request_by', ['who' => $row['by']]).' · ' : '' }}{{ $request->created_at->locale($locale)->diffForHumans() }}</span>
            </div>
            <p class="text-[15px]">
                <b>{{ trans_choice('entitlements::entitlements.gift.request_what', $request->days, ['count' => $request->days]) }}</b>
                · {{ $right?->offer_name }} · {{ $request->detail !== null ? $gt('reason_detail', ['reason' => $request->reason->label(), 'detail' => $request->detail]) : $request->reason->label() }}
            </p>
            @if ($row['refusal'] !== null)
                <p class="flex items-start gap-2 rounded-sm bg-warning-soft px-3 py-2 text-[14px] text-ink"><x-ui.icon name="circle-alert" :size="17" class="mt-0.5 shrink-0 text-warning" />{{ $row['refusal'] }}</p>
            @elseif ($row['preview'] !== null && $row['preview']['newEnd'] !== null)
                <div class="grid gap-0.5 rounded-sm bg-surface-sunken px-3 py-2 text-[14px]">
                    <p>{{ __('entitlements::entitlements.pause.ends', ['offer' => $right?->offer_name ?? '', 'date' => $d($row['preview']['newEnd']), 'old' => $d($row['preview']['oldEnd'], 'D MMM')]) }}</p>
                    @foreach ($row['preview']['shifted'] as $shifted)
                        <p class="text-ink-muted">{{ __('entitlements::entitlements.pause.shifted', ['offer' => $shifted['name'], 'from' => $d($shifted['from'], 'D MMM'), 'to' => $shifted['to'] ? $d($shifted['to'], 'D MMM') : '…']) }}</p>
                    @endforeach
                </div>
            @endif

            @if ($refusing === $request->public_id)
                <form wire:submit="refuse" class="grid gap-2">
                    <label for="gift-refuse-why" class="text-sm font-semibold">{{ $gt('refuse_why') }}</label>
                    <textarea id="gift-refuse-why" wire:model="why" rows="2" maxlength="300" class="w-full rounded-sm border border-line-control bg-surface px-3 py-2 text-base"></textarea>
                    @if ($error !== '')
                        <p role="alert" class="text-sm font-semibold text-danger">{{ $error }}</p>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        <button type="submit" class="{{ $button }} bg-ink text-ink-inverse">{{ $gt('refuse_go') }}</button>
                        <button type="button" wire:click="cancelRefusal" class="{{ $button }} text-ink-muted hover:text-ink">{{ __('entitlements::entitlements.requests.cancel') }}</button>
                    </div>
                </form>
            @else
                @if ($error !== '')
                    <p role="alert" class="text-sm font-semibold text-danger">{{ $error }}</p>
                @endif
                <div class="flex flex-wrap gap-2">
                    @if ($canDecide)
                        @if ($row['refusal'] === null)
                            <button type="button" wire:click="accept('{{ $request->public_id }}')" wire:loading.attr="disabled" class="{{ $button }} bg-brand text-on-brand"><x-ui.icon name="check" :size="17" />{{ trans_choice('entitlements::entitlements.gift.accept', $request->days, ['count' => $request->days]) }}</button>
                        @endif
                        <button type="button" wire:click="startRefusal('{{ $request->public_id }}')" class="{{ $button }} border border-line-control bg-surface">{{ __('entitlements::entitlements.requests.refuse') }}</button>
                    @else
                        <button type="button" wire:click="withdraw('{{ $request->public_id }}')" wire:loading.attr="disabled" class="{{ $button }} border border-line-control bg-surface"><x-ui.icon name="undo-2" :size="16" />{{ $gt('withdraw') }}</button>
                    @endif
                </div>
            @endif
        </section>
    @endforeach
</div>
