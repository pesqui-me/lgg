<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;
use Illuminate\Support\Facades\DB;

/**
 * Réglages › Accès (direction) : la sortie au 2e passage, la durée après laquelle un client
 * sans sortie notée quitte « En salle », et « laisser entrer quand même » (permis, combien de
 * fois par mois sans le code du gérant), le QR vivant de la carte sur téléphone et l'alerte
 * « carte prêtée », pour une salle.
 */
final readonly class UpdateAccessRules
{
    public function __construct(private UpdateSetting $settings) {}

    public function handle(int $branchId, ?bool $exitOnRescan = null, ?int $stayMinutes = null, ?int $by = null, ?bool $letIn = null, ?int $letInFree = null, ?bool $liveQr = null, ?int $lentMinutes = null, ?bool $offlineDesk = null, ?int $capacity = null): void
    {
        if ($stayMinutes !== null && ($stayMinutes < AccessRules::STAY_MIN || $stayMinutes > AccessRules::STAY_MAX)) {
            throw AccessRefused::because('stay_range', ['min' => AccessRules::STAY_MIN, 'max' => AccessRules::STAY_MAX]);
        }

        if ($letInFree !== null && ($letInFree < 0 || $letInFree > AccessRules::LET_IN_FREE_MAX)) {
            throw AccessRefused::because('let_in_free_range', ['max' => AccessRules::LET_IN_FREE_MAX]);
        }

        if ($lentMinutes !== null && ($lentMinutes < 0 || $lentMinutes > AccessRules::LENT_MAX)) {
            throw AccessRefused::because('lent_range', ['max' => AccessRules::LENT_MAX]);
        }

        if ($capacity !== null && ($capacity < 0 || $capacity > AccessRules::CAPACITY_MAX)) {
            throw AccessRefused::because('capacity_range', ['max' => AccessRules::CAPACITY_MAX]);
        }

        DB::transaction(function () use ($branchId, $exitOnRescan, $stayMinutes, $by, $letIn, $letInFree, $liveQr, $lentMinutes, $offlineDesk, $capacity): void {
            if ($capacity !== null) {
                $this->settings->handle(AccessRules::CAPACITY, $capacity, SettingScope::Branch, $branchId, $by);
            }
            if ($offlineDesk !== null) {
                $this->settings->handle(AccessRules::OFFLINE_DESK, $offlineDesk, SettingScope::Branch, $branchId, $by);
            }
            if ($liveQr !== null) {
                $this->settings->handle(AccessRules::LIVE_QR, $liveQr, SettingScope::Branch, $branchId, $by);
            }
            if ($lentMinutes !== null) {
                $this->settings->handle(AccessRules::LENT_MINUTES, $lentMinutes, SettingScope::Branch, $branchId, $by);
            }
            if ($letIn !== null) {
                $this->settings->handle(AccessRules::LET_IN, $letIn, SettingScope::Branch, $branchId, $by);
            }
            if ($letInFree !== null) {
                $this->settings->handle(AccessRules::LET_IN_FREE, $letInFree, SettingScope::Branch, $branchId, $by);
            }
            if ($exitOnRescan !== null) {
                $this->settings->handle(AccessRules::EXIT_ON_RESCAN, $exitOnRescan, SettingScope::Branch, $branchId, $by);
            }
            if ($stayMinutes !== null) {
                $this->settings->handle(AccessRules::STAY_MINUTES, $stayMinutes, SettingScope::Branch, $branchId, $by);
            }
        });
    }
}
