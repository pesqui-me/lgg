{{-- Réglages › Importer des clients (direction) : fichier, vérification, import par paquets, rapport, photos en lot. --}}
@use('App\Modules\Clients\Enums\ImportField')
@use('App\Modules\Clients\Enums\ImportOutcome')
@use('App\Modules\Clients\Support\ImportReport')
@use('App\Modules\Clients\Support\Phone')
@php
    $t = fn (string $key, array $replace = []): string => __('clients::clients.import.'.$key, $replace);
    $n = fn (int $value): string => number_format($value, 0, ',', ' ');
    $state = $import === null ? 'file' : ($import->finished_at !== null ? 'done' : ($import->started_at !== null ? 'paused' : 'check'));
    $card = 'rounded-md border border-line bg-surface';
@endphp
<div class="grid max-w-[1080px] gap-6" x-data="ngImport()" data-csrf="{{ csrf_token() }}" data-step-url="{{ $import !== null ? route('settings.clients-import.step', $import) : '' }}">
    <header class="grid gap-1">
        <h1 class="text-[32px] font-extrabold leading-none ng-condensed">{{ $t('title') }}</h1>
        <p class="max-w-[66ch] text-ink-muted">{{ $t('intro') }}</p>
    </header>

    @if ($state === 'file')
        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] lg:items-start">
            <div class="grid grid-cols-1 gap-6">
                <section aria-labelledby="imp-file" class="{{ $card }} grid gap-4 p-4 sm:p-6">
                    <h2 id="imp-file" class="text-xl font-bold leading-tight">{{ $t('file.title') }}</h2>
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
                    @if (count($branches) > 1)
                        <label class="grid gap-1.5 sm:max-w-sm">
                            <span class="text-sm font-semibold">{{ $t('file.branch') }}</span>
                            <select wire:model="branchId" class="h-11 rounded-sm border border-line-control bg-surface px-3 text-[15px] font-medium">
                                @foreach ($branches as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                            <span class="text-[13px] text-ink-muted">{{ $t('file.branch_hint') }}</span>
                        </label>
                    @endif
                </section>

                @include('clients::livewire.partials.import-photos')
            </div>

            <aside class="grid grid-cols-1 gap-6">
                <section aria-labelledby="imp-format" class="{{ $card }} grid gap-3 p-4 sm:p-5">
                    <h2 id="imp-format" class="text-lg font-bold leading-tight">{{ $t('format.title') }}</h2>
                    <ul class="grid gap-2 text-[15px]">
                        @foreach (['row', 'header', 'dates', 'phones'] as $tip)
                            <li class="flex gap-2"><x-ui.icon name="check" :size="18" :stroke="2" class="mt-0.5 text-success" /><span>{{ $t('format.'.$tip) }}</span></li>
                        @endforeach
                    </ul>
                    <p class="text-[13px] text-ink-muted">{{ $t('format.columns', ['list' => implode(', ', array_map(fn (ImportField $f): string => __('clients::clients.import.fields.'.$f->value), ImportField::template()))]) }}</p>
                    <x-ui.button variant="secondary" :href="route('settings.clients-import.template')" class="justify-self-start">
                        <x-ui.icon name="download" :size="18" />{{ $t('format.template') }}
                    </x-ui.button>
                </section>

                @if ($recent->isNotEmpty())
                    <section aria-labelledby="imp-recent" class="{{ $card }} grid gap-2 p-4 sm:p-5">
                        <h2 id="imp-recent" class="text-lg font-bold leading-tight">{{ $t('recent.title') }}</h2>
                        <ul class="grid divide-y divide-line">
                            @foreach ($recent as $past)
                                @php $pastCounts = \App\Modules\Clients\Queries\ClientImports::counts($past); @endphp
                                <li wire:key="recent-{{ $past->public_id }}" class="grid gap-0.5 py-2.5">
                                    <span class="truncate font-semibold">{{ $past->file_name }}</span>
                                    <span class="text-[13px] text-ink-muted">
                                        {{ $past->created_at->settings(['locale' => app()->getLocale()])->isoFormat('D MMM YYYY') }} ·
                                        {{ $past->finished_at === null ? $t('recent.open') : $t('recent.result', ['created' => $n($pastCounts['created']), 'left' => $n($pastCounts['error'] + $pastCounts['skipped'])]) }}
                                    </span>
                                    @if ($past->finished_at !== null)
                                        <a href="{{ route('settings.clients-import.report', $past) }}" class="justify-self-start text-[13px] font-semibold underline underline-offset-2">{{ $t('recent.report') }}</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        <p class="text-[13px] text-ink-muted">{{ $t('recent.kept', ['days' => \App\Modules\Clients\Models\ClientImport::KEEP_DAYS]) }}</p>
                    </section>
                @endif
            </aside>
        </div>
    @else
        @php
            $created = $counts['created'];
            $completed = $counts['completed'];
            $left = $counts['error'] + $counts['skipped'];
            $readyRows = $counts['ready'];
            $dupRows = $counts['duplicate'];
            $completeMode = $import->duplicates->value === 'complete';
            $toImport = $readyRows + ($completeMode ? $dupRows : 0);
            $tiles = $state === 'done'
                ? [
                    ['ready', $created, 'tiles.created', 'success', 'user-plus'],
                    ['duplicate', $completed, 'tiles.completed', 'neutral', 'pencil'],
                    ['error', $left, 'tiles.left', 'danger', 'circle-x'],
                    ['warned', $warned, 'tiles.warned', 'warning', 'circle-alert'],
                ]
                : [
                    ['ready', $readyRows, 'tiles.ready', 'success', 'circle-check'],
                    ['duplicate', $dupRows, 'tiles.duplicate', 'neutral', 'users'],
                    ['error', $counts['error'], 'tiles.error', 'danger', 'circle-x'],
                    ['warned', $warned, 'tiles.warned', 'warning', 'circle-alert'],
                ];
            $tones = [
                'success' => 'text-success',
                'neutral' => 'text-ink',
                'danger' => 'text-danger',
                'warning' => 'text-warning',
            ];
        @endphp

        {{-- En-tête du fichier (ou du résultat) --}}
        <section class="{{ $card }} flex flex-wrap items-center gap-x-5 gap-y-3 p-4 sm:p-5">
            @if ($state === 'done')
                <span class="grid size-12 shrink-0 place-items-center rounded-full bg-success-soft text-success"><x-ui.icon name="check" :size="26" :stroke="2.25" /></span>
                <div class="min-w-0 grow basis-56">
                    <h2 class="text-xl font-bold leading-tight">{{ $t('done.title') }}</h2>
                    <p class="text-[15px] text-ink-muted">{{ $t('done.summary', ['created' => $n($created), 'completed' => $n($completed), 'left' => $n($left)]) }}</p>
                </div>
                <div class="flex flex-wrap gap-2.5">
                    @if ($left + $warned > 0)
                        <x-ui.button variant="dark" :href="route('settings.clients-import.report', $import)"><x-ui.icon name="download" :size="18" />{{ $t('done.report') }}</x-ui.button>
                    @endif
                    <x-ui.button variant="secondary" :href="route('clients.index')" wire:navigate><x-ui.icon name="users" :size="18" />{{ $t('done.clients') }}</x-ui.button>
                    <x-ui.button variant="ghost" wire:click="again"><x-ui.icon name="upload" :size="18" />{{ $t('done.again') }}</x-ui.button>
                </div>
            @else
                <span class="grid size-12 shrink-0 place-items-center rounded-sm bg-surface-sunken"><x-ui.icon name="file-spreadsheet" :size="24" /></span>
                <div class="min-w-0 grow basis-56">
                    <h2 class="truncate text-xl font-bold leading-tight">{{ $import->file_name }}</h2>
                    <p class="text-[15px] text-ink-muted">
                        {{ trans_choice('clients::clients.import.check.lines', array_sum($counts), ['count' => $n(array_sum($counts))]) }}
                        @if ($import->branch_id !== null && count($branches) > 1) · {{ $t('check.branch', ['branch' => $branches[$import->branch_id] ?? '']) }} @endif
                    </p>
                </div>
                @if ($state === 'check')
                    <x-ui.button variant="ghost" wire:click="cancel" x-bind:disabled="running"><x-ui.icon name="x" :size="18" />{{ $t('check.other_file') }}</x-ui.button>
                @endif
            @endif
        </section>

        {{-- Import interrompu (onglet fermé, coupure) : on reprend ou on s'arrête là. --}}
        @if ($state === 'paused')
            <section x-show="!running" role="status" class="{{ $card }} grid gap-3 border-warning p-4 sm:p-5">
                <p class="flex items-start gap-2 text-[17px] font-bold"><x-ui.icon name="pause" :size="20" class="mt-0.5" />{{ $t('paused.title', ['done' => $n($created + $completed + $counts['skipped']), 'total' => $n(array_sum($counts) - $counts['error'])]) }}</p>
                <p class="text-[15px] text-ink-muted">{{ $t('paused.body') }}</p>
                <div class="flex flex-wrap gap-2.5">
                    <x-ui.button x-on:click="run()"><x-ui.icon name="refresh-cw" :size="18" />{{ $t('paused.resume') }}</x-ui.button>
                    <x-ui.button variant="secondary" wire:click="cancel">{{ $t('paused.stop') }}</x-ui.button>
                </div>
            </section>
        @endif

        {{-- Décompte : chaque tuile ouvre ses lignes. --}}
        <div role="tablist" aria-label="{{ $t('tiles.label') }}" class="grid grid-cols-2 gap-3 md:grid-cols-4">
            @foreach ($tiles as [$key, $value, $label, $tone, $icon])
                <button type="button" role="tab" wire:key="tile-{{ $key }}" wire:click="show('{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                        @class([
                            'ng-press grid gap-1 rounded-md border bg-surface p-3.5 text-left sm:p-4',
                            'border-ink shadow-[inset_0_0_0_1px_var(--color-ink)]' => $tab === $key,
                            'border-line hover:border-ink' => $tab !== $key,
                        ])>
                    <span class="flex items-center gap-2 text-[14px] font-semibold {{ $tones[$tone] }}"><x-ui.icon :name="$icon" :size="18" />{{ $t($label) }}</span>
                    <span class="text-[34px] font-extrabold leading-none tabular-nums ng-condensed {{ $value === 0 ? 'text-ink-muted' : '' }}">{{ $n($value) }}</span>
                </button>
            @endforeach
        </div>

        @if ($state === 'check')
            {{-- Doublons : ne pas toucher, ou compléter les champs vides. --}}
            @if ($dupRows > 0)
                <section aria-labelledby="imp-dup" class="{{ $card }} grid gap-3 p-4 sm:p-5">
                    <h2 id="imp-dup" class="text-lg font-bold leading-tight">{{ trans_choice('clients::clients.import.dup.title', $dupRows, ['count' => $n($dupRows)]) }}</h2>
                    <div role="radiogroup" aria-labelledby="imp-dup" class="grid gap-2.5 sm:grid-cols-2">
                        @foreach (['skip', 'complete'] as $mode)
                            @php $on = $import->duplicates->value === $mode; @endphp
                            <button type="button" role="radio" aria-checked="{{ $on ? 'true' : 'false' }}" wire:click="duplicates('{{ $mode }}')" wire:loading.attr="disabled"
                                    @class(['ng-press grid gap-1 rounded-sm border p-3.5 text-left', 'border-ink bg-surface-sunken' => $on, 'border-line-control hover:border-ink' => ! $on])>
                                <span class="flex items-center gap-2 font-bold">
                                    <span @class(['grid size-5 place-items-center rounded-full border-2', 'border-ink' => $on, 'border-line-control' => ! $on])>@if ($on)<span class="size-2.5 rounded-full bg-ink"></span>@endif</span>
                                    {{ $t('dup.'.$mode) }}
                                </span>
                                <span class="pl-7 text-[14px] text-ink-muted">{{ $t('dup.'.$mode.'_hint') }}</span>
                            </button>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- Colonnes : reconnues d'office, modifiables. --}}
            @php $mapped = count($import->mapping); @endphp
            <section x-data="{ open: @js($columnsOpen) }" class="{{ $card }} grid">
                <button type="button" x-on:click="open = !open" x-bind:aria-expanded="open" aria-controls="imp-columns"
                        class="ng-press flex items-center gap-3 rounded-md p-4 text-left sm:px-5">
                    <x-ui.icon name="sliders-horizontal" :size="20" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-bold">{{ $t('columns.title') }}</span>
                        <span class="block text-[14px] text-ink-muted">{{ $t('columns.summary', ['mapped' => $mapped, 'total' => count($import->headers)]) }}</span>
                    </span>
                    <x-ui.icon name="chevron-down" :size="20" class="transition-transform" x-bind:class="open && 'rotate-180'" />
                </button>
                @if (! $hasNames)
                    <p role="alert" class="mx-4 mb-4 flex items-start gap-2 rounded-sm bg-danger-soft px-3.5 py-3 text-[15px] font-semibold text-danger sm:mx-5">
                        <x-ui.icon name="circle-alert" :size="18" class="mt-0.5" />{{ $t('columns.names_missing') }}
                    </p>
                @endif
                @error('columns')
                    <p role="alert" class="mx-4 mb-4 rounded-sm bg-danger-soft px-3.5 py-3 text-[15px] font-semibold text-danger sm:mx-5">{{ $message }}</p>
                @enderror
                <div id="imp-columns" x-show="open" x-transition.opacity.duration.150ms x-cloak class="border-t border-line">
                    <ul class="grid divide-y divide-line">
                        @foreach ($import->headers as $column => $header)
                            @php $current = array_search($column, $import->mapping, true); @endphp
                            <li wire:key="col-{{ $column }}" class="grid gap-2 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_15rem] sm:items-center sm:px-5">
                                <div class="min-w-0">
                                    <p class="truncate font-semibold">{{ $header !== '' ? $header : $t('columns.untitled', ['n' => $column + 1]) }}</p>
                                    <p class="truncate text-[13px] text-ink-muted">{{ $samples[$column] === [] ? $t('columns.empty') : implode(' · ', $samples[$column]) }}</p>
                                </div>
                                <label class="flex items-center gap-2">
                                    <span class="sr-only">{{ $t('columns.field_for', ['column' => $header]) }}</span>
                                    <x-ui.icon name="arrow-right" :size="16" class="hidden text-ink-muted sm:block" />
                                    <select wire:change="assign({{ $column }}, $event.target.value)" wire:loading.attr="disabled" wire:target="assign"
                                            @class(['h-11 min-w-0 flex-1 rounded-sm border bg-surface px-3 text-[15px] font-medium', 'border-ink' => $current !== false, 'border-line-control text-ink-muted' => $current === false])>
                                        <option value="" @selected($current === false)>{{ $t('columns.ignore') }}</option>
                                        @foreach ($fields as $field)
                                            <option value="{{ $field->value }}" @selected($current === $field->value)>{{ __('clients::clients.import.fields.'.$field->value) }}</option>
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
        <section aria-labelledby="imp-rows" class="{{ $card }} grid grid-cols-1" wire:loading.class="opacity-60" wire:target="show, assign, duplicates">
            <h2 id="imp-rows" class="sr-only">{{ $t('rows.title') }}</h2>
            @if ($rows->isEmpty())
                <p class="p-6 text-center text-ink-muted">{{ $t('rows.empty.'.$tab) }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[40rem] text-left text-[15px]">
                        <thead class="border-b border-line text-[13px] text-ink-muted">
                            <tr>
                                <th scope="col" class="w-16 px-4 py-2.5 font-semibold sm:px-5">{{ $t('rows.line') }}</th>
                                <th scope="col" class="px-3 py-2.5 font-semibold">{{ $t('rows.client') }}</th>
                                <th scope="col" class="px-3 py-2.5 font-semibold">{{ $t('rows.contact') }}</th>
                                <th scope="col" class="px-4 py-2.5 font-semibold sm:px-5">{{ $t('rows.what') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($rows as $row)
                                @php
                                    $cell = fn (ImportField $f): string => ($c = $import->column($f)) === null ? '' : (string) ($row->cells[$c] ?? '');
                                    $name = trim($cell(ImportField::FirstName).' '.$cell(ImportField::LastName));
                                    $name = $name !== '' ? $name : ($cell(ImportField::FullName) !== '' ? $cell(ImportField::FullName) : $cell(ImportField::FullNameReversed));
                                    $contact = $cell(ImportField::Phone) !== '' ? $cell(ImportField::Phone) : $cell(ImportField::Email);
                                @endphp
                                <tr wire:key="row-{{ $row->id }}" class="align-top">
                                    <td class="px-4 py-3 tabular-nums text-ink-muted sm:px-5">{{ $row->line }}</td>
                                    <td class="px-3 py-3 font-semibold">
                                        {{ $name !== '' ? $name : '—' }}
                                        @if ($cell(ImportField::LegacyCode) !== '')<span class="block text-[13px] font-normal text-ink-muted">{{ $cell(ImportField::LegacyCode) }}</span>@endif
                                    </td>
                                    <td class="px-3 py-3 text-ink-muted">{{ $contact !== '' ? $contact : '—' }}</td>
                                    <td class="px-4 py-3 sm:px-5">
                                        @if ($row->outcome === ImportOutcome::Created && $row->person !== null)
                                            <a href="{{ route('clients.show', $row->person->public_id) }}" wire:navigate class="font-semibold underline underline-offset-2">{{ $t('rows.created', ['code' => $row->person->code]) }}</a>
                                        @elseif (($row->outcome === ImportOutcome::Duplicate || $row->outcome === ImportOutcome::Completed || $row->outcome === ImportOutcome::Skipped) && $row->person !== null && str_starts_with((string) $row->problem, 'duplicate_') && $row->problem !== 'duplicate_in_file')
                                            <span class="block">{{ $t('rows.same.'.substr((string) $row->problem, 10)) }}</span>
                                            <a href="{{ route('clients.show', $row->person->public_id) }}" wire:navigate class="font-semibold underline underline-offset-2">{{ $row->person->code }} · {{ $row->person->fullName() }}</a>
                                            @if ($row->outcome === ImportOutcome::Completed)<span class="block text-[13px] text-success">{{ $t('rows.completed') }}</span>@endif
                                            @if ($row->outcome === ImportOutcome::Skipped)<span class="block text-[13px] text-ink-muted">{{ $t('rows.left_alone') }}</span>@endif
                                        @elseif ($row->problem !== null)
                                            <span class="font-semibold text-danger">{{ __('clients::clients.import.problems.'.$row->problem, ['line' => (string) $row->detail]) }}</span>
                                        @else
                                            <span class="text-success">{{ $t('rows.ready') }}</span>
                                        @endif
                                        @foreach ($row->warnings ?? [] as $warning)
                                            <span class="mt-0.5 flex items-start gap-1.5 text-[13px] text-warning"><x-ui.icon name="circle-alert" :size="14" class="mt-0.5" />{{ __('clients::clients.import.warnings.'.$warning) }}</span>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($rows->count() >= \App\Modules\Clients\Queries\ClientImports::PAGE)
                    <p class="border-t border-line px-4 py-3 text-[14px] text-ink-muted sm:px-5">{{ $t('rows.more', ['count' => \App\Modules\Clients\Queries\ClientImports::PAGE]) }}</p>
                @endif
            @endif
        </section>

        {{-- Barre d'action (vérification) ou progression (import en cours) --}}
        @if ($state === 'check' || $state === 'paused')
            <div class="sticky bottom-3 z-10 flex flex-wrap items-center gap-3 rounded-md border border-line bg-surface p-3.5 shadow-sheet sm:p-4"
                 @if ($state === 'paused') x-show="running || failed" x-cloak @endif>
                <template x-if="running || failed">
                    <div class="grid flex-1 gap-2" role="status" aria-live="polite">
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
                </template>
                @if ($state === 'check')
                    <template x-if="!running && !failed">
                        <div class="flex flex-1 flex-wrap items-center gap-3">
                            <p class="min-w-0 grow basis-60 text-[15px]">
                                @if ($toImport === 0)
                                    <span class="font-semibold text-ink-muted">{{ $t('check.nothing') }}</span>
                                @else
                                    <span class="font-bold">{{ trans_choice('clients::clients.import.check.will_create', $readyRows, ['count' => $n($readyRows)]) }}</span>
                                    @if ($completeMode && $dupRows > 0)<span class="block text-ink-muted">{{ trans_choice('clients::clients.import.check.will_complete', $dupRows, ['count' => $n($dupRows)]) }}</span>@endif
                                    @if ($counts['error'] > 0)<span class="block text-ink-muted">{{ trans_choice('clients::clients.import.check.will_skip', $counts['error'], ['count' => $n($counts['error'])]) }}</span>@endif
                                @endif
                            </p>
                            <div class="flex gap-3 max-sm:w-full">
                                <x-ui.button variant="secondary" wire:click="cancel" class="max-sm:flex-1 max-sm:justify-center">{{ $t('check.cancel') }}</x-ui.button>
                                <x-ui.button x-on:click="total = {{ $toImport }}; run()" :disabled="$toImport === 0 || ! $hasNames" class="h-12 px-6 text-base max-sm:flex-[2] max-sm:justify-center">
                                    <x-ui.icon name="upload" :size="20" />{{ trans_choice('clients::clients.import.check.go', $toImport, ['count' => $n($toImport)]) }}
                                </x-ui.button>
                            </div>
                        </div>
                    </template>
                @endif
            </div>
        @endif

        @if ($state === 'done')
            @include('clients::livewire.partials.import-photos')
        @endif
    @endif
</div>
