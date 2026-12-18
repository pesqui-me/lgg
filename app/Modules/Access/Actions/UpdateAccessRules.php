<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;
use Illuminate\Support\Facades\DB;

/**
 * Réglages › Accès (direction) : la sortie au 2e passage et la durée après laquelle un client
 * sans sortie notée quitte « En salle », pour une salle.
 */
final readonly class UpdateAccessRules
{
    public function __construct(private UpdateSetting $settings) {}

    public function handle(int $branchId, ?bool $exitOnRescan = null, ?int $stayMinutes = null, ?int $by = null): void
    {
        if ($stayMinutes !== null && ($stayMinutes < AccessRules::STAY_MIN || $stayMinutes > AccessRules::STAY_MAX)) {
            throw AccessRefused::because('stay_range', ['min' => AccessRules::STAY_MIN, 'max' => AccessRules::STAY_MAX]);
        }

        DB::transaction(function () use ($branchId, $exitOnRescan, $stayMinutes, $by): void {
            if ($exitOnRescan !== null) {
                $this->settings->handle(AccessRules::EXIT_ON_RESCAN, $exitOnRescan, SettingScope::Branch, $branchId, $by);
            }
            if ($stayMinutes !== null) {
                $this->settings->handle(AccessRules::STAY_MINUTES, $stayMinutes, SettingScope::Branch, $branchId, $by);
            }
        });
    }
}
