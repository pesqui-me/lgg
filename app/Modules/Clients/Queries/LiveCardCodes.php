<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Enums\CardPass;
use Carbon\CarbonImmutable;

/**
 * Le QR vivant de la carte sur téléphone : le lien de la carte suivi d'un code qui change toutes
 * les 30 secondes (/carte/{jeton}?q={période}.{signature}). La page reçoit d'avance les codes des
 * 6 prochaines heures : la carte marche sans réseau, et la clé ne quitte jamais le serveur. Au
 * scan, un code de plus d'une minute d'écart avec l'heure du serveur est périmé.
 */
final readonly class LiveCardCodes
{
    public const int PERIOD = 30;

    /** Périodes acceptées de part et d'autre de l'heure du serveur (horloge du téléphone, lecture lente). */
    public const int TOLERANCE = 2;

    public const int HOURS = 6;

    private const int SIG_LENGTH = 8;

    public static function window(CarbonImmutable $at): int
    {
        return intdiv($at->getTimestamp(), self::PERIOD);
    }

    public function sign(string $token, int $window): string
    {
        return substr(hash_hmac('sha256', 'card-live|'.strtolower($token).'|'.$window, (string) config('app.key')), 0, self::SIG_LENGTH);
    }

    /**
     * Les codes à venir pour la page du téléphone, à partir de la période en cours (moins une).
     *
     * @return array{start: int, period: int, now: int, sigs: list<string>}
     */
    public function schedule(string $token, ?CarbonImmutable $from = null): array
    {
        $now = $from ?? CarbonImmutable::now();
        $start = self::window($now) - 1;
        $count = intdiv(self::HOURS * 3600, self::PERIOD) + 2;
        $sigs = [];
        for ($i = 0; $i < $count; $i++) {
            $sigs[] = $this->sign($token, $start + $i);
        }

        return ['start' => $start, 'period' => self::PERIOD, 'now' => (int) $now->format('Uv'), 'sigs' => $sigs];
    }

    /** Le lien du QR vivant pour une période. */
    public function url(string $base, string $token, int $window): string
    {
        return $base.'?q='.$window.'.'.$this->sign($token, $window);
    }

    /** Ce que vaut le code lu (« q » absent : carte plastique ou lien fixe). */
    public function pass(string $token, ?string $q, ?CarbonImmutable $at = null): CardPass
    {
        if ($q === null || $q === '') {
            return CardPass::Fixed;
        }
        if (preg_match('/^(\d{1,12})\.([0-9a-f]{'.self::SIG_LENGTH.'})$/', strtolower($q), $m) !== 1) {
            return CardPass::Expired;
        }
        $window = (int) $m[1];
        if (! hash_equals($this->sign($token, $window), $m[2])) {
            return CardPass::Expired;
        }

        return abs($window - self::window($at ?? CarbonImmutable::now())) <= self::TOLERANCE ? CardPass::Live : CardPass::Expired;
    }
}
