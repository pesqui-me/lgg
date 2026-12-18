<?php

declare(strict_types=1);

namespace App\Modules\Clients\Data;

use App\Support\Clients\AccessCheck;
use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientSegment;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;

/**
 * La formule d'un client dans la liste, en une pastille et une ligne : « Expire dans 3 j » et
 * « Mensuel musculation ». Dit aussi s'il faut proposer de renouveler ou de relancer.
 */
final readonly class ListStatus
{
    /** Séances restantes à partir desquelles un carnet est « à renouveler ». */
    public const int FEW_SESSIONS = 2;

    /**
     * @param  string  $tone  success, warning, danger ou neutral
     */
    public function __construct(
        public string $label,
        public string $tone,
        public ?string $detail = null,
        public bool $renew = false,
        public bool $remind = false,
        public ?string $offerCode = null,
        public ?string $offerName = null,
        public ?CarbonImmutable $endsOn = null,
    ) {}

    public static function of(?AccessCheck $check): self
    {
        $t = fn (string $key, array $replace = []): string => Translate::text('clients::clients.list.state.'.$key, $replace);
        $count = fn (string $key, int $n): string => trans_choice('clients::clients.list.state.'.$key, $n, ['count' => $n]);
        $date = fn (?CarbonImmutable $d, string $format = 'D MMM'): string => $d?->settings(['locale' => app()->getLocale()])->isoFormat($format) ?? '';

        if ($check === null || $check->verdict === AccessVerdict::None) {
            return new self($t('none'), 'neutral', offerCode: $check?->renewOfferCode);
        }
        $offer = $check->offerName;
        $code = $check->renewOfferCode;

        return match ($check->verdict) {
            // Bloqué par le gérant : le motif d'abord, la formule ensuite (ses jours comptent toujours).
            AccessVerdict::Blocked => new self($t('blocked'), 'danger', implode(' · ', array_filter([$check->block?->reason, $offer]))),
            // Un carnet : ce qui compte, ce sont les séances ; à 2 séances, on propose le suivant.
            // Une séance à l'unité : elle ouvre la porte aujourd'hui, rien à relancer.
            AccessVerdict::Allowed => $check->single
                ? new self($t('single'), 'success', $offer)
                : ($check->sessionsLeft !== null
                ? ($check->sessionsLeft <= self::FEW_SESSIONS
                    ? new self($count('sessions', $check->sessionsLeft), 'warning', $offer, renew: true, offerCode: $code, offerName: $offer, endsOn: $check->endsOn)
                    : new self($count('sessions', $check->sessionsLeft), 'success', $offer, endsOn: $check->endsOn))
                : ($check->daysLeft === null
                ? new self($t('active_open'), 'success', $offer)
                // La suite est déjà payée : rien à relancer, on dit jusqu'où il est couvert.
                : ($check->thenUntil !== null
                    ? new self($count('active', $check->daysLeft), 'success', $t('then', ['offer' => (string) $offer, 'next' => (string) $check->thenOffer, 'date' => $date($check->thenUntil)]))
                    : ($check->daysLeft <= ClientSegment::ENDING_DAYS
                    ? new self($count('ending', $check->daysLeft), 'warning', $offer, renew: true, offerCode: $code, offerName: $offer, endsOn: $check->endsOn)
                    : new self($count('active', $check->daysLeft), 'success', $offer))))),
            // Hors de ses heures d'accès en ce moment : son droit reste valable, la liste le dit.
            AccessVerdict::OffHours => $check->sessionsLeft !== null
                ? new self($count('sessions', $check->sessionsLeft), 'success', $offer, endsOn: $check->endsOn)
                : ($check->daysLeft === null
                ? new self($t('active_open'), 'success', $offer)
                : new self($count('active', $check->daysLeft), 'success', $offer)),
            AccessVerdict::Exhausted => new self($t('exhausted'), 'danger', $offer, renew: true, remind: true, offerCode: $code, offerName: $offer, endsOn: $check->endsOn),
            AccessVerdict::Paused => new self(
                $check->pausedUntil === null ? $t('paused') : $t('paused_until', ['date' => $date($check->pausedUntil)]),
                'neutral',
                $check->thenUntil !== null
                    ? $t('then', ['offer' => (string) $offer, 'next' => (string) $check->thenOffer, 'date' => $date($check->thenUntil)])
                    : $offer,
            ),
            AccessVerdict::Elsewhere => new self($t('elsewhere', ['branch' => (string) $check->elsewhere]), 'neutral', $offer),
            AccessVerdict::Scheduled => new self($t('scheduled', ['date' => $date($check->startsOn)]), 'neutral', $offer),
            AccessVerdict::Expired => $check->daysAgo !== null && $check->daysAgo <= ClientSegment::LAPSED_DAYS
                ? new self($count('lapsed', $check->daysAgo), 'danger', $offer, renew: true, remind: true, offerCode: $code, offerName: $offer, endsOn: $check->endsOn)
                : new self($t('none'), 'neutral', $t('former', ['offer' => (string) $offer, 'date' => $date($check->endsOn, 'MMM YYYY')]), offerCode: $code),
        };
    }
}
