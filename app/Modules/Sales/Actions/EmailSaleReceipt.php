<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Sales\Jobs\SendSaleReceipt;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\ReceiptSettings;

/**
 * Envoie le reçu au client par e-mail, dans la minute (file d'attente), une fois la vente
 * enregistrée. Automatique si la salle l'a réglé ; à la demande depuis la vente.
 */
final readonly class EmailSaleReceipt
{
    public function __construct(private Clients $clients, private ReceiptSettings $settings) {}

    /** L'adresse où part le reçu, ou null : client de passage, fiche sans e-mail. */
    public function address(Sale $sale): ?string
    {
        $client = $sale->person_id !== null ? $this->clients->findById($sale->person_id) : null;
        $email = $client?->email;

        return $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    /**
     * @param  bool  $asked  envoyé à la demande (bouton) : même si la salle n'envoie pas tout seul
     * @return string|null l'adresse, si le reçu part
     */
    public function handle(Sale $sale, bool $asked = false): ?string
    {
        $email = $this->address($sale);
        if ($email === null || ($asked === false && ! $this->settings->emailAuto($sale->branch_id))) {
            return null;
        }
        SendSaleReceipt::dispatch($sale->id)->afterCommit();

        return $email;
    }
}
