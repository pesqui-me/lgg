<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Enums\ReminderKind;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Queries\ReminderGrid;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;
use App\Support\Notifications\RuleSwitches;

/**
 * Une case de la grille « Qui est prévenu, et quand » : le client (rappel par e-mail, réglage de
 * la succursale) ou un rôle de l'équipe (règle de notification de la succursale).
 */
final readonly class SwitchReminder
{
    public function __construct(
        private UpdateSetting $settings,
        private RuleSwitches $switches,
    ) {}

    /**
     * @throws EntitlementRefused
     */
    public function handle(int $branchId, string $row, string $who, bool $on, ?int $by = null): void
    {
        if (! in_array($row, ReminderGrid::rows(), true) || ! in_array($who, ReminderGrid::WHO, true)
            || ($who === 'client' && ReminderGrid::teamOnly($row))) {
            throw EntitlementRefused::because('reminder_cell');
        }

        if ($who === 'client') {
            $this->settings->handle(ReminderKind::from($row)->setting(), $on, SettingScope::Branch, $branchId, $by);

            return;
        }
        // « Direction » : le propriétaire et les directeurs, ensemble.
        foreach ($who === 'director' ? ReminderGrid::DIRECTION : [$who] as $role) {
            $this->switches->set(ReminderGrid::ruleCode($row), $branchId, $role, $on, $by);
        }
    }
}
