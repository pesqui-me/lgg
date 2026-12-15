{{-- Réglages › Reprendre des abonnements (direction) : fichier, formules, homonymes, reprise par paquets, rapport. --}}
@use('App\Modules\Entitlements\Enums\ImportColumn')
@use('App\Modules\Entitlements\Enums\ImportRowOutcome')
@use('App\Modules\Entitlements\Models\EntitlementImport')
@use('App\Modules\Entitlements\Models\EntitlementImportRow')
@use('App\Modules\Entitlements\Queries\EntitlementImports')
@use('App\Modules\Entitlements\Support\ImportLine')
@use('App\Modules\Entitlements\Support\ImportReport')
@use('Carbon\CarbonImmutable')
@php
    $t = fn (string $key, array $replace = []): string => __('entitlements::entitlements.import.'.$key, $replace);
    $tc = fn (string $key, int $count, array $replace = []): string => trans_choice('entitlements::entitlements.import.'.$key, $count, $replace + ['count' => number_format($count, 0, ',', ' ')]);
    $n = fn (int $value): string => number_format($value, 0, ',', ' ');
    $locale = app()->getLocale();
    $day = fn (CarbonImmutable $date): string => $date->settings(['locale' => $locale])->isoFormat('D MMM YYYY');
    $state = $import === null ? 'file' : ($import->finished_at !== null ? 'done' : ($import->started_at !== null ? 'paused' : 'check'));
    $card = 'rounded-md border border-line bg-surface';
