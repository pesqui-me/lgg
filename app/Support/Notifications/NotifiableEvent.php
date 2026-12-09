<?php

declare(strict_types=1);

namespace App\Support\Notifications;

/**
 * Événement de domaine que le centre de notifications peut écouter.
 * Le module qui émet l'événement ne sait pas qui sera prévenu : les règles en décident.
 */
interface NotifiableEvent
{
    /** Clé du catalogue, ex. finance.cash_gap_detected. */
    public function notificationKey(): string;

    /** Succursale concernée ; null = organisation. */
    public function notificationBranchId(): ?int;

    /** Membre du personnel concerné (destinataire relatif « la personne concernée »). */
    public function notificationSubjectStaffId(): ?int;

    /**
     * Variables du message et valeurs sur lesquelles une condition peut porter.
     *
     * @return array<string, string|int>
     */
    public function notificationData(): array;

    /**
     * Élément « à traiter » créé par cet événement (ex. expense:42) ; null = information.
     */
    public function notificationActionKey(): ?string;
}
