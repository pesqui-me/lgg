<?php

declare(strict_types=1);

namespace App\Modules\Site\Queries;

use App\Modules\Site\Models\SiteOrder;
use App\Support\Home\Todo;
use App\Support\Home\TodoSource;

/**
 * À faire à l'accueil : les ventes payées en ligne dont le client n'a pas encore été reçu.
 */
final readonly class SiteTodos implements TodoSource
{
    public function todos(int $branchId): array
    {
        $paid = SiteOrder::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->whereNotNull('paid_at')->whereNull('handled_at')
            ->count();

        return $paid === 0 ? [] : [new Todo('site.orders', 'site::site.desk.todo_orders', $paid, 'site.orders', icon: 'shopping-cart', order: 20, abilities: ['site.view_orders'])];
    }
}
