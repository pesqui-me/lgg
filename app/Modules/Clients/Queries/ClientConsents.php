<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Enums\ConsentKind;
use App\Modules\Clients\Models\ClientConsent;
use Carbon\CarbonImmutable;

/**
 * Les accords d'un client : l'état du jour (dernière réponse, sinon la valeur par défaut) et
 * l'historique complet.
 */
final readonly class ClientConsents
{
    /**
     * @return array<string, array{granted: bool, recorded: bool, at: CarbonImmutable|null, by: int|null, source: string|null}>
     */
    public function current(int $personId): array
    {
        return $this->many([$personId])[$personId];
    }

    /**
     * @param  list<int>  $personIds
     * @return array<int, array<string, array{granted: bool, recorded: bool, at: CarbonImmutable|null, by: int|null, source: string|null}>>
     */
    public function many(array $personIds): array
    {
        $blank = [];
        foreach (ConsentKind::cases() as $kind) {
            $blank[$kind->value] = ['granted' => $kind->byDefault(), 'recorded' => false, 'at' => null, 'by' => null, 'source' => null];
        }
        $states = array_fill_keys($personIds, $blank);
        if ($personIds === []) {
            return $states;
        }

        $rows = ClientConsent::query()->whereIn('person_id', $personIds)->orderBy('recorded_at')->orderBy('id')->get();
        foreach ($rows as $row) {
            $states[$row->person_id][$row->kind->value] = [
                'granted' => $row->granted,
                'recorded' => true,
                'at' => $row->recorded_at,
                'by' => $row->recorded_by,
                'source' => $row->source->value,
            ];
        }

        return $states;
    }

    /**
     * Toutes les réponses, de la plus récente à la plus ancienne.
     *
     * @return list<ClientConsent>
     */
    public function history(int $personId): array
    {
        return array_values(ClientConsent::query()->where('person_id', $personId)
            ->orderByDesc('recorded_at')->orderByDesc('id')->get()->all());
    }

    /** La photo peut-elle figurer sur la carte de membre ? */
    public function cardPhoto(int $personId): bool
    {
        return $this->current($personId)[ConsentKind::CardPhoto->value]['granted'];
    }
}
