<?php

declare(strict_types=1);

namespace App\Modules\Shell\Data;

/**
 * Un chiffre ou une date de la fiche de scan (« Jours restants · 23 »).
 */
final readonly class ScanFact
{
    /**
     * @param  string  $tone  neutral, warning ou danger
     */
    public function __construct(
        public string $label,
        public string $value,
        public string $tone = 'neutral',
    ) {}
}
