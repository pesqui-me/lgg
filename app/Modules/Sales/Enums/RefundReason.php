<?php

declare(strict_types=1);

namespace App\Modules\Sales\Enums;

/**
 * Pourquoi une vente est annulée ou remboursée, ou un produit retiré de l'ardoise. « Autre »
 * demande quelques mots.
 */
enum RefundReason: string
{
    case SaleError = 'sale_error';
    case Defective = 'defective';
    case Unhappy = 'unhappy';
    case Mistake = 'mistake';
    case ChangedMind = 'changed_mind';
    case Returned = 'returned';
    case NotTaken = 'not_taken';
    case WrittenOff = 'written_off';
    case Other = 'other';

    public function label(?string $locale = null): string
    {
        return __('sales::sales.refund_reasons.'.$this->value, [], $locale);
    }

    /**
     * Les motifs proposés pour un remboursement.
     *
     * @return list<self>
     */
    public static function forRefund(): array
    {
        return [self::SaleError, self::Defective, self::Unhappy, self::Other];
    }

    /**
     * Les motifs proposés pour annuler une vente qu'on vient d'encaisser.
     *
     * @return list<self>
     */
    public static function forCancel(): array
    {
        return [self::Mistake, self::ChangedMind, self::Other];
    }

    /**
     * Les motifs proposés pour retirer une ligne de l'ardoise (le produit revient en stock).
     *
     * @return list<self>
     */
    public static function forTab(): array
    {
        return [self::Mistake, self::Returned, self::NotTaken];
    }

    /**
     * Les motifs proposés au gérant pour annuler toute une ardoise. « Ne paiera pas » abandonne
     * ce qui reste dû : les produits ne reviennent pas en stock.
     *
     * @return list<self>
     */
    public static function forTabCancel(): array
    {
        return [self::Mistake, self::Returned, self::WrittenOff];
    }

    /** Le produit revient en stock avec ce motif (pas quand le client a gardé ce qu'il a pris). */
    public function restocks(): bool
    {
        return $this !== self::WrittenOff;
    }
}
