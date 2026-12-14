<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

use App\Modules\Clients\Enums\ImportField;
use App\Modules\Clients\Models\Convention;
use App\Modules\Clients\Models\Tag;
use App\Modules\Organization\Contracts\Branches;

/**
 * Ce qu'il faut pour lire toutes les lignes d'un fichier sans une requête par ligne : succursales,
 * conventions et étiquettes par nom simplifié, fuseau de la succursale par défaut.
 */
final readonly class ImportLookups
{
    /**
     * @param  array<string, int>  $branches  code ou nom simplifié → id
     * @param  array<string, int>  $conventions  nom ou badge simplifié → id
     * @param  array<string, int>  $tags  nom simplifié → id
     */
    public function __construct(
        public ?int $defaultBranchId,
        public string $zone,
        public array $branches,
        public array $conventions,
        public array $tags,
    ) {}

    public static function load(Branches $branches, ?int $defaultBranchId): self
    {
        $byName = [];
        foreach ($branches->directory() as $branch) {
            $byName[ImportField::simplify($branch->code)] = $branch->id;
            $byName[ImportField::simplify($branch->name)] = $branch->id;
        }

        $conventions = [];
        foreach (Convention::query()->active()->get() as $convention) {
            foreach ($convention->name->values as $name) {
                $conventions[ImportField::simplify((string) $name)] = $convention->id;
            }
            $conventions[ImportField::simplify($convention->badge)] = $convention->id;
        }

        $tags = [];
        foreach (Tag::query()->active()->get() as $tag) {
            foreach ($tag->name->values as $name) {
                $tags[ImportField::simplify((string) $name)] = $tag->id;
            }
        }

        $zone = ($defaultBranchId !== null ? $branches->timezone($defaultBranchId) : null) ?? (string) config('app.timezone');

        return new self($defaultBranchId, $zone, array_filter($byName, fn (int $id, string $k): bool => $k !== '', ARRAY_FILTER_USE_BOTH), $conventions, $tags);
    }
}
