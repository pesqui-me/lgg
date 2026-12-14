<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Models\Payment;

/**
 * Efface le nom, l'e-mail et le téléphone saisis par le client sur une demande de paiement (client
 * qui demande l'effacement de ses données). Le montant, le fournisseur et sa référence restent :
 * c'est la preuve de l'encaissement.
 */
final readonly class ForgetPaymentCustomer
{
    public function handle(string $publicId): void
    {
        Payment::query()->where('public_id', $publicId)->update(['customer' => null]);
    }
}
