{{--
    Les champs d'identité d'une fiche, communs à la fenêtre « Modifier » et à la création directe.
    $withActions : la création directe a son propre bouton ; la fenêtre a ses boutons en pied,
    rattachés au formulaire par form="client-fields" (Entrée dans un champ enregistre aussi).
--}}
@php
    $select = 'h-11 w-full rounded-sm border border-line-control bg-surface px-3 text-base';
    $label = 'text-[13px] font-semibold tracking-wide';
@endphp
<form id="client-fields" wire:submit="save" class="grid gap-5">
    @if ($duplicates !== [])
        <x-ui.alert tone="warning">
            <p class="font-semibold">{{ __('clients::clients.duplicates.title') }}</p>
            <ul class="mt-2 grid gap-1">
                @foreach ($duplicates as $d)
                    <li><a href="{{ route('clients.show', $d['publicId']) }}" wire:navigate class="font-semibold underline">{{ $d['code'] }} · {{ $d['name'] }}</a> <span class="text-sm">{{ collect([$d['phone'], $d['email']])->filter()->implode(' · ') }}</span></li>
                @endforeach
            </ul>
            <div class="mt-3"><x-ui.button variant="secondary" wire:click="createAnyway">{{ __('clients::clients.duplicates.create_anyway') }}</x-ui.button></div>
        </x-ui.alert>
    @endif

    <fieldset class="grid gap-4 sm:grid-cols-2">
        <legend class="sr-only">{{ __('clients::clients.form.identity') }}</legend>
        <x-ui.input name="firstName" wire:model="firstName" :label="__('clients::clients.fields.first_name')" required autocomplete="off" />
        <x-ui.input name="lastName" wire:model="lastName" :label="__('clients::clients.fields.last_name')" required autocomplete="off" />
        <x-ui.input name="phone" type="tel" inputmode="tel" wire:model="phone" :label="__('clients::clients.fields.phone')" autocomplete="off" />
        <x-ui.input name="email" type="email" wire:model="email" :label="__('clients::clients.fields.email')" autocomplete="off" />
        <x-ui.input name="birthDate" type="date" wire:model="birthDate" :label="__('clients::clients.fields.birth_date')" />
        <div class="grid gap-1.5">
            <label for="f-gender" class="{{ $label }}">{{ __('clients::clients.fields.gender') }}</label>
            <select id="f-gender" wire:model="gender" class="{{ $select }}">
                <option value="">{{ __('clients::clients.fields.not_said') }}</option>
                @foreach ($genders as $g)
                    <option value="{{ $g->value }}">{{ __('clients::clients.genders.'.$g->value) }}</option>
                @endforeach
            </select>
        </div>
        @if (count($branches) > 1)
            <div class="grid gap-1.5 sm:col-span-2">
                <label for="f-home" class="{{ $label }}">{{ __('clients::clients.fields.home_branch') }}</label>
                <select id="f-home" wire:model="homeBranchId" class="{{ $select }}">
                    <option value="">—</option>
                    @foreach ($branches as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
    </fieldset>

    <fieldset class="grid gap-4 sm:grid-cols-2">
        <legend class="mb-1 text-[13px] font-bold tracking-wide text-ink-muted uppercase">{{ __('clients::clients.profile.emergency') }}</legend>
        <x-ui.input name="emergencyName" wire:model="emergencyName" :label="__('clients::clients.profile.emergency_who')" autocomplete="off" maxlength="120" />
        <x-ui.input name="emergencyPhone" type="tel" inputmode="tel" wire:model="emergencyPhone" :label="__('clients::clients.profile.emergency_phone')" autocomplete="off" maxlength="32" />
    </fieldset>

    <p class="text-sm text-ink-muted">{{ __('clients::clients.form.contact_hint') }}</p>

    @if ($withActions)
        <div><x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ __('clients::clients.form.create') }}</x-ui.button></div>
    @endif
</form>
