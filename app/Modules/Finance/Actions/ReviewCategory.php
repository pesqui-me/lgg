<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Category;
use Carbon\CarbonImmutable;

/**
 * La direction range une catégorie : la garder (une proposition devient une catégorie comme les
 * autres), l'archiver (elle n'est plus proposée, ses dépenses gardent leur catégorie) ou la remettre.
 * Archiver un groupe archive ses catégories.
 */
final readonly class ReviewCategory
{
    public const string KEEP = 'keep';

    public const string ARCHIVE = 'archive';

    public const string RESTORE = 'restore';

    public function handle(string $publicId, string $decision): Category
    {
        $category = Category::query()->where('public_id', $publicId)->first();
        if ($category === null) {
            throw FinanceRefused::because('category_missing');
        }
        $now = CarbonImmutable::now();
        match ($decision) {
            self::KEEP => $category->forceFill(['reviewed_at' => $now])->save(),
            self::ARCHIVE => $this->archive($category, $now),
            self::RESTORE => $category->forceFill(['archived_at' => null, 'reviewed_at' => $category->reviewed_at ?? $now])->save(),
            default => throw FinanceRefused::because('rule_invalid'),
        };
        if ($decision === self::RESTORE && $category->parent !== null && $category->parent->isArchived()) {
            $category->parent->forceFill(['archived_at' => null])->save();
        }

        return $category;
    }

    private function archive(Category $category, CarbonImmutable $now): void
    {
        $category->forceFill(['archived_at' => $now, 'reviewed_at' => $category->reviewed_at ?? $now])->save();
        if ($category->parent_id === null) {
            Category::query()->where('parent_id', $category->id)->whereNull('archived_at')->update(['archived_at' => $now]);
        }
    }
}
