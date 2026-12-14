<?php

declare(strict_types=1);

namespace App\Modules\Clients\Data;

use Carbon\CarbonImmutable;

/**
 * Une ligne de fichier lue et vérifiée : les colonnes de la fiche à créer (déjà nettoyées comme
 * à l'inscription), plus ce que l'inscription ne connaît pas (ancien code, convention, étiquettes,
 * date d'inscription d'origine), et les valeurs écartées en chemin.
 */
final readonly class ImportedClient
{
    /**
     * @param  array<string, mixed>  $data  Colonnes de people, comme NormalizeClient les rend
     * @param  list<int>  $tagIds
     * @param  list<string>  $warnings
     */
    public function __construct(
        public array $data,
        public ?string $legacyCode,
        public ?int $conventionId,
        public array $tagIds,
        public ?string $note,
        public ?CarbonImmutable $joinedAt,
        public array $warnings,
    ) {}
}
