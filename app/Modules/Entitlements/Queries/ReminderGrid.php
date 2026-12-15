<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Entitlements\Data\ReminderContent;
use App\Modules\Entitlements\Enums\ReminderKind;
use App\Support\Notifications\RuleSwitches;

/**
 * La grille « Qui est prévenu, et quand » de Réglages › Abonnements : pour chaque moment, le
 * client (e-mail, réglage de la succursale) et les rôles de l'équipe (règles de notification).
 */
final readonly class ReminderGrid
{
    /** Colonnes : le client, puis les rôles prévenus dans NOGYM. */
    public const array WHO = ['client', 'reception', 'manager', 'director'];

    /** Ligne sans message au client : la demande vient de lui. */
    public const string PAUSE_REQUESTED = 'pause_requested';

    public const string PAUSE_REQUESTED_RULE = 'entitlements.pause_requested.desk';

    public function __construct(
        private BranchRules $rules,
        private RuleSwitches $switches,
        private ReminderMessage $message,
    ) {}

    /**
     * Les lignes, dans l'ordre de la vie d'un abonnement.
     *
     * @return list<string>
     */
    public static function rows(): array
    {
        return [
            ReminderKind::EndsSoon->value,
            ReminderKind::EndsTomorrow->value,
            ReminderKind::Ended->value,
            self::PAUSE_REQUESTED,
            ReminderKind::PauseEnds->value,
            ReminderKind::PassLow->value,
        ];
    }

    /** Règle de notification de l'équipe pour cette ligne. */
    public static function ruleCode(string $row): string
    {
        return $row === self::PAUSE_REQUESTED ? self::PAUSE_REQUESTED_RULE : ReminderKind::from($row)->ruleCode();
    }

    /**
     * Qui est prévenu, par colonne ; null = sans objet (pas de message au client).
     *
     * @return array<string, bool|null>
     */
    public function state(string $row, int $branchId): array
    {
        $roles = $this->switches->roles(self::ruleCode($row), $branchId);
        $state = ['client' => $row === self::PAUSE_REQUESTED ? null : $this->rules->reminds(ReminderKind::from($row), $branchId)];
        foreach (array_slice(self::WHO, 1) as $role) {
            $state[$role] = in_array($role, $roles, true);
        }

        return $state;
    }

    /**
     * @return list<array{row: string, state: array<string, bool|null>, preview: ReminderContent|null}>
     */
    public function for(int $branchId, string $branchName, string $locale, bool $online): array
    {
        $grid = [];
        foreach (self::rows() as $row) {
            $grid[] = [
                'row' => $row,
                'state' => $this->state($row, $branchId),
                'preview' => $row === self::PAUSE_REQUESTED ? null : $this->message->sample(ReminderKind::from($row), $branchName, $locale, $online),
            ];
        }

        return $grid;
    }
}
