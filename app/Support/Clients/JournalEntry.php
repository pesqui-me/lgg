<?php

declare(strict_types=1);

namespace App\Support\Clients;

use Carbon\CarbonImmutable;

/**
 * Une ligne du journal de la fiche client : ce qui s'est passé, quand, et qui l'a fait.
 */
final readonly class JournalEntry
{
    /**
     * @param  string  $kind  le filtre du journal auquel la ligne appartient (notes, rights, sales, record…)
     * @param  string  $icon  icône Lucide du registre
     * @param  int|null  $by  membre du personnel à l'origine, s'il est connu
     * @param  string|null  $url  où voir le détail (reçu, fiche…)
     */
    public function __construct(
        public CarbonImmutable $at,
        public string $kind,
        public string $icon,
        public string $text,
        public ?int $by = null,
        public ?string $url = null,
        public ?string $detail = null,
    ) {}
}