@endphp
<div class="grid max-w-[1080px] gap-6" x-data="ngImport()" data-csrf="{{ csrf_token() }}" data-step-url="{{ $import !== null ? route('settings.entitlements-import.step', $import) : '' }}">
    <header class="grid gap-1">
        <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ $t('title') }}</h1>
        <p class="max-w-[66ch] text-ink-muted">{{ $t('intro') }}</p>
    </header>

    @if ($state === 'file')
        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] lg:items-start">
            <section aria-labelledby="imp-file" class="{{ $card }} grid gap-4 p-4 sm:p-6">
                <h2 id="imp-file" class="text-xl font-bold leading-tight">{{ $t('file.title') }}</h2>
                @if ($pickBranch)
                    <label class="grid gap-1.5 sm:max-w-sm">
                        <span class="text-sm font-semibold">{{ $t('file.branch') }}</span>
                        <select wire:model.live="branchId" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-[15px] font-medium">
                            @foreach ($branches as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        <span class="text-[13px] text-ink-muted">{{ $t('file.branch_hint') }}</span>
                    </label>
                @elseif ($branchName !== '')
                    <p class="flex items-center gap-2 text-[15px]"><x-ui.icon name="building" :size="18" class="text-ink-muted" />{!! $t('file.for_branch', ['branch' => '<strong>'.e($branchName).'</strong>']) !!}</p>
                @endif
                <label x-on:dragover.prevent="dragging = true" x-on:dragleave.prevent="dragging = false" x-on:drop="dragging = false"
                       x-bind:class="dragging ? 'border-ink bg-surface-sunken' : 'border-line-control'"
                       class="relative grid min-h-52 cursor-pointer place-items-center rounded-md border-2 border-dashed p-6 text-center transition-colors hover:border-ink hover:bg-surface-sunken focus-within:border-ink">
                    <input type="file" wire:model="file" accept=".xlsx,.csv,.txt,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                           class="absolute inset-0 cursor-pointer opacity-0" aria-describedby="imp-file-hint">
                    <span class="grid justify-items-center gap-3" wire:loading.remove wire:target="file">
                        <span class="grid size-14 place-items-center rounded-full bg-brand-soft text-ink"><x-ui.icon name="file-spreadsheet" :size="28" /></span>
                        <span class="text-lg font-bold">
                            <span class="pointer-coarse:hidden">{{ $t('file.drop') }}</span>
                            <span class="hidden pointer-coarse:inline">{{ $t('file.pick') }}</span>
                        </span>
                        <span id="imp-file-hint" class="text-[15px] text-ink-muted">{{ $t('file.hint') }}</span>
                    </span>
                    <span class="hidden items-center gap-3 text-[17px] font-semibold" wire:loading.flex wire:target="file">
                        <x-ui.icon name="loader-circle" :size="22" class="animate-spin" />{{ $t('file.reading') }}
                    </span>
                </label>
                @error('file')
                    <p role="alert" class="flex items-start gap-2 rounded-sm bg-danger-soft px-3.5 py-3 text-[15px] font-semibold text-danger">
                        <x-ui.icon name="circle-alert" :size="18" class="mt-0.5" />{{ $message }}
                    </p>
                @enderror
                <ol class="grid gap-3 border-t border-line pt-4 sm:grid-cols-3">
                    @foreach (['one', 'two', 'three'] as $i => $step)
                        <li class="flex gap-3">
                            <span class="grid size-7 shrink-0 place-items-center rounded-full bg-surface-sunken text-[14px] font-bold tabular-nums">{{ $i + 1 }}</span>
                            <span class="grid gap-0.5">
                                <span class="font-semibold leading-snug">{{ $t('steps.'.$step) }}</span>
                                <span class="text-[13px] text-ink-muted">{{ $t('steps.'.$step.'_hint') }}</span>
                            </span>
                        </li>
                    @endforeach
                </ol>
            </section>

            <aside class="grid grid-cols-1 gap-6">
                <section aria-labelledby="imp-format" class="{{ $card }} grid gap-3 p-4 sm:p-5">
                    <h2 id="imp-format" class="text-lg font-bold leading-tight">{{ $t('format.title') }}</h2>
                    <ul class="grid gap-2 text-[15px]">
                        @foreach (['exports', 'clients', 'ended', 'money'] as $tip)
                            <li class="flex gap-2"><x-ui.icon name="check" :size="18" :stroke="2" class="mt-0.5 shrink-0 text-success" /><span>{{ $t('format.'.$tip) }}</span></li>
                        @endforeach
                    </ul>
                    @can('clients.import')
                        <a href="{{ route('settings.clients-import') }}" wire:navigate class="justify-self-start text-[14px] font-semibold underline underline-offset-2">{{ $t('format.clients_link') }}</a>
                    @endcan
                    <p class="text-[13px] text-ink-muted">{{ $t('format.columns', ['list' => implode(', ', array_map(fn (ImportColumn $c): string => __('entitlements::entitlements.import.fields.'.$c->value), ImportColumn::template()))]) }}</p>
                    <x-ui.button variant="secondary" :href="route('settings.entitlements-import.template')" class="justify-self-start">
                        <x-ui.icon name="download" :size="18" />{{ $t('format.template') }}
                    </x-ui.button>
                </section>

                @if ($recent->isNotEmpty())
                    <section aria-labelledby="imp-recent" class="{{ $card }} grid gap-2 p-4 sm:p-5">
                        <h2 id="imp-recent" class="text-lg font-bold leading-tight">{{ $t('recent.title') }}</h2>
                        <ul class="grid divide-y divide-line">
                            @foreach ($recent as $past)
                                @php $pastCounts = EntitlementImports::counts($past); @endphp
                                <li wire:key="recent-{{ $past->public_id }}" class="grid gap-0.5 py-2.5">
                                    <span class="truncate font-semibold">{{ $past->file_name }}</span>
                                    <span class="text-[13px] text-ink-muted">
                                        {{ $past->created_at->settings(['locale' => $locale])->isoFormat('D MMM YYYY') }} · {{ $branches[$past->branch_id] ?? '' }} ·
                                        {{ $past->finished_at === null ? $t('recent.open') : $tc('recent.result', $pastCounts['imported']) }}
                                    </span>
                                    @if ($past->finished_at !== null)
                                        <a href="{{ route('settings.entitlements-import.report', $past) }}" class="justify-self-start text-[13px] font-semibold underline underline-offset-2">{{ $t('recent.report') }}</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        <p class="text-[13px] text-ink-muted">{{ $t('recent.kept', ['days' => EntitlementImport::KEEP_DAYS]) }}</p>
                    </section>
                @endif
            </aside>
        </div>
    @else
        @php
            $imported = $counts['imported'];
            $notTaken = $counts['error'] + $counts['choose'];
            $readyRows = $counts['ready'];
            $creates = $readyRows - $pauses;
            $offersById = collect($catalog)->keyBy('publicId');
            $tiles = $state === 'done'
                ? [
                    ['ready', $imported, 'tiles.imported', 'text-success', 'circle-check'],
                    ['error', $notTaken, 'tiles.not_taken', 'text-danger', 'circle-x'],
                    ['ignored', $counts['ignored'], 'tiles.ignored', 'text-ink-muted', 'archive'],
                    ['warned', $warned, 'tiles.warned', 'text-warning', 'circle-alert'],
                ]
                : array_values(array_filter([
                    ['ready', $readyRows + $imported, 'tiles.ready', 'text-success', 'circle-check'],
                    $counts['choose'] > 0 || $tab === 'choose' ? ['choose', $counts['choose'], 'tiles.choose', 'text-ink', 'users'] : null,
                    ['error', $counts['error'], 'tiles.error', 'text-danger', 'circle-x'],
                    ['ignored', $counts['ignored'], 'tiles.ignored', 'text-ink-muted', 'archive'],
                    ['warned', $warned, 'tiles.warned', 'text-warning', 'circle-alert'],
                ]));
            $blocked = $unmapped > 0 || $missing !== [];
        @endphp

        {{-- En-tête du fichier (ou du résultat) --}}
        <section class="{{ $card }} flex flex-wrap items-center gap-x-5 gap-y-3 p-4 sm:p-5">
            @if ($state === 'done')
                <span class="grid size-12 shrink-0 place-items-center rounded-full bg-success-soft text-success"><x-ui.icon name="check" :size="26" :stroke="2.25" /></span>
                <div class="min-w-0 grow basis-56">
                    <h2 class="text-xl font-bold leading-tight">{{ $t('done.title') }}</h2>
                    <p class="text-[15px] text-ink-muted">{{ $tc('done.summary', $imported, ['branch' => $branchName]) }}</p>
                    @if ($notTaken > 0)
                        <p class="text-[15px] text-ink-muted">{{ $tc('done.left', $notTaken) }}</p>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2.5">
                    @if ($notTaken + $warned + $counts['ignored'] > 0)
                        <x-ui.button variant="dark" :href="route('settings.entitlements-import.report', $import)"><x-ui.icon name="download" :size="18" />{{ $t('done.report') }}</x-ui.button>
                    @endif
                    <x-ui.button variant="secondary" :href="route('entitlements.renewals')" wire:navigate><x-ui.icon name="calendar-clock" :size="18" />{{ $t('done.renewals') }}</x-ui.button>
                    <x-ui.button variant="ghost" wire:click="again"><x-ui.icon name="upload" :size="18" />{{ $t('done.again') }}</x-ui.button>
                </div>
            @else
                <span class="grid size-12 shrink-0 place-items-center rounded-sm bg-surface-sunken"><x-ui.icon name="file-spreadsheet" :size="24" /></span>
                <div class="min-w-0 grow basis-56">
                    <h2 class="truncate text-xl font-bold leading-tight">{{ $import->file_name }}</h2>
                    <p class="text-[15px] text-ink-muted">{{ $tc('check.lines', array_sum($counts), ['branch' => $branchName]) }}</p>
                </div>
                @if ($state === 'check')
                    <x-ui.button variant="ghost" wire:click="cancel" x-bind:disabled="running"><x-ui.icon name="x" :size="18" />{{ $t('check.other_file') }}</x-ui.button>
                @endif
            @endif
        </section>

        {{-- Reprise interrompue (onglet fermé, coupure) : on continue ou on s'arrête là. --}}
        @if ($state === 'paused')
            <section x-show="!running" role="status" class="{{ $card }} grid gap-3 border-warning p-4 sm:p-5">
                <p class="flex items-start gap-2 text-[17px] font-bold"><x-ui.icon name="pause" :size="20" class="mt-0.5" />{{ $t('paused.title', ['done' => $n($actionable - $readyRows), 'total' => $n($actionable)]) }}</p>
                <p class="text-[15px] text-ink-muted">{{ $t('paused.body') }}</p>
                <div class="flex flex-wrap gap-2.5">
                    <x-ui.button x-on:click="run()"><x-ui.icon name="refresh-cw" :size="18" />{{ $t('paused.resume') }}</x-ui.button>
                    <x-ui.button variant="secondary" wire:click="cancel">{{ $t('paused.stop') }}</x-ui.button>
                </div>
            </section>
        @endif

        {{-- Décompte : chaque tuile ouvre ses lignes. --}}
        <div role="tablist" aria-label="{{ $t('tiles.label') }}" @class(['grid grid-cols-2 gap-3', 'md:grid-cols-4' => count($tiles) === 4, 'md:grid-cols-5' => count($tiles) === 5])>
            @foreach ($tiles as [$key, $value, $label, $tone, $icon])
                <button type="button" role="tab" wire:key="tile-{{ $key }}" wire:click="show('{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                        @class([
                            'ng-press grid content-between gap-1 rounded-md border bg-surface p-3.5 text-left sm:p-4',
                            'col-span-2 md:col-span-1' => $loop->last && count($tiles) % 2 === 1,
                            'border-ink shadow-[inset_0_0_0_1px_var(--color-ink)]' => $tab === $key,
                            'border-line hover:border-ink' => $tab !== $key,
                        ])>
                    <span class="flex items-center gap-2 text-[14px] font-semibold {{ $tone }}"><x-ui.icon :name="$icon" :size="18" />{{ $t($label) }}</span>
                    <span class="text-[34px] font-extrabold leading-none tabular-nums ng-condensed {{ $value === 0 ? 'text-ink-muted' : '' }}">{{ $n($value) }}</span>
                </button>
            @endforeach
        </div>

        @if ($state === 'check')
            @if ($missing !== [])
                <p role="alert" class="flex items-start gap-2 rounded-sm bg-danger-soft px-3.5 py-3 text-[15px] font-semibold text-danger">
                    <x-ui.icon name="circle-alert" :size="18" class="mt-0.5 shrink-0" />{{ $t('columns.missing', ['list' => implode(', ', array_map(fn (string $m): string => $t('columns.need.'.$m), $missing))]) }}
                </p>
            @endif

            {{-- Formules du fichier : la formule NOGYM de chacune (proposée, modifiable), ou « ne pas reprendre ». --}}
            @if ($labels !== [])
                <section aria-labelledby="imp-offers" class="{{ $card }} grid">
                    <div class="flex flex-wrap items-start gap-x-4 gap-y-1 p-4 sm:px-5">
                        <div class="min-w-0 grow basis-64">
                            <h2 id="imp-offers" class="text-lg font-bold leading-tight">{{ $t('offers.title') }}</h2>
                            <p class="text-[14px] text-ink-muted">{{ $t('offers.hint') }}</p>
                        </div>
                        @if ($unmapped > 0)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-danger-soft px-3 py-1 text-[14px] font-semibold text-danger"><x-ui.icon name="circle-alert" :size="16" />{{ $tc('offers.unmapped', $unmapped) }}</span>
                        @else
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-success-soft px-3 py-1 text-[14px] font-semibold text-success"><x-ui.icon name="check" :size="16" />{{ $t('offers.all_set') }}</span>
                        @endif
                    </div>
                    @error('offers')
                        <p role="alert" class="mx-4 mb-3 rounded-sm bg-danger-soft px-3.5 py-3 text-[15px] font-semibold text-danger sm:mx-5">{{ $message }}</p>
                    @enderror
                    <ul class="grid divide-y divide-line border-t border-line">
                        @foreach ($labels as $label)
                            @php
                                $choice = $label['choice'];
                                $chosenOffer = $choice !== null && $choice !== EntitlementImport::SKIP ? $offersById->get($choice) : null;
                            @endphp
                            <li wire:key="offer-{{ md5($label['key']) }}" class="grid gap-2 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,20rem)] sm:items-center sm:px-5">
                                <div class="min-w-0">
                                    <p class="truncate font-semibold">{{ $label['label'] }}</p>
                                    <p class="text-[13px] text-ink-muted">{{ $tc('offers.rows', $label['rows']) }}</p>
                                </div>
                                <label class="flex items-center gap-2">
                                    <span class="sr-only">{{ $t('offers.for', ['label' => $label['label']]) }}</span>
                                    <x-ui.icon name="arrow-right" :size="16" class="hidden shrink-0 text-ink-muted sm:block" />
                                    <select wire:change="mapOffer(@js($label['label']), $event.target.value)" wire:loading.attr="disabled" wire:target="mapOffer"
                                            @class([
                                                'h-11 min-w-0 flex-1 rounded-sm border bg-surface px-3 text-[15px] font-medium',
                                                'border-danger text-danger' => $choice === null,
                                                'border-line-control text-ink-muted' => $choice === EntitlementImport::SKIP,
                                                'border-ink' => $chosenOffer !== null,
                                            ])>
                                        @if ($choice === null)
                                            <option value="" selected disabled>{{ $t('offers.pick') }}</option>
                                        @endif
                                        @foreach ($catalog as $offer)
                                            <option value="{{ $offer->publicId }}" @selected($choice === $offer->publicId)>{{ $offer->name }}</option>
                                        @endforeach
                                        <option value="{{ EntitlementImport::SKIP }}" @selected($choice === EntitlementImport::SKIP)>{{ $t('offers.skip') }}</option>
                                    </select>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            {{-- Colonnes : reconnues d'office, modifiables. --}}
            <section x-data="{ open: @js($missing !== []) }" class="{{ $card }} grid">
                <button type="button" x-on:click="open = !open" x-bind:aria-expanded="open" aria-controls="imp-columns"
                        class="ng-press flex items-center gap-3 rounded-md p-4 text-left sm:px-5">
                    <x-ui.icon name="sliders-horizontal" :size="20" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-bold">{{ $t('columns.title') }}</span>
                        <span class="block text-[14px] text-ink-muted">{{ $t('columns.summary', ['mapped' => count($import->mapping), 'total' => count($import->headers)]) }}</span>
                    </span>
                    <x-ui.icon name="chevron-down" :size="20" class="transition-transform" x-bind:class="open && 'rotate-180'" />
                </button>
                <div id="imp-columns" x-show="open" x-transition.opacity.duration.150ms x-cloak class="border-t border-line">
                    <ul class="grid divide-y divide-line">
                        @foreach ($import->headers as $column => $header)
                            @php $current = array_search($column, $import->mapping, true); @endphp
                            <li wire:key="col-{{ $column }}" class="grid gap-2 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_15rem] sm:items-center sm:px-5">
                                <div class="min-w-0">
                                    <p class="truncate font-semibold">{{ $header !== '' ? $header : $t('columns.untitled', ['n' => $column + 1]) }}</p>
                                    <p class="truncate text-[13px] text-ink-muted">{{ ($samples[$column] ?? []) === [] ? $t('columns.empty') : implode(' · ', $samples[$column]) }}</p>
                                </div>
                                <label class="flex items-center gap-2">
                                    <span class="sr-only">{{ $t('columns.field_for', ['column' => $header]) }}</span>
                                    <x-ui.icon name="arrow-right" :size="16" class="hidden text-ink-muted sm:block" />
                                    <select wire:change="assign({{ $column }}, $event.target.value)" wire:loading.attr="disabled" wire:target="assign"
                                            @class(['h-11 min-w-0 flex-1 rounded-sm border bg-surface px-3 text-[15px] font-medium', 'border-ink' => $current !== false, 'border-line-control text-ink-muted' => $current === false])>
                                        <option value="" @selected($current === false)>{{ $t('columns.ignore') }}</option>
                                        @foreach ($columns as $field)
                                            <option value="{{ $field->value }}" @selected($current === $field->value)>{{ __('entitlements::entitlements.import.fields.'.$field->value) }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif

        {{-- Les lignes de la tuile choisie --}}
        <section aria-labelledby="imp-rows" class="{{ $card }} grid grid-cols-1" wire:loading.class="opacity-60" wire:target="show, assign, mapOffer, choose">
            <h2 id="imp-rows" class="sr-only">{{ $t('rows.title') }}</h2>
            @if ($tab === 'choose' && $state === 'check' && $rows->isNotEmpty())
                <p class="flex items-start gap-2 border-b border-line px-4 py-3 text-[15px] sm:px-5"><x-ui.icon name="info" :size="18" class="mt-0.5 shrink-0 text-ink-muted" />{{ $t('rows.choose_hint') }}</p>
            @endif
            @error('choose')
                <p role="alert" class="m-4 rounded-sm bg-danger-soft px-3.5 py-3 text-[15px] font-semibold text-danger">{{ $message }}</p>
            @enderror
            @if ($rows->isEmpty())
                <p class="p-6 text-center text-ink-muted">{{ $t('rows.empty.'.$tab) }}</p>
            @else
                <div class="hidden grid-cols-[3.5rem_minmax(0,1.15fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1.25fr)] gap-3 border-b border-line px-4 py-2.5 text-[13px] font-semibold text-ink-muted sm:px-5 lg:grid" aria-hidden="true">
                    <span>{{ $t('rows.line') }}</span><span>{{ $t('rows.client') }}</span><span>{{ $t('rows.offer') }}</span><span>{{ $t('rows.dates') }}</span><span>{{ $t('rows.what') }}</span>
                </div>
                <ul class="grid divide-y divide-line">
                    @foreach ($rows as $row)
                        @php
                            $line = ImportLine::read($row->cells, $import->mapping);
                            $person = $row->person_id !== null ? ($people[$row->person_id] ?? null) : null;
                            $choice = $import->offers[ImportLine::offerKey($line->offer)] ?? null;
                            $nogym = $choice !== null ? $offersById->get($choice) : null;
                            $who = $line->name !== '' ? $line->name : ($line->code !== '' ? $line->code : $line->phone);
                        @endphp
                        <li wire:key="row-{{ $row->id }}" class="grid gap-x-3 gap-y-1.5 px-4 py-3 text-[15px] sm:px-5 lg:grid-cols-[3.5rem_minmax(0,1.15fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1.25fr)]">
                            <span class="text-[13px] tabular-nums text-ink-muted lg:pt-0.5 lg:text-[15px]"><span class="lg:sr-only">{{ $t('rows.line') }} </span>{{ $row->line }}</span>
                            <div class="min-w-0">
                                <p class="truncate font-semibold">{{ $who !== '' ? $who : '—' }}</p>
                                @if ($person !== null)
                                    <a href="{{ route('clients.show', $person->publicId) }}" wire:navigate class="block truncate text-[13px] text-ink-muted underline underline-offset-2 hover:text-ink">{{ $person->code }} · {{ $person->name }}</a>
                                @elseif ($line->code !== '' && $line->name !== '')
                                    <p class="truncate text-[13px] text-ink-muted">{{ $line->code }}</p>
                                @endif
                            </div>
                            <div class="min-w-0">
                                <p class="truncate">{{ $line->offer !== '' ? $line->offer : '—' }}</p>
                                @if ($nogym !== null)
                                    <p class="flex items-center gap-1 truncate text-[13px] text-ink-muted"><x-ui.icon name="arrow-right" :size="13" class="shrink-0" />{{ $nogym->name }}</p>
                                @endif
                            </div>
                            <div class="min-w-0 text-ink-muted">
                                @if ($line->startsOn instanceof CarbonImmutable)
                                    <p class="text-ink">{{ $day($line->startsOn) }}@if ($line->endsOn instanceof CarbonImmutable) → {{ $day($line->endsOn) }}@endif</p>
                                @else
                                    <p>—</p>
                                @endif
                                @if (is_int($line->sessions))
                                    <p class="text-[13px]">{{ $tc('rows.sessions', $line->sessions) }}</p>
                                @endif
                                @if ($line->pausedFrom instanceof CarbonImmutable && $line->resumesOn instanceof CarbonImmutable && $line->resumesOn->gt($line->pausedFrom))
                                    <p class="flex items-center gap-1 text-[13px]"><x-ui.icon name="pause" :size="13" class="shrink-0" />{{ $t('rows.pause', ['from' => $day($line->pausedFrom), 'to' => $day($line->resumesOn->subDay())]) }}</p>
                                @endif
                            </div>
                            <div class="min-w-0">
                                @if ($row->outcome === ImportRowOutcome::Imported)
                                    <p class="flex items-center gap-1.5 font-semibold text-success"><x-ui.icon name="check" :size="16" :stroke="2.25" />{{ $row->action === EntitlementImportRow::PAUSE ? $t('rows.paused_done') : $t('rows.imported') }}</p>
                                @elseif ($row->outcome === ImportRowOutcome::Ready)
                                    <p class="text-success">{{ $row->action === EntitlementImportRow::PAUSE ? $t('rows.will_pause') : $t('rows.ready') }}</p>
                                @elseif ($row->outcome === ImportRowOutcome::Choose)
                                    <p class="font-semibold">{{ $tc('rows.homonyms', count($row->candidates ?? [])) }}</p>
                                @elseif ($row->problem !== null)
                                    <p @class(['font-semibold text-danger' => $row->outcome === ImportRowOutcome::Error, 'text-ink-muted' => $row->outcome === ImportRowOutcome::Ignored])>{{ ImportReport::problem($row->problem, $row->detail) }}</p>
                                @endif
                                @foreach ($row->warnings ?? [] as $warning)
                                    <p class="mt-0.5 flex items-start gap-1.5 text-[13px] text-warning"><x-ui.icon name="circle-alert" :size="14" class="mt-0.5 shrink-0" />{{ __('entitlements::entitlements.import.warnings.'.$warning) }}</p>
                                @endforeach
                            </div>
                            @if ($row->outcome === ImportRowOutcome::Choose && $state === 'check')
                                <div role="radiogroup" aria-label="{{ $t('rows.choose_for', ['name' => $who]) }}" class="grid gap-2 sm:grid-cols-2 lg:col-span-4 lg:col-start-2 xl:grid-cols-3">
                                    @foreach ($row->candidates ?? [] as $candidateId)
                                        @php $candidate = $people[$candidateId] ?? null; @endphp
                                        @if ($candidate !== null)
                                            <button type="button" role="radio" aria-checked="false" wire:key="cand-{{ $row->id }}-{{ $candidateId }}"
                                                    wire:click="choose({{ $row->id }}, {{ $candidateId }})" wire:loading.attr="disabled" wire:target="choose"
                                                    class="ng-press grid gap-0.5 rounded-sm border border-line-control p-3 text-left hover:border-ink">
                                                <span class="flex items-center gap-2 font-semibold"><span class="size-4 shrink-0 rounded-full border-2 border-line-control"></span><span class="truncate">{{ $candidate->name }}</span></span>
                                                <span class="truncate pl-6 text-[13px] text-ink-muted">{{ implode(' · ', array_filter([$candidate->code, $phones[$candidateId] ?? ''])) }}</span>
                                                @if ($candidate->since !== null)
                                                    <span class="truncate pl-6 text-[13px] text-ink-muted">{{ $t('rows.since', ['date' => $candidate->since->settings(['locale' => $locale])->isoFormat('D MMM YYYY')]) }}</span>
                                                @endif
                                            </button>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($rows->count() >= EntitlementImports::PAGE)
                    <p class="border-t border-line px-4 py-3 text-[14px] text-ink-muted sm:px-5">{{ $t('rows.more', ['count' => EntitlementImports::PAGE]) }}</p>
                @endif
            @endif
        </section>

        {{-- Barre d'action (vérification) ou progression (reprise en cours) --}}
        @if ($state === 'check' || $state === 'paused')
            <div class="sticky bottom-3 z-10 flex flex-wrap items-center gap-3 rounded-md border border-line bg-surface p-3.5 shadow-sheet sm:p-4"
                 @if ($state === 'paused') x-show="running || failed" x-cloak @endif>
                {{-- x-show, pas x-if : le serveur doit pouvoir mettre à jour ce qui est affiché (formule choisie, homonyme). --}}
                <div x-show="running || failed" x-cloak class="grid flex-1 gap-2" role="status" aria-live="polite">
                    <div class="flex items-baseline justify-between gap-3">
                        <p class="font-bold" x-text="failed ? @js($t('run.failed')) : @js($t('run.running'))"></p>
                        <p class="tabular-nums text-[15px] text-ink-muted" x-text="`${done.toLocaleString()} / ${total.toLocaleString()}`"></p>
                    </div>
                    <div class="h-2.5 overflow-hidden rounded-full bg-surface-sunken">
                        <div class="h-full rounded-full bg-brand transition-[width] duration-300" x-bind:style="`width: ${total ? Math.round(done * 100 / total) : 0}%`"></div>
                    </div>
                    <p class="text-[13px] text-ink-muted" x-show="!failed">{{ $t('run.keep_open') }}</p>
                    <x-ui.button x-show="failed" x-on:click="run()" class="justify-self-start"><x-ui.icon name="refresh-cw" :size="18" />{{ $t('paused.resume') }}</x-ui.button>
                </div>
                @if ($state === 'check')
                    <div x-show="!running && !failed" class="flex flex-1 flex-wrap items-center gap-3">
                        <p class="min-w-0 grow basis-60 text-[15px]">
                            @if ($unmapped > 0)
                                <span class="font-semibold text-danger">{{ $tc('check.map_first', $unmapped) }}</span>
                            @elseif ($missing !== [])
                                <span class="font-semibold text-danger">{{ $t('check.columns_first') }}</span>
                            @elseif ($readyRows === 0)
                                <span class="font-semibold text-ink-muted">{{ $t('check.nothing') }}</span>
                            @else
                                @if ($creates > 0)<span class="block font-bold">{{ $tc('check.will_create', $creates) }}</span>@endif
                                @if ($pauses > 0)<span class="block {{ $creates > 0 ? 'text-ink-muted' : 'font-bold' }}">{{ $tc('check.will_pause', $pauses) }}</span>@endif
                                @if ($notTaken > 0)<span class="block text-ink-muted">{{ $tc('check.will_skip', $notTaken) }}</span>@endif
                            @endif
                        </p>
                        <div class="flex gap-3 max-sm:w-full">
                            <x-ui.button variant="secondary" wire:click="cancel" class="max-sm:flex-1 max-sm:justify-center">{{ $t('check.cancel') }}</x-ui.button>
                            <x-ui.button x-on:click="total = {{ $readyRows }}; run()" :disabled="$readyRows === 0 || $blocked" class="h-12 whitespace-nowrap px-6 text-base max-sm:flex-[2] max-sm:justify-center max-sm:px-3">
                                <x-ui.icon name="upload" :size="20" class="max-sm:hidden" />{{ $tc('check.go', $readyRows) }}
                            </x-ui.button>
                        </div>
                    </div>
                @endif
            </div>
        @endif
    @endif
</div>
