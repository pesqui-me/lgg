<?php

declare(strict_types=1);

namespace App\Modules\Payments\Gateways;

use App\Modules\Payments\Data\Checkout;
use App\Modules\Payments\Data\GatewayStatus;
use App\Modules\Payments\Enums\Provider;
use App\Modules\Payments\Exceptions\GatewayError;
use App\Modules\Payments\Models\Payment;
use Illuminate\Http\Request;

/**
 * Passerelle vers un fournisseur. Une implémentation par fournisseur (Stripe viendra ici).
 */
interface Gateway
{
    public function provider(): Provider;

    /** Les clés nécessaires sont présentes dans la configuration du serveur. */
    public function isConfigured(): bool;

    public function isSandbox(): bool;

    /** @return list<string> devises ISO 4217 acceptées */
    public function currencies(): array;

    /**
     * Prépare le paiement chez le fournisseur et dit comment le client continue.
     * Peut renseigner provider_reference sur le paiement (sans l'enregistrer).
     *
     * @throws GatewayError
     */
    public function start(Payment $payment, string $returnUrl): Checkout;

    /**
     * Lit l'état d'une transaction chez le fournisseur.
     *
     * @throws GatewayError
     */
    public function fetch(string $reference): GatewayStatus;

    /**
     * Vérifie qu'une notification vient bien du fournisseur et renvoie la référence de la
     * transaction concernée, ou null si elle est refusée.
     */
    public function webhookReference(Request $request): ?string;

    /** Référence de transaction portée par l'URL de retour, si le fournisseur en ajoute une. */
    public function returnReference(Request $request): ?string;
}
