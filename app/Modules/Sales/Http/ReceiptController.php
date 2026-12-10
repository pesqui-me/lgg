<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Organization\Contracts\Branding;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\BranchCodes;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * Reçu imprimable d'une vente, dans la langue de la personne connectée.
 */
final readonly class ReceiptController
{
    public function __invoke(string $sale, Clients $clients, Branding $branding, BranchCodes $codes, BranchClock $clock): View
    {
        abort_unless(Gate::allows('sales.view'), 403);
        $model = Sale::query()->where('public_id', $sale)->with(['lines', 'payments'])->firstOrFail();
        $tz = $clock->timezone($model->branch_id);

        return view('sales::receipt', [
            'sale' => $model,
            'reference' => $model->reference($codes->code($model->branch_id)),
            'branch' => $codes->card($model->branch_id),
            'brand' => $branding->current(),
            'client' => $clients->findById($model->person_id),
            'at' => $model->created_at->setTimezone($tz),
            'tz' => $tz,
            'locale' => app()->getLocale(),
        ]);
    }
}
