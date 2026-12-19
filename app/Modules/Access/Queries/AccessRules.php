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

    /** L'accueil peut « laisser entrer quand même » un client refusé (motif obligatoire). */
    public const string LET_IN = 'access.let_in';

    /** Fois par client et par mois où l'accueil laisse entrer sans le code du gérant (0 : toujours le code). */
    public const string LET_IN_FREE = 'access.let_in_free';

    public const int DEFAULT_LET_IN_FREE = 1;

    public const array LET_IN_FREE_CHOICES = [0, 1, 2, 3];

    public const int LET_IN_FREE_MAX = 10;

    /** Les refus qu'on peut passer outre ; un accès bloqué demande toujours le code du gérant. */
    public const array LET_IN_VERDICTS = ['expired', 'none', 'exhausted', 'paused', 'elsewhere', 'off_hours', 'scheduled', 'blocked'];

    /** Un QR de carte sur téléphone périmé (capture d'écran) est refusé au scan. */
    public const string LIVE_QR = 'access.live_qr';

    /** Minutes entre deux salles sous lesquelles une même carte est signalée « carte prêtée ? » (0 : jamais). */
    public const string LENT_MINUTES = 'access.lent_minutes';

    public const int DEFAULT_LENT = 30;

    public const array LENT_CHOICES = [0, 15, 30, 60, 120];

    public const int LENT_MAX = 240;

    /** Places dans la salle (0 : pas de limite connue). Le gérant est prévenu à 90 %. */
    public const string CAPACITY = 'access.capacity';

    public const int CAPACITY_MAX = 5000;

    public const int FULL_PERCENT = 90;

    /** Le poste d'accueil garde la liste du jour et continue de scanner sans internet. */
    public const string OFFLINE_DESK = 'access.offline_desk';

    public function __construct(private Settings $settings) {}

    public function liveQr(int $branchId): bool
    {
        return (bool) $this->settings->get(self::LIVE_QR, $branchId);
    }

    public function capacity(int $branchId): int
    {
        return max(0, min(self::CAPACITY_MAX, (int) $this->settings->get(self::CAPACITY, $branchId)));
    }

    public function offlineDesk(int $branchId): bool
    {
        return (bool) $this->settings->get(self::OFFLINE_DESK, $branchId);
    }

    public function lentMinutes(int $branchId): int
    {
        return max(0, min(self::LENT_MAX, (int) $this->settings->get(self::LENT_MINUTES, $branchId)));
    }

    public function letIn(int $branchId): bool
    {
        return (bool) $this->settings->get(self::LET_IN, $branchId);
    }

    public function letInFree(int $branchId): int
    {
        return max(0, min(self::LET_IN_FREE_MAX, (int) $this->settings->get(self::LET_IN_FREE, $branchId)));
    }

    public function exitOnRescan(int $branchId): bool
    {
        return (bool) $this->settings->get(self::EXIT_ON_RESCAN, $branchId);
    }

    public function stayMinutes(int $branchId): int
    {
        return max(self::STAY_MIN, min(self::STAY_MAX, (int) $this->settings->get(self::STAY_MINUTES, $branchId)));
    }
}
