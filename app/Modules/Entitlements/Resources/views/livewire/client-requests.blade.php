{{--
    En tête de la fiche : la pause demandée par le client depuis son téléphone, à accepter ou à
    refuser ; après la réponse, le lien WhatsApp pour le prévenir.
--}}
@php
    // Une date abrégée en fin de phrase (« 4 janv. ») garde un seul point.
    $r = fn (string $key, array $replace = []): string => preg_replace('/(?<=\p{L})\.\./u', '.', __('entitlements::entitlements.requests.'.$key, $replace)) ?? '';
    $d = fn (?\Carbon\CarbonImmutable $day, string $format = 'ddd D MMM'): string => $day === null ? '' : str_replace(' ', "\u{00A0}", $day->settings(['locale' => $locale])->isoFormat($format));
    $button = 'ng-press inline-flex min-h-10 items-center justify-center gap-2 rounded-sm px-3.5 py-1.5 text-sm font-semibold';
@endphp
{{-- Sans demande ni réponse, le bloc ne prend pas de place dans la grille de la fiche. --}}
<div id="demande-pause" @class(['grid scroll-mt-24 gap-3', 'hidden' => $answer === null && $rows === []])>
    @if ($answer !== null)
        <section role="status" aria-labelledby="request-done" @class(['grid gap-3 rounded-md border p-4 sm:flex sm:items-center', 'border-success/30 bg-success-soft' => $answer->accepted === true, 'border-line bg-surface-sunken' => $answer->accepted !== true])>
            <p id="request-done" class="flex min-w-0 flex-1 items-start gap-2 text-[15px] font-semibold">
                <x-ui.icon :name="$answer->accepted === true ? 'check' : 'circle-x'" :size="18" class="mt-0.5 shrink-0" />
                <span>{{ $answer->accepted === true ? $r('done_accepted') : $r('done_refused') }} {{ $whatsapp !== null ? $r('done_tell') : $r('done_no_phone') }}</span>
            </p>
            <div class="flex flex-wrap gap-2">
                @if ($whatsapp !== null)
                    <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="{{ $button }} bg-ink text-ink-inverse"><x-ui.icon name="message-circle" :size="17" />{{ $r('whatsapp') }}</a>
                @endif
                <button type="button" wire:click="dismiss" class="{{ $button }} border border-line-control bg-surface">{{ $r('ok') }}</button>
            </div>
        </section>
    @endif

    @foreach ($rows as $row)
        @php
            $request = $row['request'];
            $right = $row['right'];
        @endphp
        <section wire:key="request-{{ $request->public_id }}" aria-labelledby="request-{{ $request->public_id }}" class="grid gap-3 rounded-md border-2 border-brand bg-surface p-4 sm:p-5">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                @if ($client !== null)
                    <h2 id="request-{{ $request->public_id }}" class="flex min-w-0 items-center gap-2 text-lg font-extrabold"><x-ui.icon name="smartphone" :size="18" class="shrink-0" /><a href="{{ $client['url'] }}" wire:navigate class="truncate hover:underline">{{ $client['name'] }}</a></h2>
                @else
                    <h2 id="request-{{ $request->public_id }}" class="flex items-center gap-2 text-lg font-extrabold"><x-ui.icon name="smartphone" :size="18" />{{ $r('title') }}</h2>
                @endif
                <span class="text-[13px] text-ink-muted">{{ $request->created_at->locale($locale)->diffForHumans() }}</span>
            </div>
            <p class="text-[15px]">
                <b>{{ $right?->offer_name }}</b> ·
                {{ trans_choice('entitlements::entitlements.requests.what', $request->days, ['count' => $request->days, 'from' => $d($request->starts_on)]) }}
                @if ($request->reason_code !== null)
                    · {{ $request->reason_code->label() }}
                @endif
            </p>
            @if ($row['refusal'] !== null)
                <p class="flex items-start gap-2 rounded-sm bg-warning-soft px-3 py-2 text-[14px] text-ink"><x-ui.icon name="circle-alert" :size="17" class="mt-0.5 shrink-0 text-warning" />{{ $r('now_refused', ['why' => $row['refusal']]) }}</p>
            @elseif ($row['preview'] !== null)
                <div class="grid gap-0.5 rounded-sm bg-surface-sunken px-3 py-2 text-[14px]">
                    @if ($row['late'])
                        <p class="font-semibold text-warning">{{ $r('late', ['date' => $d($row['start'])]) }}</p>
                    @endif
                    <p>{{ $r('back', ['date' => $d($row['preview']['back'])]) }} {{ $row['preview']['newEnd'] !== null ? $r('new_end', ['offer' => $right?->offer_name ?? '', 'new' => $d($row['preview']['newEnd']), 'old' => $d($row['preview']['oldEnd'], 'D MMM')]) : '' }}</p>
                    @foreach ($row['preview']['shifted'] as $shifted)
                        <p class="text-ink-muted">{{ preg_replace('/(?<=\p{L})\.\./u', '.', __('entitlements::entitlements.member.shifted', ['offer' => $shifted['name'], 'from' => $d($shifted['from'], 'D MMM'), 'to' => $d($shifted['to'], 'D MMM')])) }}</p>
                    @endforeach
                </div>
            @endif

            @if ($canDecide)
                @if ($refusing === $request->public_id)
                    <form wire:submit="refuse" class="grid gap-2">
                        <label for="refuse-why" class="text-sm font-semibold">{{ $r('why') }}</label>
                        <textarea id="refuse-why" wire:model="why" rows="3" maxlength="300" required class="w-full rounded-sm border border-line-control bg-surface px-3 py-2 text-base" placeholder="{{ $r('why_placeholder') }}"></textarea>
                        <p class="text-[13px] text-ink-muted">{{ $r('why_hint') }}</p>
                        @if ($error !== '')
                            <p role="alert" class="text-sm font-semibold text-danger">{{ $error }}</p>
                        @endif
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" class="{{ $button }} bg-ink text-ink-inverse">{{ $r('refuse_go') }}</button>
                            <button type="button" wire:click="cancelRefusal" class="{{ $button }} text-ink-muted hover:text-ink">{{ $r('cancel') }}</button>
                        </div>
                    </form>
                @else
                    @if ($error !== '')
                        <p role="alert" class="text-sm font-semibold text-danger">{{ $error }}</p>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        @if ($row['refusal'] === null)
                            <button type="button" wire:click="accept('{{ $request->public_id }}')" wire:loading.attr="disabled" class="{{ $button }} bg-brand text-on-brand"><x-ui.icon name="check" :size="17" />{{ $r('accept') }}</button>
                        @endif
                        <button type="button" wire:click="startRefusal('{{ $request->public_id }}')" class="{{ $button }} border border-line-control bg-surface">{{ $r('refuse') }}</button>
                    </div>
                @endif
            @endif
        </section>
    @endforeach
</div>
