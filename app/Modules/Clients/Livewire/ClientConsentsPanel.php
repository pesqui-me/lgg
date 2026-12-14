<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\RecordClientConsent;
use App\Modules\Clients\Enums\ConsentKind;
use App\Modules\Clients\Enums\ConsentSource;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientConsents;
use App\Modules\Clients\Support\ClientToday;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Bloc « Accords » de la fiche : offres par WhatsApp, SMS, e-mail, et photo sur la carte. L'accueil
 * note la réponse du client d'un toucher ; chaque changement est daté et signé.
 */
final class ClientConsentsPanel extends Component
{
    #[Locked]
    public int $personId;

    public function mount(int $personId): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $this->personId = $personId;
    }

    public function toggle(string $kind, RecordClientConsent $record, ClientConsents $consents): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $person = $this->person();
        abort_if($person->trashed() || $person->merged_into_id !== null, 403);
        $consent = ConsentKind::from($kind);
        $by = auth()->id();
        $granted = ! $consents->current($person->id)[$consent->value]['granted'];
        $record->handle($person, $consent, $granted, ConsentSource::Desk, is_int($by) ? $by : null);

        // La carte (photo) et le journal de la fiche suivent.
        $this->dispatch('client-consents-changed');
    }

    public function render(ClientConsents $consents, ClientToday $today, StaffDirectory $staff): View
    {
        $person = $this->person();
        $states = $consents->current($person->id);
        $names = $staff->names(array_values(array_filter(array_map(fn (array $s): ?int => $s['by'], $states))));
        $rows = [];
        foreach (ConsentKind::cases() as $kind) {
            $state = $states[$kind->value];
            $rows[] = [
                'kind' => $kind,
                'granted' => $state['granted'],
                'detail' => $this->detail($kind, $state, $names, $today),
            ];
        }

        return view('clients::livewire.consents-panel', [
            'rows' => $rows,
            'active' => ! $person->trashed() && $person->merged_into_id === null,
        ]);
    }

    /**
     * « Oui depuis le 14 déc. 2026 · Awa (comptoir) », « Pas encore demandé », « Oui, par défaut ».
     *
     * @param  array{granted: bool, recorded: bool, at: CarbonImmutable|null, by: int|null, source: string|null}  $state
     * @param  array<int, string>  $names
     */
    private function detail(ConsentKind $kind, array $state, array $names, ClientToday $today): string
    {
        $t = fn (string $key, array $replace = []): string => Translate::text('clients::clients.consents.'.$key, $replace);
        if (! $state['recorded'] || $state['at'] === null) {
            return $kind->byDefault() ? $t('default_yes') : $t('not_asked');
        }
        $date = $state['at']->setTimezone($today->zone())->settings(['locale' => app()->getLocale()])->isoFormat('D MMM YYYY');
        $who = $state['by'] !== null && isset($names[$state['by']]) ? $names[$state['by']] : $t('sources.'.$state['source']);

        return $t($state['granted'] ? 'yes_since' : 'no_since', ['date' => $date, 'who' => $who]);
    }

    private function person(): Person
    {
        return Person::withTrashed()->findOrFail($this->personId);
    }
}
