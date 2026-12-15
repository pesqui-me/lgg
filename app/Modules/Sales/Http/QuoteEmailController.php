<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http;

use App\Modules\Sales\Actions\EmailQuote;
use App\Modules\Sales\Models\SaleQuote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/** « Envoyer par e-mail » depuis la page du pro-forma : il repart à l'adresse de l'entreprise. */
final readonly class QuoteEmailController
{
    public function __invoke(string $quote, EmailQuote $email): RedirectResponse
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $model = SaleQuote::query()->where('public_id', $quote)->firstOrFail();

        return redirect()->route('sales.quote', $model->public_id)->with('quote_sent', $email->handle($model) ?? '');
    }
}
