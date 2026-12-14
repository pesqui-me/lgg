<?php

declare(strict_types=1);

namespace App\Modules\Shell\Data;

use App\Modules\Shell\Enums\ScanResult;

/**
 * La fiche qui s'affiche après un scan : le verdict, le client et les gestes utiles.
 */
final readonly class ScanCard
{
    /**
     * @param  list<ScanFact>  $facts
     * @param  list<ScanAction>  $actions
     * @param  list<string>  $notes  Notes « à savoir » : à lire avant de laisser entrer.
     * @param  list<string>  $warnings  Pièces à renouveler (« Carte étudiant a expiré le 3 déc. »).
     */
    public function __construct(
        public string $code,
        public ScanResult $result,
        public string $headline,
        public ?string $name = null,
        public ?string $initials = null,
        public ?string $subtitle = null,
        public array $facts = [],
        public array $actions = [],
        public ?string $photoUrl = null,
        public ?string $partner = null,
        public ?string $partnerColor = null,
        public array $notes = [],
        public array $warnings = [],
    ) {}
}
