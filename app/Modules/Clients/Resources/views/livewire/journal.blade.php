@php
    $j = fn (string $key, array $replace = []): string => __('clients::clients.journal.'.$key, $replace);
    $tones = ['notes' => 'bg-brand-soft text-brand-ink', 'rights' => 'bg-info-soft text-info', 'sales' => 'bg-success-soft text-success', 'record' => 'bg-surface-sunken text-ink-muted'];
    $today = \Carbon\CarbonImmutable::now($tz)->startOfDay();
@endphp
<section aria-labelledby="journal-title" class="rounded-md border border-line bg-surface">
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line px-4 py-3 sm:px-5">
        <h2 id="journal-title" class="text-lg font-extrabold">{{ $j('title') }}</h2>
        <div role="group" aria-label="{{ $j('filter_label') }}" class="-mx-4 flex w-[calc(100%+2rem)] gap-1.5 overflow-x-auto px-4 pb-0.5 sm:mx-0 sm:ml-auto sm:w-auto sm:flex-wrap sm:overflow-visible sm:px-0 sm:pb-0">
            @foreach ($filters as $f)
                <button type="button" wire:key="jf-{{ $f }}" wire:click="show('{{ $f }}')" aria-pressed="{{ $filter === $f ? 'true' : 'false' }}"
                        @class(['ng-press inline-flex h-8 items-center rounded-full border px-3 text-[13px] font-semibold',
                            'border-ink bg-ink text-ink-inverse' => $filter === $f,
                            'border-line-control bg-surface hover:border-ink' => $filter !== $f])>{{ $j('filters.'.$f) }}</button>
            @endforeach
        </div>
    </div>

    @if (! $archived)
        <form wire:submit="addNote" class="grid gap-2 border-b border-line px-4 py-3 sm:px-5" x-data="{ pin: $wire.entangle('pin') }">
            <label for="journal-draft" class="sr-only">{{ $j('new_note') }}</label>
            <textarea id="journal-draft" wire:model="draft" rows="2" maxlength="{{ \App\Modules\Clients\Actions\AddClientNote::MAX_LENGTH }}" placeholder="{{ $j('placeholder') }}"
                      x-on:keydown.ctrl.enter.prevent="$wire.addNote()" x-on:keydown.meta.enter.prevent="$wire.addNote()"
                      @error('draft') aria-invalid="true" aria-describedby="journal-error" @enderror
                      class="w-full resize-y rounded-sm border border-line-control bg-surface px-3.5 py-2.5 text-base leading-snug placeholder:text-ink-muted aria-invalid:border-danger"></textarea>
            @error('draft')<p id="journal-error" role="alert" class="text-sm font-semibold text-danger">{{ $message }}</p>@enderror
            @error('remindOn')<p role="alert" class="text-sm font-semibold text-danger">{{ $message }}</p>@enderror
            <div class="flex flex-wrap items-center gap-2">
                @if ($canPin)
                    <button type="button" x-on:click="pin = ! pin" x-bind:aria-pressed="pin ? 'true' : 'false'" title="{{ $j('pin_hint') }}"
                            class="ng-press inline-flex h-9 items-center gap-1.5 rounded-full border px-3 text-[13px] font-semibold"
                            x-bind:class="pin ? 'border-brand bg-brand-soft text-brand-ink' : 'border-line-control bg-surface text-ink-muted hover:border-ink hover:text-ink'">
                        <x-ui.icon name="pin" :size="15" />{{ $j('pin') }}
                    </button>
                @endif
                {{-- Pour qui : un menu natif, lisible au clavier et au lecteur d'écran. --}}
                <label class="relative inline-flex h-9 items-center rounded-full border border-line-control bg-surface pr-2 pl-3 text-[13px] font-semibold text-ink-muted focus-within:border-ink hover:border-ink">
                    <x-ui.icon name="users" :size="15" class="mr-1.5" />
                    <span class="sr-only">{{ $j('audience_label') }}</span>
                    <select wire:model="audience" class="appearance-none bg-transparent pr-5 text-ink focus:outline-none">
                        @foreach ($audiences as $a)
                            <option value="{{ $a->value }}">{{ $j('audiences.'.$a->value) }}</option>
                        @endforeach
                    </select>
                    <x-ui.icon name="chevron-down" :size="14" class="pointer-events-none absolute right-2" />
                </label>
                <label class="inline-flex h-9 items-center gap-1.5 rounded-full border border-line-control bg-surface px-3 text-[13px] font-semibold text-ink-muted focus-within:border-ink hover:border-ink">
                    <x-ui.icon name="bell" :size="15" />
                    <span>{{ $j('remind') }}</span>
                    <input type="date" wire:model="remindOn" min="{{ $minDate }}" class="w-[8.5rem] bg-transparent text-ink focus:outline-none" aria-label="{{ $j('remind_label') }}">
                </label>
                <button type="submit" class="ng-press ml-auto inline-flex h-9 items-center gap-1.5 rounded-sm bg-chrome px-3.5 text-sm font-bold text-on-chrome hover:bg-[#3a3a37]" wire:loading.attr="disabled" wire:target="addNote">
                    <x-ui.icon name="plus" :size="16" />{{ $j('add') }}
                </button>
            </div>
        </form>
    @endif

    @error('journal')<p role="alert" class="mx-4 mt-3 rounded-sm bg-danger-soft px-3 py-2 text-sm font-semibold text-danger sm:mx-5">{{ $message }}</p>@enderror

    @if ($rows === [])
        <p class="px-5 py-8 text-center text-sm text-ink-muted">{{ $j('empty') }}</p>
    @else
        <ol class="px-2 py-2 sm:px-3">
            @php $lastDay = null; @endphp
            @foreach ($rows as $row)
                @php
                    $local = $row['at']->setTimezone($tz);
                    $day = $local->toDateString();
                    $note = $row['note'];
                @endphp
                @if ($day !== $lastDay)
                    <li class="px-2 pt-3 pb-1 text-[12px] font-bold uppercase tracking-[.05em] text-ink-muted first:pt-1" aria-hidden="true">
                        @if ($local->isSameDay($today)){{ $j('today') }}@elseif ($local->isSameDay($today->subDay())){{ $j('yesterday') }}@else{{ $local->settings(['locale' => $locale])->isoFormat($local->year === $today->year ? 'dddd D MMMM' : 'D MMMM YYYY') }}@endif
                    </li>
                    @php $lastDay = $day; @endphp
                @endif
                <li wire:key="j-{{ $loop->index }}-{{ $row['at']->getTimestamp() }}" class="group grid grid-cols-[2rem_minmax(0,1fr)_auto] items-start gap-2 rounded-sm px-2 py-2 hover:bg-surface-sunken/60 sm:grid-cols-[3rem_2rem_minmax(0,1fr)_auto]">
                    <span class="hidden pt-1.5 text-[13px] tabular-nums text-ink-muted sm:block">{{ $local->format('H:i') }}</span>
                    <span class="flex size-8 items-center justify-center rounded-full {{ $note && $note->isPinned() ? 'bg-brand text-on-brand' : ($tones[$row['kind']] ?? $tones['record']) }}" aria-hidden="true">
                        <x-ui.icon :name="$row['icon']" :size="16" />
                    </span>
                    <span class="min-w-0 pt-0.5">
                        @if ($row['url'])
                            <a href="{{ $row['url'] }}" wire:navigate class="font-semibold hover:underline">{{ $row['text'] }}</a>
                        @else
                            <span @class(['block whitespace-pre-line break-words', 'font-semibold' => ! $note, 'text-[15px]' => (bool) $note])>{{ $row['text'] }}</span>
                        @endif
                        <span class="block text-[13px] text-ink-muted">
                            <span class="tabular-nums sm:hidden">{{ $local->format('H:i') }} · </span>
                            @if ($note && $note->isPinned())<span class="font-semibold text-brand-ink">{{ $j('pinned') }}</span> · @endif
                            {{ $row['who'] ?? $j('nobody') }}@if ($row['detail']) · {{ $row['detail'] }}@endif
                        </span>
                    </span>
                    <span class="flex gap-0.5 opacity-100 sm:opacity-0 sm:group-hover:opacity-100 sm:focus-within:opacity-100">
                        @if ($note && ! $archived)
                            @if ($note->isReminder() && $note->done_at === null)
                                <button type="button" wire:click="completeReminder('{{ $note->public_id }}')" class="ng-press flex size-9 items-center justify-center rounded-sm text-ink-muted hover:bg-surface hover:text-success"
                                        aria-label="{{ $j('mark_done') }}" title="{{ $j('mark_done') }}"><x-ui.icon name="check" :size="16" /></button>
                            @endif
                            @if ($canPin)
                                <button type="button" wire:click="togglePin('{{ $note->public_id }}')" class="ng-press flex size-9 items-center justify-center rounded-sm text-ink-muted hover:bg-surface hover:text-brand-ink"
                                        aria-label="{{ $note->isPinned() ? $j('unpin') : $j('pin_it') }}" title="{{ $note->isPinned() ? $j('unpin') : $j('pin_it') }}"><x-ui.icon name="pin" :size="16" /></button>
                            @endif
                            @if ($canModerate || ($me !== null && $note->created_by === $me && $note->created_at->isToday()))
                                <button type="button" wire:click="deleteNote('{{ $note->public_id }}')" wire:confirm="{{ $j('delete_confirm') }}" class="ng-press flex size-9 items-center justify-center rounded-sm text-ink-muted hover:bg-surface hover:text-danger"
                                        aria-label="{{ $j('delete') }}" title="{{ $j('delete') }}"><x-ui.icon name="trash-2" :size="16" /></button>
                            @endif
                        @endif
                    </span>
                </li>
            @endforeach
        </ol>
        @if ($hasMore)
            <div class="border-t border-line px-4 py-2.5 text-center">
                <button type="button" wire:click="more" class="ng-press inline-flex h-9 items-center rounded-sm px-3 text-sm font-semibold text-brand-ink hover:bg-surface-sunken">{{ $j('more') }}</button>
            </div>
        @endif
    @endif
</section>
