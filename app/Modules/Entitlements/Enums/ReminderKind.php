<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Enums;

/**
 * Les moments où le client reçoit un rappel automatique, et où l'équipe est prévenue.
 * Chacun s'allume ou s'éteint par succursale (Réglages › Abonnements).
 */
enum ReminderKind: string
{
    /** Abonnement : 7 jours avant la fin (pas pour une formule de moins de 2 semaines). */
    case EndsSoon = 'ends_soon';
    /** Abonnement : la veille, quand il finit demain. */
    case EndsTomorrow = 'ends_tomorrow';
    /** Abonnement fini depuis 3 jours sans être renouvelé. */
    case Ended = 'ended';
    /** Pause : 3 jours avant la reprise. */
    case PauseEnds = 'pause_ends';
    /** Carnet : plus que 2 séances (ou 1). */
    case PassLow = 'pass_low';

    /** Réglage de la succursale : le client reçoit-il ce rappel ? */
    public function setting(): string
    {
        return 'entitlements.remind_'.$this->value;
    }

    /** Événement notifiable : l'équipe prévenue (règles de notification). */
    public function eventKey(): string
    {
        return 'entitlements.reminder_'.$this->value;
    }

    /** Règle de notification par défaut de cet événement. */
    public function ruleCode(): string
    {
        return $this->eventKey().'.team';
    }

    /** Un seul message par jour et par client : le plus pressant part. */
    public function priority(): int
    {
        return match ($this) {
            self::EndsTomorrow => 0,
            self::Ended => 1,
            self::EndsSoon => 2,
            self::PauseEnds => 3,
            self::PassLow => 4,
        };
    }

    /** Onglet de Relances où l'équipe retrouve ces clients. */
    public function tab(): string
    {
        return match ($this) {
            self::PauseEnds => 'pauses',
            self::PassLow => 'carnets',
            default => 'fin',
        };
    }
}
