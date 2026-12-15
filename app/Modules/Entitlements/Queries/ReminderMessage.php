<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Entitlements\Data\ReminderContent;
use App\Modules\Entitlements\Enums\ReminderKind;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Branding;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;

/**
 * Le texte des rappels automatiques envoyés aux clients. Le lien « Mon abonnement » renouvelle
 * en ligne quand c'est possible (abonnement, paiement en ligne actif) ; sinon le message renvoie
 * à l'accueil. Les mêmes textes, avec des {mots} à la place des valeurs, servent d'aperçu dans
 * Réglages › Abonnements.
 */
final readonly class ReminderMessage
{
    private const string KEY = 'entitlements::entitlements.reminders.mail.';

    public function __construct(
        private Clients $clients,
        private MemberRenewal $renewal,
        private Branding $branding,
        private Branches $branches,
    ) {}

    public function for(ReminderKind $kind, Entitlement $right, ClientCard $card, CarbonImmutable $dueOn, string $locale): ReminderContent
    {
        $date = fn (?CarbonImmutable $day): string => $day === null ? '' : $day->settings(['locale' => $locale])->isoFormat('dddd D MMMM');
        $online = $kind !== ReminderKind::PauseEnds && $kind !== ReminderKind::PassLow
            && $this->renewal->offer($right, $right->person_id, $locale) !== null;
        $left = (int) ($right->sessionsLeft() ?? 0);

        return $this->compose($kind, [
            'name' => $card->firstName !== '' ? $card->firstName : explode(' ', $card->name)[0],
            'offer' => $right->offer_name,
            'date' => $date($kind === ReminderKind::PassLow ? $right->endsOn() : $dueOn),
            'club' => $this->branding->current()->name,
            'branch' => $this->branches->names([$right->branch_id])[$right->branch_id] ?? '',
        ], $online, $this->clients->phoneLink($right->person_id), $left, $kind === ReminderKind::PassLow && $right->endsOn() !== null, $locale);
    }

    /** Aperçu pour la direction : {prénom}, {formule}… à la place des valeurs. */
    public function sample(ReminderKind $kind, string $branch, string $locale, bool $online): ReminderContent
    {
        $word = fn (string $key): string => '{'.Translate::text('entitlements::entitlements.reminders.words.'.$key, [], $locale).'}';

        return $this->compose($kind, [
            'name' => $word('name'),
            'offer' => $word('offer'),
            'date' => $word('date'),
            'club' => $this->branding->current()->name,
            'branch' => $branch,
        ], $online, $word('link'), FollowUps::FEW_SESSIONS, $kind === ReminderKind::PassLow, $locale);
    }

    /**
     * @param  array{name: string, offer: string, date: string, club: string, branch: string}  $values
     */
    private function compose(ReminderKind $kind, array $values, bool $online, ?string $url, int $left, bool $passEnds, string $locale): ReminderContent
    {
        $t = fn (string $key, array $replace = []): string => Translate::text(self::KEY.$key, $values + $replace, $locale);
        $k = $kind->value;
        // Seul un abonnement se renouvelle en ligne ; une pause ou un carnet renvoient à « Mon abonnement ».
        $online = $online && $kind !== ReminderKind::PauseEnds && $kind !== ReminderKind::PassLow;

        if ($kind === ReminderKind::PassLow) {
            $subject = trans_choice(self::KEY.'pass_low.subject', $left, $values + ['count' => $left], $locale);
            $lines = [trans_choice(self::KEY.'pass_low.intro', $left, $values + ['count' => $left], $locale).($passEnds ? ' '.$t('pass_low.until') : '')];
            $lines[] = $t('pass_low.then');
        } else {
            $subject = $t($k.'.subject');
            $lines = [$t($k.'.intro')];
            if ($kind === ReminderKind::PauseEnds) {
                $lines[] = $t('pause_ends.then');
            } else {
                $ended = $kind === ReminderKind::Ended;
                $lines[] = $online ? $t($ended ? 'online_ended' : 'online') : $t($ended ? 'desk_ended' : 'desk');
            }
        }

        $button = match (true) {
            $url === null => null,
            $online => $t($kind === ReminderKind::Ended ? 'button_back' : 'button_renew'),
            $kind === ReminderKind::PassLow => $t('button_pass'),
            default => $t('button_view'),
        };

        return new ReminderContent(
            subject: $subject,
            greeting: $t('greeting'),
            lines: $lines,
            button: $button,
            url: $url,
            sign: $t('sign'),
            club: $values['club'],
            note: $t('note'),
        );
    }
}
