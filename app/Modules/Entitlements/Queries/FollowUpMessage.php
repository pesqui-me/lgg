<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Organization\Contracts\Branding;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;

/**
 * Le message WhatsApp d'une relance, déjà écrit, dans la langue de l'accueil : la fin de
 * l'abonnement (ou les séances qui restent sur le carnet), puis le lien « Mon abonnement » pour
 * renouveler à la suite depuis le téléphone quand c'est possible, sinon l'invitation à passer à
 * l'accueil. Le lien n'est créé (jeton de la carte) qu'au moment d'écrire le message.
 */
final readonly class FollowUpMessage
{
    public function __construct(
        private Clients $clients,
        private MemberRenewal $renewal,
        private Branding $branding,
        private BranchToday $today,
    ) {}

    public function for(Entitlement $right, string $locale): string
    {
        $card = $this->clients->findById($right->person_id);
        $name = $card === null ? '' : ($card->firstName !== '' ? $card->firstName : explode(' ', $card->name)[0]);
        $base = ['name' => $name, 'offer' => $right->offer_name, 'club' => $this->branding->current()->name];
        $t = fn (string $key, array $replace = []): string => Translate::text('entitlements::entitlements.renewals.wa.'.$key, $base + $replace);
        $date = fn (CarbonImmutable $day): string => $day->settings(['locale' => $locale])->isoFormat('dddd D MMMM');
        $ends = $right->endsOn();

        if ($right->kind === OfferKind::Pass) {
            $left = (int) $right->sessionsLeft();
            $first = $left === 0
                ? $t('pass_empty')
                : trans_choice('entitlements::entitlements.renewals.wa.pass_left', $left, $base + ['count' => $left]);
            if ($left > 0 && $ends !== null) {
                $first .= ' '.$t('pass_until', ['date' => $date($ends)]);
            }

            return $first.' '.$t('pass_desk').' '.$t('sign');
        }

        // Un abonnement relancé a toujours une fin ; sans elle, on parle d'aujourd'hui.
        $today = $this->today->handle($right->branch_id);
        $ends ??= $today;
        $days = (int) $today->diffInDays($ends, false);
        $first = match (true) {
            $days < 0 => $t('ended', ['date' => $date($ends)]),
            $days === 0 => $t('ends_today'),
            default => $t('ends', ['date' => $date($ends)]),
        };
        $link = $this->renewal->offer($right, $right->person_id, $locale) === null ? null : $this->clients->phoneLink($right->person_id);
        $then = $link !== null
            ? $t($days < 0 ? 'link_ended' : 'link', ['link' => $link])
            : $t($days < 0 ? 'desk_ended' : 'desk');

        return $first.' '.$then.' '.$t('sign');
    }
}
