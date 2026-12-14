<?php

declare(strict_types=1);

namespace App\Modules\Shell\Queries;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Clients\Data\PreRegistrationCard;
use App\Modules\Shell\Data\ScanAction;
use App\Modules\Shell\Data\ScanCard;
use App\Modules\Shell\Data\ScanFact;
use App\Modules\Shell\Enums\ScanResult;
use App\Support\Branches\BranchContext;
use App\Support\Clients\AccessCheck;
use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientAccess;
use App\Support\I18n\Translate;
use App\Support\Ui\Initials;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * Ce que l'accueil voit quand une carte passe à la douchette ou devant la caméra : le client, si
 * on peut le laisser entrer et sinon pourquoi, et les gestes d'un clic (renouveler, ouvrir la
 * fiche, vendre). Un code inconnu propose de chercher ou de créer le client.
 */
final readonly class ScanLookup
{
    /** Assez pour le lien d'une carte sur téléphone (QR code), même sous un long nom de domaine. */
    public const int MAX_LENGTH = 160;

    /** Jours restants à partir desquels le chiffre passe en orange. */
    private const int SOON = 2;

    public function __construct(
        private Clients $clients,
        private BranchContext $context,
    ) {}

    /** Le code tel qu'une douchette ou une caméra le rend, sans espaces autour. */
    public static function normalize(string $raw): string
    {
        return mb_strtoupper(trim(mb_substr($raw, 0, self::MAX_LENGTH)));
    }

    public function lookup(string $raw): ScanCard
    {
        $code = self::normalize($raw);
        $client = $code === '' ? null : ($this->clients->find($code) ?? $this->clients->find((string) preg_replace('/[\s-]+/', '', $code)));
        if ($client === null) {
            $pre = $code === '' ? null : $this->clients->preRegistration($code);

            return $pre === null ? $this->unknown($code) : $this->preRegistration($code, $pre);
        }

        $check = $this->check($client->id);
        $refused = $check->verdict !== AccessVerdict::Allowed;
        $subtitle = implode(' · ', array_filter([$client->code, $check->offerName]));

        return new ScanCard(
            $code,
            $refused ? ScanResult::Refused : ScanResult::Allowed,
            $this->headline($check),
            $client->name,
            Initials::of($client->name),
            $subtitle,
            $this->facts($check, $client),
            $this->actions($check, $client),
            $client->photoUrl,
            $client->convention?->name,
            $client->convention?->color,
            $this->clients->toKnow($client->id),
            $this->clients->documentWarnings($client->id),
        );
    }

    private function check(int $personId): AccessCheck
    {
        if (! app()->bound(ClientAccess::class)) {
            return new AccessCheck(AccessVerdict::None);
        }

        return app(ClientAccess::class)->for([$personId], $this->context->id())[$personId] ?? new AccessCheck(AccessVerdict::None);
    }

    private function preRegistration(string $code, PreRegistrationCard $pre): ScanCard
    {
        $label = fn (string $key): string => Translate::text('shell::shell.scan.facts.'.$key);
        $actions = Gate::allows('clients.manage')
            ? [new ScanAction(Translate::text('shell::shell.scan.actions.resume'), 'user-plus', $pre->resumeUrl, true)]
            : [];

        return new ScanCard(
            $code,
            ScanResult::Pending,
            Translate::text('shell::shell.scan.pre_registration'),
            $pre->name,
            Initials::of($pre->name),
            Translate::text('shell::shell.scan.pre_registration_subtitle'),
            [
                new ScanFact($label('pre_since'), $pre->createdAt->settings(['locale' => app()->getLocale()])->diffForHumans()),
                new ScanFact($label('pre_until'), self::day($pre->expiresAt)),
            ],
            $actions,
            $pre->photoUrl,
        );
    }

    private function unknown(string $code): ScanCard
    {
        $actions = [new ScanAction(Translate::text('shell::shell.scan.actions.search'), 'search', null, true, $code)];
        if (Route::has('clients.create') && Gate::allows('clients.manage')) {
            $actions[] = new ScanAction(Translate::text('shell::shell.scan.actions.create'), 'user-plus', route('clients.create'));
        }

        return new ScanCard($code, ScanResult::Unknown, Translate::text('shell::shell.scan.unknown', ['code' => $code]), actions: $actions);
    }

    private function headline(AccessCheck $check): string
    {
        $key = 'shell::shell.scan.refused.';

        return match ($check->verdict) {
            AccessVerdict::Allowed => Translate::text('shell::shell.scan.allowed'),
            AccessVerdict::Paused => Translate::text($key.'paused', ['date' => self::day($check->pausedUntil)]),
            AccessVerdict::Elsewhere => Translate::text($key.'elsewhere', ['branch' => (string) $check->elsewhere]),
            AccessVerdict::Scheduled => Translate::text($key.'scheduled', ['date' => self::day($check->startsOn)]),
            AccessVerdict::Expired => trans_choice($key.'expired', (int) $check->daysAgo, ['count' => (int) $check->daysAgo]),
            AccessVerdict::None => Translate::text($key.'none'),
        };
    }

    /** @return list<ScanFact> */
    private function facts(AccessCheck $check, ClientCard $client): array
    {
        // La formule est déjà sous le nom : les faits disent le reste.
        $label = fn (string $key): string => Translate::text('shell::shell.scan.facts.'.$key);

        $facts = match ($check->verdict) {
            AccessVerdict::Allowed => $check->daysLeft === null
                ? []
                : [
                    new ScanFact($label('days_left'), (string) $check->daysLeft, $check->daysLeft <= self::SOON ? 'warning' : 'neutral'),
                    new ScanFact($label('ends'), self::day($check->endsOn)),
                ],
            AccessVerdict::Paused => [
                new ScanFact($label('paused_until'), self::day($check->pausedUntil), 'warning'),
                new ScanFact($label('ends'), self::day($check->endsOn)),
            ],
            AccessVerdict::Elsewhere => [
                new ScanFact($label('branch'), (string) $check->elsewhere, 'warning'),
                new ScanFact($label('ends'), self::day($check->endsOn)),
            ],
            AccessVerdict::Scheduled => [new ScanFact($label('starts'), self::day($check->startsOn))],
            AccessVerdict::Expired => [new ScanFact($label('ended'), self::day($check->endsOn), 'danger')],
            AccessVerdict::None => [],
        };

        if ($client->since !== null) {
            $facts[] = new ScanFact($label('since'), $client->since->settings(['locale' => app()->getLocale()])->isoFormat('MMM YYYY'));
        }

        return $facts;
    }

    /** @return list<ScanAction> */
    private function actions(AccessCheck $check, ClientCard $client): array
    {
        $actions = [];
        $canSell = Route::has('sales.create') && Gate::allows('sales.sell');
        if ($canSell && $check->renewOfferCode !== null) {
            $label = $check->renewPrice === null
                ? Translate::text('shell::shell.scan.actions.renew_plain')
                : Translate::text('shell::shell.scan.actions.renew', ['price' => $check->renewPrice->format(app()->getLocale())]);
            $actions[] = new ScanAction($label, 'refresh-cw', route('sales.create', ['client' => $client->code, 'offre' => $check->renewOfferCode]), true);
        }
        if (Route::has('clients.show') && Gate::allows('clients.view')) {
            $actions[] = new ScanAction(Translate::text('shell::shell.scan.actions.open'), 'user', route('clients.show', $client->publicId), $actions === []);
        }
        if ($canSell) {
            $actions[] = new ScanAction(Translate::text('shell::shell.scan.actions.sell'), 'shopping-bag', route('sales.create', ['client' => $client->code]));
        }

        return $actions;
    }

    private static function day(?CarbonImmutable $day): string
    {
        return $day?->settings(['locale' => app()->getLocale()])->isoFormat('D MMM YYYY') ?? '';
    }
}
