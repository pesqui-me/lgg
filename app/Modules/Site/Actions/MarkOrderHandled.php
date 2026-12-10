<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Models\SiteOrder;
use Carbon\CarbonImmutable;

/**
 * Le client s'est présenté avec son code : l'accueil confirme que son accès est activé.
 */
final readonly class MarkOrderHandled
{
    /**
     * @throws OrderRefused
     */
    public function handle(SiteOrder $order, ?int $staffId): SiteOrder
    {
        if (! $order->isPaid()) {
            throw OrderRefused::because('not_paid');
        }
        if ($order->handled_at === null) {
            $order->fill(['handled_at' => CarbonImmutable::now(), 'handled_by' => $staffId])->save();
        }

        return $order;
    }
}
