<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

use App\Modules\Inventory\Data\SellableProduct;

/**
 * Ce que la caisse voit et fait du stock. Une vente n'est jamais bloquée par le stock
 * (décision 3) : il peut passer sous zéro, et le gérant est prévenu.
 */
interface Stock
{
    /**
     * Les produits en vente, avec leur stock dans la salle : les plus vendus sur 30 jours d'abord.
     *
     * @return list<SellableProduct>
     */
    public function sellable(int $branchId, string $locale): array;

    /** Un produit en vente par son code-barres ou son code (« PRD-0004 »), tel qu'une douchette l'envoie. */
    public function find(string $code, int $branchId, string $locale): ?SellableProduct;

    /**
     * Les produits demandés qui sont en vente, à leur prix du jour.
     *
     * @param  list<string>  $publicIds
     * @return array<string, SellableProduct>
     */
    public function priced(array $publicIds, int $branchId, string $locale): array;

    /**
     * Sort du stock ce qu'une vente emporte. Prévient le gérant si un produit passe sous son
     * seuil ou sous zéro (une fois par jour au plus).
     *
     * @param  array<string, int>  $quantities  produit (identifiant public) → quantité vendue
     */
    public function withdraw(int $branchId, array $quantities, string $reference, string $sourceId, ?int $by = null): void;

    /**
     * Remet en stock ce qu'un remboursement rend.
     *
     * @param  array<string, int>  $quantities  produit (identifiant public) → quantité rendue
     */
    public function putBack(int $branchId, array $quantities, string $reference, string $sourceId, ?int $by = null): void;
}
