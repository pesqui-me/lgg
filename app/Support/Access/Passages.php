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
}
