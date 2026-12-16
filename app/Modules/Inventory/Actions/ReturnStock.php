<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Modules\Inventory\Enums\MovementKind;
use App\Modules\Inventory\Models\StockMovement;

/**
 * Remet en stock ce que le remboursement d'une vente rend, dans la salle de la vente.
 * Le mouvement garde la référence de la vente : l'historique du produit dit d'où il revient.
 */
final readonly class ReturnStock
{
    /**
     * @param  array<string, int>  $quantities  produit (identifiant public) → quantité rendue
     */
    public function handle(int $branchId, array $quantities, string $reference, string $sourceId, ?int $by = null): void
    {
        foreach (WithdrawStock::products($quantities) as $publicId => $product) {
            StockMovement::query()->create([
                'branch_id' => $branchId,
                'product_id' => $product->id,
                'kind' => MovementKind::Return,
                'quantity' => $quantities[$publicId],
                'reference' => mb_substr($reference, 0, 40),
                'source_id' => mb_substr($sourceId, 0, 26),
                'created_by' => $by,
            ]);
        }
    }
}
