@php
    $s = fn (string $key, array $replace = []): string => __('catalog::catalog.showcase.'.$key, $replace);
    $label = 'mb-1.5 block text-[13px] font-bold tracking-wide text-ink';
    $hint = 'mt-1.5 text-[13px] text-ink-muted';
    $field = 'w-full min-w-0 rounded-sm border border-line-control bg-surface px-3.5 text-[16px] font-medium text-ink placeholder:text-ink-muted focus:border-ink focus:outline-none';
    $pills = [
        'translated' => 'bg-success-soft text-success',
        'partial' => 'bg-warning-soft text-warning',
        'to_translate' => 'bg-surface-sunken text-ink-muted',
    ];
    $mainPitch = trim($pitch[$main] ?? '');
@endphp
<div id="panel-vitrine" role="tabpanel" aria-labelledby="tab-vitrine" class="grid grid-cols-1 items-start gap-5 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
    {{-- Accroche et points forts --}}
    <form wire:submit="save" class="min-w-0 rounded-md border border-line bg-surface">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-line px-4 py-3.5 sm:px-5">
            <x-ui.icon name="globe" :size="18" class="text-ink-muted" />
            <h2 class="text-[17px] font-extrabold">{{ $s('main_lang', ['lang' => $mainName]) }}</h2>
        </div>

        <div class="grid gap-6 px-4 py-5 sm:px-5">
            @if ($canManage)
                <div x-data="{ n: {{ mb_strlen($pitch[$main] ?? '') }} }">
                    <label for="f-pitch" class="{{ $label }}">{{ $s('pitch') }}</label>
                    <textarea id="f-pitch" rows="2" maxlength="{{ $pitchMax }}" wire:model.blur="pitch.{{ $main }}" x-on:input="n = $event.target.value.length" class="{{ $field }} py-3"></textarea>
                    <p class="{{ $hint }} flex justify-between gap-3"><span>{{ $s('pitch_hint', ['max' => $pitchMax]) }}</span><span class="tabular-nums" x-text="n + ' / {{ $pitchMax }}'">{{ mb_strlen($pitch[$main] ?? '') }} / {{ $pitchMax }}</span></p>
                </div>

                <fieldset class="grid gap-2" x-data="{ grab: null, drag: null, over: null }">
                    <legend class="{{ $label }}">
                        {{ $s('highlights') }}
                        @if (count($lines) > 1)
                            <span class="hidden font-medium text-ink-muted sm:inline">· {{ $s('highlights_drag') }}</span>
                        @endif
                    </legend>
                    @foreach ($lines as $i => $line)
                        <div wire:key="line-{{ $i }}-{{ md5($line) }}"
                             x-bind:draggable="grab === {{ $i }}"
                             x-on:dragstart="drag = {{ $i }}; $event.dataTransfer.effectAllowed = 'move'"
                             x-on:dragover.prevent="over = {{ $i }}"
                             x-on:dragleave="over === {{ $i }} && (over = null)"
                             x-on:drop.prevent="drag !== null && drag !== {{ $i }} && $wire.moveLine(drag, {{ $i }}); over = null"
                             x-on:dragend="grab = null; drag = null; over = null"
                             x-bind:class="{ 'opacity-50': drag === {{ $i }}, 'ring-2 ring-brand': over === {{ $i }} && drag !== {{ $i }} }"
                             class="flex items-center gap-1.5 rounded-sm bg-surface sm:gap-2">
                            {{-- La poignée sert à la souris ; au doigt, la flèche range. --}}
                            <span x-on:pointerdown="grab = {{ $i }}" x-on:pointerup="grab = null" aria-hidden="true"
                                  class="hidden h-11 w-7 shrink-0 cursor-grab items-center justify-center text-ink-muted active:cursor-grabbing sm:flex"><x-ui.icon name="grip-vertical" :size="18" /></span>
                            <label for="f-line-{{ $i }}" class="sr-only">{{ __('catalog::catalog.wizard.highlight_n', ['n' => $i + 1]) }}</label>
                            <input id="f-line-{{ $i }}" type="text" maxlength="{{ $lineMax }}" wire:model.blur="lines.{{ $i }}" placeholder="{{ $s('placeholder') }}"
                                   class="{{ $field }} h-11 flex-1 text-[15px]">
                            <button type="button" wire:click="moveLine({{ $i }}, {{ $i - 1 }})" @disabled($i === 0) aria-label="{{ $s('up', ['text' => $line !== '' ? $line : $i + 1]) }}"
                                    class="ng-press flex size-10 shrink-0 items-center justify-center rounded-sm text-ink-muted hover:bg-surface-sunken hover:text-ink disabled:invisible sm:size-11"><x-ui.icon name="arrow-up" :size="18" /></button>
                            <button type="button" wire:click="removeLine({{ $i }})" aria-label="{{ $s('remove', ['text' => $line !== '' ? $line : $i + 1]) }}"
                                    class="ng-press flex size-10 shrink-0 items-center justify-center rounded-sm text-ink-muted hover:bg-danger-soft hover:text-danger sm:size-11"><x-ui.icon name="x" :size="18" /></button>
                        </div>
                    @endforeach
                    @if (count($lines) < $max)
                        <button type="button" wire:click="addLine" class="ng-press inline-flex h-11 w-fit items-center gap-2 rounded-sm border border-dashed border-line-control px-3.5 text-[15px] font-semibold text-ink hover:bg-surface-sunken">
                            <x-ui.icon name="plus" :size="18" />{{ $s('add') }}
                        </button>
                    @endif
                    <p class="{{ $hint }}">{{ $s('highlights_hint', ['max' => $max]) }}</p>
                </fieldset>
            @else
                {{-- Lecture seule (gérant) : le texte tel que le client le lit, sans champs. --}}
                <div>
                    <p class="{{ $label }}">{{ $s('pitch') }}</p>
                    <p @class(['text-[16px]', 'text-ink-muted' => $mainPitch === ''])>{{ $mainPitch !== '' ? $mainPitch : $s('none') }}</p>
                </div>
                <div>
                    <p class="{{ $label }}">{{ $s('highlights') }}</p>
                    @if ($lines === [])
                        <p class="text-[16px] text-ink-muted">{{ $s('none') }}</p>
                    @else
                        <ul class="grid gap-2">
                            @foreach ($lines as $i => $line)
                                <li wire:key="read-{{ $i }}" class="flex items-start gap-2.5 text-[16px]"><x-ui.icon name="check" :size="18" :stroke="2.5" class="mt-0.5 text-brand" />{{ $line }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            {{-- Les autres langues, repliées --}}
            <section aria-labelledby="other-langs" x-data="{ open: '' }">
                <h3 id="other-langs" class="text-[13px] font-bold uppercase tracking-[.06em] text-ink-muted">{{ $s('other_langs') }}</h3>
                <ul class="mt-2 divide-y divide-line rounded-sm border border-line">
                    @foreach ($others as $other)
                        @php($code = $other['code'])
                        <li wire:key="lang-{{ $code }}">
                            <button type="button" x-on:click="open = open === '{{ $code }}' ? '' : '{{ $code }}'" x-bind:aria-expanded="open === '{{ $code }}'" aria-controls="lang-{{ $code }}"
                                    class="ng-press flex min-h-12 w-full items-center gap-3 px-3.5 py-2 text-left hover:bg-surface-sunken">
                                <span class="min-w-0 flex-1 text-[15px] font-semibold">{{ $other['name'] }}</span>
                                <span class="rounded-full px-2.5 py-0.5 text-[12px] font-bold {{ $pills[$other['state']] }}">{{ $s($other['state']) }}</span>
                                <x-ui.icon name="chevron-down" :size="18" class="text-ink-muted transition-transform" x-bind:class="open === '{{ $code }}' && 'rotate-180'" />
                            </button>
                            <div id="lang-{{ $code }}" x-show="open === '{{ $code }}'" x-cloak class="grid gap-4 border-t border-line bg-ground/50 px-3.5 py-4">
                                @if ($canManage)
                                    <div>
                                        <label for="f-pitch-{{ $code }}" class="{{ $label }}">{{ $s('pitch_in', ['lang' => $other['name']]) }}</label>
                                        <textarea id="f-pitch-{{ $code }}" rows="2" maxlength="{{ $pitchMax }}" wire:model.blur="pitch.{{ $code }}"
                                                  placeholder="{{ $pitch[$main] ?? '' }}" class="{{ $field }} py-3 text-[15px]"></textarea>
                                    </div>
                                    <div>
                                        <label for="f-lines-{{ $code }}" class="{{ $label }}">{{ $s('highlights_in', ['lang' => $other['name']]) }}</label>
                                        <textarea id="f-lines-{{ $code }}" rows="{{ max(3, count($lines)) }}" wire:model.blur="translated.{{ $code }}"
                                                  placeholder="{{ implode("\n", $lines) }}" class="{{ $field }} py-3 text-[15px] leading-7"></textarea>
                                    </div>
                                @else
                                    @php($otherPitch = trim($pitch[$code] ?? ''))
                                    @php($otherLines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $translated[$code] ?? '') ?: []))))
                                    <div>
                                        <p class="{{ $label }}">{{ $s('pitch_in', ['lang' => $other['name']]) }}</p>
                                        <p @class(['text-[15px]', 'text-ink-muted' => $otherPitch === ''])>{{ $otherPitch !== '' ? $otherPitch : $s('none') }}</p>
                                    </div>
                                    @if ($otherLines !== [])
                                        <ul class="grid gap-1.5">
                                            @foreach ($otherLines as $j => $line)
                                                <li wire:key="read-{{ $code }}-{{ $j }}" class="flex items-start gap-2.5 text-[15px]"><x-ui.icon name="check" :size="16" :stroke="2.5" class="mt-0.5 text-brand" />{{ $line }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($canManage)
                    <p class="{{ $hint }}">{{ $s('lang_hint') }}</p>
                @endif
            </section>
        </div>

        @if ($canManage)
            <div class="flex flex-wrap items-center gap-x-4 gap-y-3 border-t border-line px-4 py-3.5 sm:px-5">
                @if ($error !== '')
                    <p role="alert" class="flex min-w-0 flex-[1_1_16rem] items-center gap-2 text-[15px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="18" />{{ $error }}</p>
                @elseif ($notice !== '')
                    <p role="status" wire:key="saved-{{ md5($notice) }}" class="flex min-w-0 flex-[1_1_16rem] items-center gap-2 text-[15px] font-semibold"><x-ui.icon name="circle-check" :size="18" class="text-success" />{{ $notice }}</p>
                @endif
                <x-ui.button type="submit" class="ml-auto h-12" wire:loading.attr="disabled" wire:target="save">
                    <x-ui.icon name="check" :size="18" :stroke="2.25" />{{ $s('save') }}
                </x-ui.button>
            </div>
        @endif
    </form>

    {{-- Le lien d'achat --}}
    <aside aria-labelledby="qr-title" class="min-w-0 rounded-md border border-line bg-surface">
        <div class="flex items-center gap-3 border-b border-line px-4 py-3.5 sm:px-5">
            <x-ui.icon name="qr-code" :size="18" class="text-ink-muted" />
            <h2 id="qr-title" class="text-[17px] font-extrabold">{{ $s('qr_title') }}</h2>
        </div>
        <div class="grid gap-4 px-4 py-5 sm:px-5">
            @if ($reason !== '')
                <p class="flex items-start gap-2.5 rounded-sm bg-surface-sunken px-3.5 py-3 text-[14px] text-ink-muted">
                    <x-ui.icon name="info" :size="18" class="mt-px" />{{ $s($reason) }}
                </p>
            @else
                @if (count($clubs) > 1)
                    <div role="radiogroup" aria-label="{{ $s('club') }}" class="flex flex-wrap gap-1.5">
                        @foreach ($clubs as $id => $name)
                            <button type="button" role="radio" aria-checked="{{ $clubId === $id ? 'true' : 'false' }}" wire:click="pickClub({{ $id }})" wire:key="club-{{ $id }}"
                                    @class(['ng-press h-10 rounded-full border px-3.5 text-[14px] font-semibold', 'border-ink bg-ink text-ink-inverse' => $clubId === $id, 'border-line-control bg-surface hover:bg-surface-sunken' => $clubId !== $id])>{{ $name }}</button>
                        @endforeach
                    </div>
                @endif
                <p class="text-[14px] text-ink-muted">{{ $s('qr_text', ['club' => $clubName]) }}</p>
                <div class="grid grid-cols-1 items-start gap-4 sm:grid-cols-[auto_minmax(0,1fr)] xl:grid-cols-1 2xl:grid-cols-[auto_minmax(0,1fr)]">
                    <div wire:ignore wire:key="qr-{{ md5($url) }}" x-data x-init="ngQrInto($el, @js($url))" role="img" aria-label="{{ $s('qr_label', ['name' => $offerName, 'club' => $clubName]) }}"
                         class="size-40 rounded-sm border border-line bg-[#fff] p-2 [&>svg]:size-full"></div>
                    <div class="grid min-w-0 gap-3" x-data="{ copied: false }">
                        <code class="block rounded-sm bg-surface-sunken px-3 py-2.5 text-[14px] break-all">{{ $shortUrl }}</code>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" x-on:click="navigator.clipboard.writeText(@js($url)).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
                                    class="ng-press inline-flex h-11 items-center gap-2 rounded-sm border border-line-control bg-surface px-3.5 text-[15px] font-semibold hover:bg-surface-sunken">
                                <x-ui.icon name="copy" :size="18" x-show="!copied" /><x-ui.icon name="check" :size="18" :stroke="2" class="text-success" x-show="copied" x-cloak />
                                <span x-text="copied ? @js($s('copied')) : @js($s('copy'))">{{ $s('copy') }}</span>
                            </button>
                            <a href="{{ $posterUrl }}" target="_blank" rel="noopener"
                               class="ng-press inline-flex h-11 items-center gap-2 rounded-sm bg-chrome px-4 text-[15px] font-semibold text-on-chrome hover:bg-[#3a3a37]">
                                <x-ui.icon name="printer" :size="18" />{{ $s('poster') }}
                            </a>
                        </div>
                        <a href="{{ $url }}" target="_blank" rel="noopener" class="inline-flex w-fit items-center gap-1.5 text-[14px] font-semibold text-brand-ink hover:underline">
                            {{ $s('see_site') }}<x-ui.icon name="external-link" :size="15" />
                        </a>
                    </div>
                </div>
            @endif
        </div>
    </aside>
</div>
