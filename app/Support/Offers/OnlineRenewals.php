<?php

declare(strict_types=1);

namespace App\Support\Offers;

/**
 * Le client renouvelle lui-même son abonnement depuis le lien de sa carte : la commande et le
 * paiement en ligne sont ceux du site, lus par les droits d'accès sans connaître ses tables. Une
 * fois payé, le nouvel abonnement s'enchaîne seul « à la suite » de ce qui est déjà payé.
 */
interface OnlineRenewals
{
    /** Paramètre ajouté à la page de retour : l'identifiant de la commande de renouvellement. */
    public const string RETURN_PARAM = 'renouvellement';

    /** Le paiement en ligne marche dans cette succursale (licence et fournisseur actifs). */
    public function available(int $branchId): bool;

    /**
     * Enregistre la commande au prix en ligne de ce client et ouvre son paiement : renvoie l'adresse
     * de la page de paiement.
     *
     * @throws RenewalRefused
     */
    public function start(RenewalRequest $request): string;

    /** Où en est ce renouvellement ; null s'il n'existe pas ou n'est pas celui de ce client. */
    public function state(string $orderPublicId, int $personId): ?RenewalState;
}
