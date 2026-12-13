<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Models\Person;
use App\Support\Home\Figure;
use App\Support\Home\FigureSource;
use Carbon\CarbonImmutable;

/**
 * Chiffre des clients pour les accueils : les fiches créées dans la succursale (doublons
 * fusionnés et fiches archivées exclus).
 */
final readonly class ClientFigures implements FigureSource
{
    public function figures(int $branchId, CarbonImmutable $from, CarbonImmutable $to, bool $flowsOnly = false): array
    {
        $created = Person::query()
            ->where('home_branch_id', $branchId)
            ->whereNull('merged_into_id')
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->count();

        return [new Figure('clients.new', 'clients::clients.home.figure_new', $created, null, 30)];
    }
}
