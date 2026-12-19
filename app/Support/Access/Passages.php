<?php

declare(strict_types=1);

namespace App\Support\Access;

use App\Support\Clients\EntrySource;
use DomainException;

/**
 * Le journal des passages, tenu par le module Accès : l'accueil (scan) y note les sorties et les
 * refus sans connaître ses tables.
 */
interface Passages
{
    /**
     * Le client est déjà en salle et repasse sa carte : si la salle le veut (« le 2e passage note
     * la sortie »), la sortie est notée et rendue. Sinon null, et le scan continue comme une entrée.
     */
    public function exitIfInside(int $personId, int $branchId, EntrySource $source, ?int $by = null): ?PassageExit;

    /**
     * Un scan qui n'a pas laissé entrer : client refusé (avec le motif, ex. « expired ») ou carte
     * inconnue (personne null). Une même carte refusée plusieurs fois de suite n'est notée qu'une fois.
     */
    public function refused(?int $personId, string $code, int $branchId, string $reason, EntrySource $source, ?int $by = null): void;

    public function findExit(string $exitId): ?PassageExit;

    /**
     * Une sortie notée par erreur : annulée, le client est de nouveau en salle.
     *
     * @throws DomainException
     */
    public function cancelExit(string $exitId, ?int $by = null): PassageExit;

    /**
     * Peut-on laisser entrer ce client refusé (motif d'accès $verdict) et faut-il le code du
     * gérant ? Null : la salle ne le permet pas, ou ce refus ne se passe pas outre.
     */
    public function letInRule(int $personId, int $branchId, string $verdict, ?int $by = null): ?LetInRule;

    /**
     * Laisse entrer quand même : le passage est noté avec le motif, le gérant est prévenu et le
     * client est « à régulariser ». $approvedBy : le gérant dont le code vient d'être vérifié.
     *
     * @throws DomainException
     */
    public function letIn(int $personId, int $branchId, string $verdict, LetInMotive $motive, ?string $note, EntrySource $source, ?int $by = null, ?int $approvedBy = null): PassageLetIn;

    public function findLetIn(string $passageId): ?PassageLetIn;

    /**
     * @throws DomainException
     */
    public function cancelLetIn(string $passageId, ?int $by = null): PassageLetIn;

    /**
     * Les invités d'un membre ce mois-ci, pour une formule qui en inclut $allowed par mois.
     */
    public function guestRule(int $memberId, int $branchId, int $allowed): GuestRule;

    /**
     * Le membre entre avec un invité : fiche client retrouvée par le téléphone ou créée, entrée
     * notée au journal.
     *
     * @throws DomainException
     */
    public function admitGuest(int $memberId, int $branchId, string $firstName, string $lastName, string $phone, EntrySource $source, ?int $by = null): PassageGuest;

    public function findGuest(string $guestId): ?PassageGuest;

    /**
     * @throws DomainException
     */
    public function cancelGuest(string $guestId, ?int $by = null): PassageGuest;

    /** La salle refuse-t-elle un QR de carte sur téléphone périmé (capture d'écran) ? */
    public function liveQr(int $branchId): bool;

    /**
     * Un badge d'équipe lu au scan : son arrivée ou son départ est noté. null si le code n'est pas
     * le badge d'une personne de l'équipe qui peut voir cette salle (c'est alors une carte client).
     */
    public function staffPass(string $scanned, int $branchId, EntrySource $source, ?int $by = null): ?PassageStaff;

    /** Le poste d'accueil de la salle continue-t-il de scanner sans internet (liste du jour) ? */
    public function offlineDesk(int $branchId): bool;

    /**
     * L'entrée que ce client vient de faire ici a-t-elle été signalée « carte prêtée ? » (la même
     * carte venait de passer dans une autre salle) ; null sinon.
     */
    public function lentCard(int $personId, int $branchId): ?PassageLent;
}
