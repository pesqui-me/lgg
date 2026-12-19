<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Site\Exceptions\SiteRefused;
use App\Modules\Site\Models\SiteClub;
use App\Modules\Site\Support\Coordinates;
use App\Support\I18n\TranslatableText;

/**
 * Studio › Page de chaque club : le repère (par langue), la position collée depuis Google Maps
 * et l'affluence montrée au public ou non.
 */
final readonly class UpdateClubPage
{
    public function __construct(private Branches $branches) {}

    /**
     * @param  array<string, string>  $landmark  langue => repère
     */
    public function handle(int $branchId, array $landmark, string $position, bool $showCrowd, ?int $by = null): SiteClub
    {
        if (! $this->branches->exists($branchId)) {
            throw SiteRefused::because('unknown_club');
        }
        $coordinates = null;
        if (trim($position) !== '') {
            $coordinates = Coordinates::parse($position) ?? throw SiteRefused::because('position', ['position' => $position]);
        }
        $text = TranslatableText::of(array_map(fn (string $t): string => mb_substr(trim($t), 0, 160), $landmark));

        return SiteClub::query()->withoutGlobalScope('branch')->updateOrCreate(['branch_id' => $branchId], [
            'landmark' => $text->isEmpty() ? null : $text,
            'latitude' => $coordinates[0] ?? null,
            'longitude' => $coordinates[1] ?? null,
            'show_crowd' => $showCrowd,
            'updated_by' => $by,
        ]);
    }
}
