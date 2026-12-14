<?php

declare(strict_types=1);

namespace App\Support\Clients;

use Illuminate\Support\Facades\Gate;

/**
 * Registre des bandeaux de la fiche client. Chaque module y inscrit sa source avec la permission
 * qu'il faut pour la lire (le coach ne voit pas ce qui reste à payer).
 */
final class ClientAlerts
{
    /** @var list<array{source: class-string<AlertSource>, permission: string}> */
    private array $sources = [];

    /**
     * @param  class-string<AlertSource>  $source
     */
    public function add(string $source, string $permission): void
    {
        $this->sources[] = ['source' => $source, 'permission' => $permission];
    }

    /**
     * Les bandeaux que la personne connectée peut lire, dans l'ordre d'inscription des modules.
     *
     * @return list<ClientAlert>
     */
    public function for(int $personId): array
    {
        $alerts = [];
        foreach ($this->sources as $s) {
            if (Gate::allows($s['permission'])) {
                /** @var AlertSource $source */
                $source = app($s['source']);
                array_push($alerts, ...$source->alerts($personId));
            }
        }

        return $alerts;
    }
}
