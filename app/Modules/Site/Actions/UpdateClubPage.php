<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Site\Exceptions\SiteRefused;
use App\Modules\Site\Models\SiteClub;
use App\Modules\Site\Queries\Reservations;
use App\Modules\Site\Support\Coordinates;
use App\Support\I18n\TranslatableText;

/**
 * Studio › Page de chaque club : le repère (par langue), la position collée depuis Google Maps
 * l'affluence montrée au public ou non, et le délai pour payer une réservation à l'accueil.
 */
final readonly class UpdateClubPage
{
    public function __construct(private Branches $branches, private UpdateSetting $settings) {}

    /**
     * @param  array<string, string>  $landmark  langue => repère
     */
    public function handle(int $branchId, array $landmark, string $position, bool $showCrowd, ?int $by = null, ?int $reservationHours = null): SiteClub
    {
        if (! $this->branches->exists($branchId)) {
            throw SiteRefused::because('unknown_club');
        }
        $coordinates = null;
        if (trim($position) !== '') {
            $coordinates = Coordinates::parse($position) ?? throw SiteRefused::because('position', ['position' => $position]);
        }
        if ($reservationHours !== null && ($reservationHours < Reservations::HOURS_MIN || $reservationHours > Reservations::HOURS_MAX)) {
            throw SiteRefused::because('reservation_hours', ['min' => Reservations::HOURS_MIN, 'max' => Reservations::HOURS_MAX]);
        }
        $text = TranslatableText::of(array_map(fn (string $t): string => mb_substr(trim($t), 0, 160), $landmark));

        if ($reservationHours !== null) {
            $this->settings->handle(Reservations::HOURS, $reservationHours, SettingScope::Branch, $branchId, $by);
        }

        return SiteClub::query()->withoutGlobalScope('branch')->updateOrCreate(['branch_id' => $branchId], [
            'landmark' => $text->isEmpty() ? null : $text,
            'latitude' => $coordinates[0] ?? null,
            'longitude' => $coordinates[1] ?? null,
            'show_crowd' => $showCrowd,
            'updated_by' => $by,
        ]);
    }
}
