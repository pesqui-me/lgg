<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Sales\Jobs\SendSaleQuote;
use App\Modules\Sales\Models\SaleQuote;

/**
 * Envoie un pro-forma à l'e-mail de l'entreprise, dans la minute (file d'attente) : quand il est
 * fait, puis à la demande (« Envoyer par e-mail »).
 */
final readonly class EmailQuote
{
    /** @return string|null l'adresse, si le pro-forma part */
    public function handle(SaleQuote $quote): ?string
    {
        $email = $quote->customer_email;
        if ($email === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        SendSaleQuote::dispatch($quote->id)->afterCommit();

        return $email;
    }
}
