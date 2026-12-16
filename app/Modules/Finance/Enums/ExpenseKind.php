<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

/**
 * Ce qu'on note dans Trésorerie › Dépenses : une dépense, une autre entrée (hors vente), un apport ou
 * un prélèvement du propriétaire.
 */
enum ExpenseKind: string
{
    case Expense = 'expense';
    case Income = 'income';
    case OwnerIn = 'owner_in';
    case OwnerOut = 'owner_out';

    public function label(): string
    {
        return __('finance::finance.expense_kinds.'.$this->value);
    }

    /** L'argent sort du compte (-1) ou y entre (+1). */
    public function sign(): int
    {
        return $this === self::Expense || $this === self::OwnerOut ? -1 : 1;
    }

    /** Le côté des catégories proposées ; null : pas de catégorie (apport, prélèvement). */
    public function flow(): ?CategoryFlow
    {
        return match ($this) {
            self::Expense => CategoryFlow::Out,
            self::Income => CategoryFlow::In,
            default => null,
        };
    }

    public function entryKind(): EntryKind
    {
        return match ($this) {
            self::Expense => EntryKind::Expense,
            self::Income => EntryKind::Income,
            self::OwnerIn => EntryKind::OwnerIn,
            self::OwnerOut => EntryKind::OwnerOut,
        };
    }

    /** Apport et prélèvement : la direction seule. */
    public function ownerOnly(): bool
    {
        return $this === self::OwnerIn || $this === self::OwnerOut;
    }

    public function icon(): string
    {
        return match ($this) {
            self::Expense => 'receipt',
            self::Income => 'banknote',
            self::OwnerIn => 'arrow-down-to-line',
            self::OwnerOut => 'arrow-up-from-line',
        };
    }
}
