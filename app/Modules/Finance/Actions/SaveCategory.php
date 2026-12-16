<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\CategoryFlow;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Category;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Réglages › Trésorerie › Catégories (direction) : crée un groupe ou une catégorie dans un groupe,
 * renomme (le nom de NOGYM reste dessous), déplace une catégorie dans un autre groupe. Une catégorie
 * proposée par un gérant et retouchée par la direction est considérée comme vue.
 */
final readonly class SaveCategory
{
    public const int NAME_MIN = 2;

    public const int NAME_MAX = 40;

    public function handle(?string $publicId, CategoryFlow $flow, string $parentId, string $name, ?int $by = null): Category
    {
        $name = Str::squish($name);
        if (mb_strlen($name) < self::NAME_MIN || mb_strlen($name) > self::NAME_MAX) {
            throw FinanceRefused::because('category_name', 'name', ['min' => self::NAME_MIN, 'max' => self::NAME_MAX]);
        }
        $parent = null;
        if ($parentId !== '') {
            $parent = Category::query()->where('public_id', $parentId)->whereNull('parent_id')->where('flow', $flow)->first();
            if ($parent === null) {
                throw FinanceRefused::because('category_group', 'parent');
            }
        }
        $locale = (string) config('app.locale');

        if ($publicId === null) {
            $this->unique($flow, $parent, $name, null);

            return Category::query()->create([
                'parent_id' => $parent?->id,
                'flow' => $flow,
                'name' => [$locale => $name],
                'position' => (int) Category::query()->max('position') + 1,
                'reviewed_at' => CarbonImmutable::now(),
                'created_by' => $by,
            ]);
        }

        $category = Category::query()->where('public_id', $publicId)->where('flow', $flow)->first();
        if ($category === null) {
            throw FinanceRefused::because('category_missing');
        }
        // Un groupe reste un groupe, une catégorie reste dans un groupe.
        if (($category->parent_id === null) !== ($parent === null)) {
            throw FinanceRefused::because('category_group', 'parent');
        }
        $this->unique($flow, $parent, $name, $category->id);
        $category->forceFill([
            'parent_id' => $parent?->id,
            'name' => $name === $category->title() ? $category->name : array_merge($category->name->values ?? [], [$locale => $name]),
            'reviewed_at' => $category->reviewed_at ?? CarbonImmutable::now(),
        ])->save();

        return $category;
    }

    private function unique(CategoryFlow $flow, ?Category $parent, string $name, ?int $except): void
    {
        $siblings = Category::query()->where('flow', $flow)->whereNull('archived_at')
            ->when($parent !== null, fn ($q) => $q->where('parent_id', $parent?->id), fn ($q) => $q->whereNull('parent_id'))
            ->when($except !== null, fn ($q) => $q->where('id', '!=', $except))->get();
        foreach ($siblings as $sibling) {
            if (mb_strtolower($sibling->title()) === mb_strtolower($name)) {
                throw FinanceRefused::because('category_duplicate', 'name', ['name' => $sibling->title()]);
            }
        }
    }
}
