<?php

declare(strict_types=1);

namespace App\Modules\Access\Queries;

use App\Modules\Organization\Contracts\Settings;

/**
 * Les règles d'accès réglables par salle (Réglages › Accès).
 */
final readonly class AccessRules
{
    /** Le 2e passage de la carte note la sortie (allumé par défaut, choix du 18 déc.). */
    public const string EXIT_ON_RESCAN = 'access.exit_on_rescan';

    /** Sans sortie notée, un client quitte « En salle » après ce nombre de minutes. */
    public const string STAY_MINUTES = 'access.stay_minutes';

    public const int DEFAULT_STAY = 120;

    /** Les durées proposées à l'écran, en minutes. */
    public const array STAY_CHOICES = [60, 90, 120, 180, 240];

    public const int STAY_MIN = 30;

    public const int STAY_MAX = 720;

    /**
     * Une carte repassée moins de 15 minutes après l'entrée est la même entrée (rien n'est compté) ;
     * la sortie au 2e passage ne vaut qu'après ce délai.
     */
    public const int REPEAT_MINUTES = 15;

    public function __construct(private Settings $settings) {}

    public function exitOnRescan(int $branchId): bool
    {
        return (bool) $this->settings->get(self::EXIT_ON_RESCAN, $branchId);
    }

    public function stayMinutes(int $branchId): int
    {
        return max(self::STAY_MIN, min(self::STAY_MAX, (int) $this->settings->get(self::STAY_MINUTES, $branchId)));
    }
}
