<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Enums\DocumentKind;
use App\Modules\Clients\Enums\DocumentState;
use App\Modules\Clients\Models\ClientDocument;
use App\Modules\Clients\Models\Convention;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Support\ClientToday;
use App\Support\Clients\ClientEligibility;
use App\Support\Clients\Eligibility;
use App\Support\Clients\ProofState;
use App\Support\I18n\Translate;

/**
 * Ce qu'un client peut faire valoir pour un tarif réservé : sa convention si elle est en cours, et
 * la plus récente de ses pièces justificatives de chaque genre.
 */
final readonly class ClientsEligibility implements ClientEligibility
{
    /** Les pièces qui peuvent justifier un tarif ; les autres (certificat, contrat) n'ouvrent droit à rien. */
    private const array PROOFS = [DocumentKind::StudentCard, DocumentKind::WorkCard];

    public function __construct(
        private ClientToday $today,
        private ClientGroups $groups,
    ) {}

    public function of(int $personId): Eligibility
    {
        $conventionId = Person::query()->whereKey($personId)->value('convention_id');
        if (is_int($conventionId) && ! Convention::query()->whereKey($conventionId)->whereNull('archived_at')->exists()) {
            $conventionId = null;
        }

        $today = $this->today->date();
        $proofs = [];
        $documents = ClientDocument::query()
            ->where('person_id', $personId)
            ->whereIn('kind', array_map(fn (DocumentKind $k): string => $k->value, self::PROOFS))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
        foreach ($documents as $document) {
            $kind = $document->kind->value;
            $state = $document->stateOn($today);
            $valid = in_array($state, [DocumentState::Valid, DocumentState::Expiring], true);
            // La plus récente compte ; une plus ancienne encore valable la remplace si besoin.
            if (! isset($proofs[$kind]) || (! $proofs[$kind]->valid && $valid)) {
                $proofs[$kind] = new ProofState($kind, $this->label($document->kind), $valid, $document->expires_on?->toDateString());
            }
        }

        return new Eligibility(is_int($conventionId) ? $conventionId : null, $proofs);
    }

    public function conventions(): array
    {
        $out = [];
        foreach ($this->groups->conventions() as $convention) {
            $out[$convention->id] = [
                'name' => $convention->name->in(),
                'badge' => $convention->badge,
                'members' => (int) ($convention->members_count ?? 0),
            ];
        }

        return $out;
    }

    public function proofKinds(): array
    {
        $out = [];
        foreach (self::PROOFS as $kind) {
            $out[$kind->value] = $this->label($kind);
        }

        return $out;
    }

    private function label(DocumentKind $kind): string
    {
        return Translate::text('clients::clients.documents.kinds.'.$kind->value);
    }
}
