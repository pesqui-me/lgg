<?php

declare(strict_types=1);

namespace App\Modules\Shell\Queries;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Clients\Data\PreRegistrationCard;
use App\Modules\Clients\Enums\CardPass;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Shell\Data\ScanAction;
use App\Modules\Shell\Data\ScanCard;
use App\Modules\Shell\Data\ScanFact;
use App\Modules\Shell\Enums\ScanResult;
use App\Support\Access\GuestRule;
use App\Support\Access\LetInRule;
use App\Support\Access\PassageExit;
use App\Support\Access\PassageGuest;
use App\Support\Access\PassageLent;
use App\Support\Access\PassageLetIn;
use App\Support\Access\Passages;
use App\Support\Branches\BranchContext;
use App\Support\Clients\AccessAlerts;
use App\Support\Clients\AccessCheck;
use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientAccess;
use App\Support\Clients\ClientEntries;
use App\Support\Clients\ClientEntry;
use App\Support\Clients\ClientSegment;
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

    /** Le verdict noté au journal pour un QR de téléphone périmé (capture d'écran). */
    public const string QR_EXPIRED = 'qr_expired';

    /** Jours restants à partir desquels le chiffre passe en orange. */
    private const int SOON = 2;

    public function __construct(
        private Clients $clients,
        private BranchContext $context,
        private Branches $branches,
    ) {}

    /** Le code tel qu'une douchette ou une caméra le rend, sans espaces autour. */
    public static function normalize(string $raw): string
    {
        return mb_strtoupper(trim(mb_substr($raw, 0, self::MAX_LENGTH)));
    }

    /**
     * La fiche d'un code lu. Avec l'entrée que le scan vient de noter, la fiche dit ce qui a été
     * compté (« Entrée · 1 séance comptée »), ce qui reste et comment l'annuler.
     */
    public function lookup(string $raw, ?ClientEntry $entry = null): ScanCard
    {
        $code = self::normalize($raw);
        $client = $code === '' ? null : ($this->clients->find($code) ?? $this->clients->find((string) preg_replace('/[\s-]+/', '', $code)));
        if ($client === null) {
            $pre = $code === '' ? null : $this->clients->preRegistration($code);

            return $pre === null ? $this->unknown($code) : $this->preRegistration($code, $pre);
        }

        $check = $this->check($client->id);
        if ($entry !== null && $entry->personId === $client->id) {
            return $this->entered($code, $client, $check, $entry);
        }
        // QR de carte sur téléphone périmé : une capture d'écran, peut-être envoyée à un ami.
        if ($this->expiredQr($code)) {
            return $this->expired($code, $client, $check);
        }

        $refused = $check->verdict !== AccessVerdict::Allowed;
        $paused = $check->verdict === AccessVerdict::Paused && $this->canEnter() && Gate::allows('entitlements.pause');
        $subtitle = implode(' · ', array_filter([$client->code, $check->offerName]));
        $t = fn (string $key, array $replace = []): string => Translate::text('shell::shell.scan.entry.'.$key, $replace);
        $actions = $this->actions($check, $client, resume: $paused);
        // Refusé : « Laisser entrer » quand la salle le permet (motif, et au-delà le code du gérant).
        if ($refused && $this->letInRule($client->id, $check->verdict->value) !== null) {
            $actions[] = new ScanAction($t('let_in'), 'user-check', null, call: 'openLetIn');
        }

        return new ScanCard(
            $code,
            $refused ? ScanResult::Refused : ScanResult::Allowed,
            $this->headline($check),
            $client->name,
            Initials::of($client->name),
            $subtitle,
            $this->facts($check, $client),
            $actions,
            $client->photoUrl,
            $client->convention?->name,
            $client->convention?->color,
            $this->clients->toKnow($client->id),
            $this->clients->documentWarnings($client->id),
            $client->id,
            self::dots($check->sessionsTotal, $check->sessionsLeft),
            match (true) {
                $check->block !== null => $check->block->advice,
                $paused => $t('info.paused'),
                $check->verdict === AccessVerdict::OffHours => $t('info.off_hours', ['hours' => (string) $check->hours]),
                default => null,
            },
            match (true) {
                $check->block !== null => 'danger',
                $check->verdict === AccessVerdict::OffHours => 'warning',
                default => 'neutral',
            },
            match ($check->verdict) {
                AccessVerdict::Exhausted => $t('foot.exhausted'),
                AccessVerdict::Blocked => $t('foot.blocked'),
                default => null,
            },
            $check->verdict->value,
        );
    }

    /** Le code lu est-il le QR périmé d'une carte sur téléphone, dans une salle qui le refuse ? */
    private function expiredQr(string $code): bool
    {
        $branchId = $this->context->id();

        return $branchId !== null && app()->bound(Passages::class)
            && $this->clients->cardPass($code) === CardPass::Expired
            && app(Passages::class)->liveQr($branchId);
    }

    /**
     * La fiche d'un QR périmé : le client et sa photo pour comparer, refusé. Sa carte plastique, ou
     * sa carte ouverte sur son téléphone, passe tout de suite ; le refus est noté au journal.
     */
    private function expired(string $code, ClientCard $client, AccessCheck $check): ScanCard
    {
        $t = fn (string $key, array $replace = []): string => Translate::text('shell::shell.scan.entry.'.$key, $replace);

        return new ScanCard(
            $code,
            ScanResult::Refused,
            $t('qr_expired'),
            $client->name,
            Initials::of($client->name),
            implode(' · ', array_filter([$client->code, $check->offerName])),
            $this->facts($check, $client),
            array_values(array_filter($this->actions($check, $client), fn (ScanAction $a): bool => $a->call === null)),
            $client->photoUrl,
            $client->convention?->name,
            $client->convention?->color,
            $this->clients->toKnow($client->id),
            [],
            $client->id,
            info: $t('info.qr_expired'),
            infoTone: 'danger',
            verdict: self::QR_EXPIRED,
        );
    }

    private function lentCard(int $personId): ?PassageLent
    {
        $branchId = $this->context->id();

        return $branchId === null || ! app()->bound(Passages::class) ? null : app(Passages::class)->lentCard($personId, $branchId);
    }

    /**
     * Peut-on laisser entrer ce client refusé, et à quelles conditions (null : non).
     */
    public function letInRule(int $personId, string $verdict): ?LetInRule
    {
        $branchId = $this->context->id();
        if ($branchId === null || ! $this->canEnter() || ! Gate::allows('access.view') || ! app()->bound(Passages::class)) {
            return null;
        }
        $by = auth()->id();

        return app(Passages::class)->letInRule($personId, $branchId, $verdict, is_int($by) ? $by : null);
    }

    /**
     * La fiche d'un client laissé entrer : le motif, le gérant prévenu, « à régulariser », et
     * « Annuler » pendant 15 minutes.
     */
    public function letIn(ScanCard $card, PassageLetIn $let): ScanCard
    {
        $t = fn (string $key, array $replace = []): string => Translate::text('shell::shell.scan.let_in.'.$key, $replace);
        $timezone = $this->context->id() === null ? (string) config('app.timezone') : ($this->branches->timezone((int) $this->context->id()) ?? (string) config('app.timezone'));
        $cancelled = $let->cancelledAt !== null;
        $motive = $let->note ?? Translate::text('shell::shell.scan.let_in.motives.'.$let->motive->value);

        $actions = array_values(array_filter($card->actions, fn (ScanAction $a): bool => $a->call === null));
        if ($let->undoable() && $this->canEnter()) {
            array_unshift($actions, new ScanAction($t('undo'), 'undo-2', null, call: 'undoLetIn'));
        }

        return new ScanCard(
            $card->code,
            $cancelled ? ScanResult::Undone : ScanResult::Allowed,
            $cancelled ? $t('cancelled') : $t('headline', ['motive' => $motive]),
            $card->name,
            $card->initials,
            $card->subtitle,
            $card->facts,
            $actions,
            $card->photoUrl,
            $card->partner,
            $card->partnerColor,
            $card->notes,
            $card->warnings,
            $card->personId,
            $card->sessions,
            $cancelled ? null : $t('info'),
            'warning',
            $cancelled ? null : ($let->undoable() ? $t('foot_undo', ['time' => $let->undoUntil()->setTimezone($timezone)->format('H:i')]) : $t('foot')),
            $card->verdict,
        );
    }

    /**
     * Les invités du membre ce mois-ci, quand sa formule en inclut et que l'accueil peut les faire
     * entrer (null : pas d'invité possible ici).
     */
    public function guestRule(int $personId, ?AccessCheck $check = null): ?GuestRule
    {
        $branchId = $this->context->id();
        if ($branchId === null || ! $this->canEnter() || ! Gate::allows('access.view') || ! app()->bound(Passages::class)) {
            return null;
        }
        $check ??= $this->check($personId);
        if (! $check->verdict->allowed() || $check->guests === 0) {
            return null;
        }

        return app(Passages::class)->guestRule($personId, $branchId, $check->guests);
    }

    /**
     * La fiche du membre après « Entrer avec un invité » : qui est entré avec lui, le combientième
     * du mois, et l'annulation pendant 15 minutes.
     */
    public function guest(ScanCard $card, PassageGuest $guest): ScanCard
    {
        $t = fn (string $key, array $replace = []): string => Translate::text('shell::shell.scan.guest.'.$key, $replace);
        $timezone = $this->context->id() === null ? (string) config('app.timezone') : ($this->branches->timezone((int) $this->context->id()) ?? (string) config('app.timezone'));
        $cancelled = $guest->cancelledAt !== null;
        $actions = array_values(array_filter($card->actions, fn (ScanAction $a): bool => $a->call === null));
        if ($guest->undoable() && $this->canEnter()) {
            array_unshift($actions, new ScanAction($t('undo'), 'undo-2', null, call: 'undoGuest'));
        }

        return new ScanCard(
            $card->code,
            $cancelled ? ScanResult::Undone : ScanResult::Allowed,
            $cancelled ? $t('cancelled', ['name' => $guest->guestName]) : $t('headline', ['name' => $guest->guestName]),
            $card->name,
            $card->initials,
            $card->subtitle,
            $card->facts,
            $actions,
            $card->photoUrl,
            $card->partner,
            $card->partnerColor,
            $card->notes,
            $card->warnings,
            $card->personId,
            $card->sessions,
            $cancelled ? null : $t('info', ['n' => $guest->number, 'allowed' => $guest->allowed]),
            'success',
            $cancelled ? null : ($guest->undoable() ? $t('foot_undo', ['time' => $guest->undoUntil()->setTimezone($timezone)->format('H:i')]) : null),
            $card->verdict,
        );
    }

    /**
     * La fiche après une sortie (carte repassée par un client en salle) : combien de temps il est
     * resté, et « Annuler la sortie » si c'était une erreur.
     */
    public function exited(ScanCard $card, PassageExit $exit): ScanCard
    {
        $t = fn (string $key, array $replace = []): string => Translate::text('shell::shell.scan.exit.'.$key, $replace);
        $timezone = $this->context->id() === null ? (string) config('app.timezone') : ($this->branches->timezone((int) $this->context->id()) ?? (string) config('app.timezone'));
        $time = fn (CarbonImmutable $at): string => $at->setTimezone($timezone)->format('H:i');
        $minutes = $exit->minutes();
        $stayed = $minutes < 60
            ? $t('minutes', ['m' => $minutes])
            : $t('hours', ['h' => intdiv($minutes, 60), 'm' => str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT)]);
        $cancelled = $exit->cancelledAt !== null;

        // Les gestes de la fiche restent (ouvrir, renouveler) ; ceux qui font entrer ou préviennent, non.
        $actions = array_values(array_filter($card->actions, fn (ScanAction $a): bool => $a->call === null));
        if (! $cancelled && $this->canEnter()) {
            array_unshift($actions, new ScanAction($t('undo'), 'undo-2', null, call: 'undoExit'));
        }

        return new ScanCard(
            $card->code,
            $cancelled ? ScanResult::Undone : ScanResult::Exited,
            $cancelled ? $t('cancelled') : $t('headline', ['duration' => $stayed]),
            $card->name,
            $card->initials,
            $card->subtitle,
            [
                new ScanFact($t('entered_at'), $time($exit->enteredAt)),
                new ScanFact($t('left_at'), $time($exit->leftAt)),
            ],
            $actions,
            $card->photoUrl,
            $card->partner,
            $card->partnerColor,
            $card->notes,
            $card->warnings,
            $card->personId,
            foot: $cancelled ? null : $t('foot'),
        );
    }

    /** La fiche juste après l'entrée : ce qui est compté, ce qui reste, et le conseil du moment. */
    private function entered(string $code, ClientCard $client, AccessCheck $check, ClientEntry $entry): ScanCard
    {
        $t = fn (string $key, array $replace = []): string => Translate::text('shell::shell.scan.entry.'.$key, $replace);
        $timezone = $this->context->id() === null ? (string) config('app.timezone') : ($this->branches->timezone((int) $this->context->id()) ?? (string) config('app.timezone'));
        $time = fn (CarbonImmutable $at): string => $at->setTimezone($timezone)->format('H:i');
        $label = fn (string $key): string => Translate::text('shell::shell.scan.facts.'.$key);
        $subtitle = implode(' · ', array_filter([$client->code, $entry->offerName]));
        $dots = self::dots($entry->sessionsTotal, $entry->sessionsLeft);
        $left = (int) $entry->sessionsLeft;

        if ($entry->undoneAt !== null) {
            return new ScanCard(
                $code,
                ScanResult::Undone,
                $entry->counted ? $t('undone_session') : $t('undone'),
                $client->name,
                Initials::of($client->name),
                $subtitle,
                actions: $this->actions($check, $client),
                photoUrl: $client->photoUrl,
                partner: $client->convention?->name,
                partnerColor: $client->convention?->color,
                personId: $client->id,
                sessions: $dots,
                info: $entry->counted ? trans_choice('shell::shell.scan.entry.info.given_back', $left, ['count' => $left]) : null,
            );
        }

        $ending = ! $entry->counted && $check->daysLeft !== null && $check->thenUntil === null && $check->daysLeft <= ClientSegment::ENDING_DAYS;
        $facts = $entry->counted
            ? self::sessionFacts($left, (int) $entry->sessionsTotal, $entry->validUntil, $left <= self::SOON ? 'warning' : 'neutral')
            : $this->facts($check, $client);
        $info = match (true) {
            $entry->counted && $left === 0 => $t('info.last'),
            $entry->counted && $left <= 2 => trans_choice('shell::shell.scan.entry.info.few', $left, ['count' => $left]),
            $ending => trans_choice('shell::shell.scan.entry.info.ending', (int) $check->daysLeft, ['count' => (int) $check->daysLeft]),
            default => null,
        };
        // Visite d'une autre salle : le contrôle est refait après l'entrée, elle y est déjà comptée
        // (et la dernière visite du mois y fait « autre salle »).
        $visit = $check->visitsAllowed !== null && ($check->visit || $check->verdict === AccessVerdict::Elsewhere);
        if ($visit) {
            $facts = [
                new ScanFact($label('visit'), Translate::text('shell::shell.scan.facts.visit_value', ['n' => (int) $check->visitsUsed, 'allowed' => (int) $check->visitsAllowed]), 'warning'),
                new ScanFact($label('branch'), (string) $check->elsewhere),
                ...($entry->counted ? $facts : [new ScanFact($label('ends'), self::day($check->endsOn))]),
            ];
            $check = new AccessCheck(AccessVerdict::Allowed, $check->offerName, $check->endsOn, elsewhere: $check->elsewhere, guests: $check->guests);
            $ending = false;
        }
        $tone = $info === null ? 'neutral' : 'warning';
        // La même carte vient de passer dans une autre salle : carte prêtée ? Le gérant est prévenu.
        $lent = $entry->repeat ? null : $this->lentCard($client->id);
        if ($lent !== null) {
            $info = $t('info.lent', ['branch' => $lent->branchName, 'time' => $time($lent->at), 'minutes' => $lent->minutes]);
            $tone = 'danger';
        }
        $undo = $entry->undoable() && $this->canEnter();
        $actions = $this->actions($check, $client, renewFirst: ($entry->counted && $left <= 2) || $ending);
        if ($undo) {
            array_unshift($actions, new ScanAction($entry->counted ? $t('undo_session') : $t('undo_entry'), 'undo-2', null, call: 'undoEntry'));
        }
        // Sa formule inclut des invités et il lui en reste ce mois-ci : « Entrer avec un invité ».
        if (! $entry->repeat && ($this->guestRule($client->id, $check)?->left() ?? 0) > 0) {
            $actions[] = new ScanAction($t('with_guest'), 'user-plus', null, call: 'openGuest');
        }

        return new ScanCard(
            $code,
            ScanResult::Allowed,
            $entry->repeat ? $t('repeat', ['time' => $time($entry->enteredAt)]) : ($visit ? $t('visit', ['branch' => (string) $check->elsewhere]) : ($entry->counted ? $t('counted') : $t('entered'))),
            $client->name,
            Initials::of($client->name),
            $subtitle,
            $facts,
            $actions,
            $client->photoUrl,
            $client->convention?->name,
            $client->convention?->color,
            $this->clients->toKnow($client->id),
            $this->clients->documentWarnings($client->id),
            $client->id,
            $dots,
            $info,
            $tone,
            match (true) {
                $entry->counted && $undo => $t('foot.undo', ['time' => $time($entry->undoUntil)]),
                $ending && $check->endsOn !== null => $t('foot.renew', ['date' => self::day($check->endsOn->addDay())]),
                default => null,
            },
        );
    }

    /**
     * Les séances restantes (« 3 sur 10 ») et, s'il y en a une, la date de fin du carnet.
     *
     * @return list<ScanFact>
     */
    private static function sessionFacts(int $left, int $total, ?CarbonImmutable $until, string $tone): array
    {
        $label = fn (string $key): string => Translate::text('shell::shell.scan.facts.'.$key);
        $facts = [new ScanFact($label('sessions_left'), Translate::text('shell::shell.scan.entry.of', ['left' => $left, 'total' => $total]), $tone)];
        if ($until !== null) {
            $facts[] = new ScanFact($label('valid_until'), self::day($until));
        }

        return $facts;
    }

    private function canEnter(): bool
    {
        return $this->context->id() !== null && Gate::allows('entitlements.enter') && app()->bound(ClientEntries::class);
    }

    /**
     * @return array{total: int, left: int}|null
     */
    private static function dots(?int $total, ?int $left): ?array
    {
        // Au-delà de 30 séances, des points ne se lisent plus : le chiffre suffit.
        return $total === null || $left === null || $total > 30 ? null : ['total' => $total, 'left' => $left];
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
            AccessVerdict::Blocked => Translate::text($key.'blocked'),
            AccessVerdict::Allowed => $check->visit
                ? Translate::text('shell::shell.scan.visit', ['branch' => (string) $check->elsewhere])
                : Translate::text('shell::shell.scan.allowed'),
            AccessVerdict::OffHours => Translate::text($key.'off_hours', ['offer' => (string) $check->offerName]),
            AccessVerdict::Paused => Translate::text($key.'paused', ['date' => self::day($check->pausedUntil)]),
            AccessVerdict::Exhausted => Translate::text($key.'exhausted'),
            AccessVerdict::Elsewhere => $check->visitsAllowed !== null
                ? Translate::text($key.'visits_used', ['branch' => (string) $check->elsewhere])
                : Translate::text($key.'elsewhere', ['branch' => (string) $check->elsewhere]),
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
            // Le motif, puis qui a bloqué et quand : l'accueil sait qui appeler.
            AccessVerdict::Blocked => $check->block === null ? [] : [
                new ScanFact($label('block_reason'), $check->block->reason, 'danger'),
                new ScanFact($label('blocked_on'), self::day($check->block->since)),
                ...($check->block->by === null ? [] : [new ScanFact($label('blocked_by'), $check->block->by)]),
            ],
            AccessVerdict::Allowed => $check->sessionsLeft !== null
                ? self::sessionFacts($check->sessionsLeft, (int) $check->sessionsTotal, $check->endsOn, $check->sessionsLeft <= self::SOON ? 'warning' : 'neutral')
                : ($check->daysLeft === null
                ? []
                : [
                    new ScanFact($label('days_left'), (string) $check->daysLeft, $check->daysLeft <= self::SOON ? 'warning' : 'neutral'),
                    new ScanFact($label('ends'), self::day($check->endsOn)),
                ]),
            // Les heures de la formule vont dans la ligne d'information : elles sont longues.
            AccessVerdict::OffHours => [new ScanFact($label('ends'), self::day($check->endsOn))],
            AccessVerdict::Exhausted => self::sessionFacts(0, (int) $check->sessionsTotal, $check->endsOn, 'danger'),
            AccessVerdict::Paused => [
                new ScanFact($label('paused_until'), self::day($check->pausedUntil), 'warning'),
                new ScanFact($label('ends'), self::day($check->endsOn)),
            ],
            AccessVerdict::Elsewhere => [
                new ScanFact($label('branch'), (string) $check->elsewhere, 'warning'),
                ...($check->visitsAllowed === null ? [] : [new ScanFact($label('visits'), Translate::text('shell::shell.scan.facts.visits_value', ['used' => (int) $check->visitsUsed, 'allowed' => $check->visitsAllowed]), 'danger')]),
                new ScanFact($label('ends'), self::day($check->endsOn)),
            ],
            AccessVerdict::Scheduled => [new ScanFact($label('starts'), self::day($check->startsOn))],
            AccessVerdict::Expired => [new ScanFact($label('ended'), self::day($check->endsOn), 'danger')],
            AccessVerdict::None => [],
        };

        // Visite d'une autre salle : laquelle de ses visites du mois, et sa salle.
        if ($check->visit && $check->visitsAllowed !== null) {
            array_unshift($facts,
                new ScanFact($label('visit'), Translate::text('shell::shell.scan.facts.visit_value', ['n' => (int) $check->visitsUsed + 1, 'allowed' => $check->visitsAllowed]), 'warning'),
                new ScanFact($label('branch'), (string) $check->elsewhere),
            );
        }

        // Bloqué : trois faits sur le blocage, l'ancienneté attendra.
        if ($client->since !== null && $check->verdict !== AccessVerdict::Blocked) {
            $facts[] = new ScanFact($label('since'), $client->since->settings(['locale' => app()->getLocale()])->isoFormat('MMM YYYY'));
        }

        return $facts;
    }

    /**
     * Les gestes sous la fiche. $resume : « Reprendre aujourd'hui et entrer » passe en premier ;
     * $renewFirst : renouveler est le geste du moment (dernières séances, fin proche).
     *
     * @return list<ScanAction>
     */
    private function actions(AccessCheck $check, ClientCard $client, bool $resume = false, bool $renewFirst = false): array
    {
        if ($check->verdict === AccessVerdict::Blocked) {
            return $this->blockedActions($client);
        }
        $actions = [];
        if ($resume) {
            $actions[] = new ScanAction(Translate::text('shell::shell.scan.entry.resume_enter'), 'play', null, true, call: 'resumeAndEnter');
        }
        $canSell = Route::has('sales.create') && Gate::allows('sales.sell');
        $refused = $check->verdict !== AccessVerdict::Allowed;
        if ($canSell && $check->renewOfferCode !== null && ($refused || $renewFirst || $check->sessionsLeft === null)) {
            $label = $check->renewPrice === null
                ? Translate::text('shell::shell.scan.actions.renew_plain')
                : Translate::text('shell::shell.scan.actions.renew', ['price' => $check->renewPrice->format(app()->getLocale())]);
            $actions[] = new ScanAction($label, 'refresh-cw', route('sales.create', ['client' => $client->code, 'offre' => $check->renewOfferCode]), ! $resume);
        }
        if (Route::has('clients.show') && Gate::allows('clients.view')) {
            $actions[] = new ScanAction(Translate::text('shell::shell.scan.actions.open'), 'user', route('clients.show', $client->publicId), $actions === []);
        }
        if ($canSell) {
            $actions[] = new ScanAction(Translate::text('shell::shell.scan.actions.sell'), 'shopping-bag', route('sales.create', ['client' => $client->code]));
        }

        return $actions;
    }

    /**
     * Accès bloqué : prévenir le gérant d'abord, puis la fiche. Ni « Renouveler » ni « Entrer ».
     *
     * @return list<ScanAction>
     */
    private function blockedActions(ClientCard $client): array
    {
        $actions = [];
        if ($this->context->id() !== null && app()->bound(AccessAlerts::class)) {
            $actions[] = new ScanAction(Translate::text('shell::shell.scan.actions.alert_manager'), 'bell-ring', null, true, call: 'alertManager');
        }
        if (Route::has('clients.show') && Gate::allows('clients.view')) {
            $actions[] = new ScanAction(Translate::text('shell::shell.scan.actions.open'), 'user', route('clients.show', $client->publicId), $actions === []);
        }

        return $actions;
    }

    private static function day(?CarbonImmutable $day): string
    {
        return $day?->settings(['locale' => app()->getLocale()])->isoFormat('D MMM YYYY') ?? '';
    }
}
