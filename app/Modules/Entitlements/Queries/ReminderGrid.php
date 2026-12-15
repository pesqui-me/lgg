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

    /** La colonne « Direction » : le propriétaire et les directeurs. */
    public const array DIRECTION = ['owner', 'director'];

    /** Ligne sans message au client : la demande vient de lui. */
    public const string PAUSE_REQUESTED = 'pause_requested';

    public const string PAUSE_REQUESTED_RULE = 'entitlements.pause_requested.desk';

    /** Les gestes de l'équipe : jours offerts par le gérant, et ses demandes à la direction. */
    public const string DAYS_GIFTED = 'days_gifted';

    public const string GIFT_REQUESTED = 'gift_requested';

    /** Accès bloqué par le gérant, et client bloqué qui se présente à l'accueil. */
    public const string ACCESS_BLOCKED = 'access_blocked';

    public const string BLOCKED_AT_DESK = 'blocked_at_desk';

    /** Fermeture exceptionnelle notée par la direction. */
    public const string BRANCH_CLOSED = 'branch_closed';

    /** Un abonnement transféré par la direction, vers cette salle. */
    public const string TRANSFERRED = 'transferred';

    /** Le point du lundi au gérant et à la direction. */
    public const string WEEKLY_REPORT = 'weekly_report';

    /**
     * Lignes pour l'équipe seule (pas de message au client), avec leur règle de notification.
     *
     * @var array<string, string>
     */
    public const array TEAM_ROWS = [
        self::PAUSE_REQUESTED => self::PAUSE_REQUESTED_RULE,
        self::GIFT_REQUESTED => 'entitlements.gift_requested.direction',
        self::DAYS_GIFTED => 'entitlements.days_gifted.direction',
        self::ACCESS_BLOCKED => 'entitlements.access_blocked.direction',
        self::BLOCKED_AT_DESK => 'entitlements.blocked_at_desk.manager',
        self::BRANCH_CLOSED => 'entitlements.branch_closed.team',
        self::TRANSFERRED => 'entitlements.transferred.team',
        self::WEEKLY_REPORT => 'entitlements.weekly_report.team',
    ];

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
            self::GIFT_REQUESTED,
            self::DAYS_GIFTED,
            self::ACCESS_BLOCKED,
            self::BLOCKED_AT_DESK,
            self::BRANCH_CLOSED,
            self::TRANSFERRED,
            self::WEEKLY_REPORT,
        ];
    }

    /** Une ligne sans message au client. */
    public static function teamOnly(string $row): bool
    {
        return array_key_exists($row, self::TEAM_ROWS);
    }

    /** Règle de notification de l'équipe pour cette ligne. */
    public static function ruleCode(string $row): string
    {
        return self::TEAM_ROWS[$row] ?? ReminderKind::from($row)->ruleCode();
    }

    /**
     * Qui est prévenu, par colonne ; null = sans objet (pas de message au client).
     *
     * @return array<string, bool|null>
     */
    public function state(string $row, int $branchId): array
    {
        $roles = $this->switches->roles(self::ruleCode($row), $branchId);
        $state = ['client' => self::teamOnly($row) ? null : $this->rules->reminds(ReminderKind::from($row), $branchId)];
        foreach (array_slice(self::WHO, 1) as $role) {
            $state[$role] = $role === 'director'
                ? array_intersect(self::DIRECTION, $roles) !== []
                : in_array($role, $roles, true);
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
                'preview' => self::teamOnly($row) ? null : $this->message->sample(ReminderKind::from($row), $branchName, $locale, $online),
            ];
        }

        return $grid;
    }
}
