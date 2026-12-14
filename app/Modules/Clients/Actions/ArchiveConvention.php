<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Convention;
use Carbon\CarbonImmutable;

/**
 * Termine une convention (ou la reprend). Terminée, elle n'est plus proposée et son badge ne
 * s'affiche plus au scan ; les fiches gardent le lien, pour l'historique. Rien n'est effacé.
 */
final readonly class ArchiveConvention
{
    public function handle(Convention $convention, bool $archived = true): Convention
    {
        if (! $archived && $convention->isArchived()) {
            $twin = Convention::query()->active()->whereKeyNot($convention->id)->get()
                ->contains(fn (Convention $other): bool => mb_strtolower($other->name->in()) === mb_strtolower($convention->name->in()));
            if ($twin) {
                throw ClientRefused::because('convention_exists');
            }
        }
        $convention->forceFill(['archived_at' => $archived ? ($convention->archived_at ?? CarbonImmutable::now()) : null])->save();

        return $convention;
    }
}
