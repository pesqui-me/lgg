<?php

declare(strict_types=1);

namespace App\Modules\Site\Queries;

use App\Modules\Organization\Data\BranchCard;
use App\Modules\Site\Data\ClubPage;
use App\Modules\Site\Models\SiteClub;

/**
 * La page publique de chaque club. Un club sans réglage a une page simple : pas de repère, pas
 * d'affluence, et l'itinéraire cherche son adresse.
 */
final class ClubPages
{
    /** @var array<int, SiteClub>|null */
    private ?array $loaded = null;

    public function get(BranchCard $club, ?string $locale = null): ClubPage
    {
        $row = $this->stored($club->id);
        $lat = $row?->latitude;
        $lng = $row?->longitude;
        $place = collect([$club->address, $club->city])->filter()->implode(', ');

        $directions = match (true) {
            $lat !== null && $lng !== null => 'https://www.google.com/maps/dir/?api=1&destination='.$lat.','.$lng,
            $place !== '' => 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($club->name.', '.$place),
            default => null,
        };

        return new ClubPage(
            $club->id,
            $row?->landmark->in($locale) ?? '',
            $lat,
            $lng,
            $row !== null && $row->show_crowd,
            $directions,
        );
    }

    public function stored(int $branchId): ?SiteClub
    {
        $this->loaded ??= SiteClub::query()->withoutGlobalScope('branch')->get()->keyBy('branch_id')->all();

        return $this->loaded[$branchId] ?? null;
    }
}
