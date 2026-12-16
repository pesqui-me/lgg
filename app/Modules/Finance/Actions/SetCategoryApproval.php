<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\CategoryApproval;
use App\Modules\Finance\Enums\CategoryFlow;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Category;

/** Pose (ou retire, avec null) l'exception d'une catégorie aux paliers d'accord des salles. */
final readonly class SetCategoryApproval
{
    public function handle(string $publicId, ?CategoryApproval $approval): Category
    {
        $category = Category::query()->where('public_id', $publicId)->whereNotNull('parent_id')->where('flow', CategoryFlow::Out)->first();
        if ($category === null) {
            throw FinanceRefused::because('category_missing');
        }
        $category->update(['approval' => $approval]);

        return $category;
    }
}
