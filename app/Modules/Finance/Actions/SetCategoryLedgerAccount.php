<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Category;

/**
 * Pose (ou retire, avec un texte vide) le compte du plan comptable d'une catégorie : 2 à 10 chiffres
 * (« 622 », « 6052 »). Facultatif : il part seulement dans l'export pour le comptable.
 */
final readonly class SetCategoryLedgerAccount
{
    public function handle(string $publicId, string $typed): Category
    {
        $category = Category::query()->where('public_id', $publicId)->first();
        if ($category === null) {
            throw FinanceRefused::because('category_missing');
        }
        $account = preg_replace('/[\s.\-]/', '', $typed) ?? '';
        if ($account !== '' && preg_match('/^\d{2,10}$/', $account) !== 1) {
            throw FinanceRefused::because('ledger_account', 'ledger');
        }
        $category->update(['ledger_account' => $account === '' ? null : $account]);

        return $category;
    }
}
