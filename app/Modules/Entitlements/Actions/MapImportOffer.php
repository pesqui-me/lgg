<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\EntitlementImport;
use App\Modules\Entitlements\Support\ImportLine;

/**
 * La formule NOGYM d'une formule de l'ancien logiciel (« Mensuel » → « Mensuel musculation ·
 * 1 mois »), ou « ne pas reprendre » ; puis les lignes sont revérifiées. Seule une formule en
 * vente dans la salle du fichier peut être choisie.
 */
final readonly class MapImportOffer
{
    public function __construct(
        private AnalyzeEntitlementImport $analyze,
        private Offers $offers,
    ) {}

    /**
     * @throws EntitlementRefused
     */
    public function handle(EntitlementImport $import, string $label, string $choice): void
    {
        $key = ImportLine::offerKey($label);
        if ($import->started_at !== null || $key === '') {
            throw EntitlementRefused::because('offer_not_sold');
        }
        if ($choice !== EntitlementImport::SKIP && $this->offers->find($choice, $import->branch_id) === null) {
            throw EntitlementRefused::because('offer_not_sold');
        }
        $offers = $import->offers;
        $offers[$key] = $choice;
        $this->analyze->handle($import, null, $offers);
    }
}
