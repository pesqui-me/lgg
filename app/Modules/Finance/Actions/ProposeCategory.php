<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\CategoryFlow;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Category;
use Illuminate\Support\Str;

/**
 * Un gérant propose une catégorie qui manque, dans un groupe : il peut s'en servir tout de suite, la
 * direction la voit dans Réglages et la garde, la renomme ou l'archive (ses dépenses restent).
 * Une catégorie du même nom qui existe déjà est reprise telle quelle.
 */
final readonly class ProposeCategory
{
    public function handle(CategoryFlow $flow, string $parentId, string $name, ?int $by = null): Category
    {
        $name = Str::squish($name);
        if (mb_strlen($name) < SaveCategory::NAME_MIN || mb_strlen($name) > SaveCategory::NAME_MAX) {
            throw FinanceRefused::because('category_name', 'name', ['min' => SaveCategory::NAME_MIN, 'max' => SaveCategory::NAME_MAX]);
        }
        $parent = Category::query()->where('public_id', $parentId)->whereNull('parent_id')->where('flow', $flow)->whereNull('archived_at')->first();
        if ($parent === null) {
            throw FinanceRefused::because('category_group', 'parent');
        }
        $same = Category::query()->where('parent_id', $parent->id)->whereNull('archived_at')->get()
            ->first(fn (Category $c): bool => mb_strtolower($c->title()) === mb_strtolower($name));
        if ($same !== null) {
            return $same;
        }

        return Category::query()->create([
            'parent_id' => $parent->id,
            'flow' => $flow,
            'name' => [(string) config('app.locale') => $name],
            'position' => (int) Category::query()->max('position') + 1,
            'proposed_by' => $by,
            'created_by' => $by,
        ]);
    }
}
