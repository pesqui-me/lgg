<?php

declare(strict_types=1);

namespace App\Support\Clients;

use DomainException;

/**
 * Les entrées en salle, tenues par le module des droits d'accès : l'accueil (scan, fiche) fait
 * entrer un client sans connaître ses tables. Un refus lève une DomainException dont le message
 * est prêt à afficher.
 */
interface ClientEntries
{
    /**
     * Fait entrer le client : note l'entrée et, pour un carnet, compte une séance. Avec $resume,
     * une pause en cours s'arrête d'abord (« Reprendre aujourd'hui et entrer »).
     *
     * @throws DomainException
     */
    public function enter(int $personId, int $branchId, EntrySource $source, ?int $by = null, bool $resume = false): ClientEntry;

    public function find(string $entryId): ?ClientEntry;

    /**
     * Annule une entrée : la séance est rendue. Après 15 minutes, un motif est exigé.
     *
     * @throws DomainException
     */
    public function undo(string $entryId, ?int $by = null, ?string $reason = null): ClientEntry;
}
