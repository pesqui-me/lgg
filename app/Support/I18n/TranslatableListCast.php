<?php

declare(strict_types=1);

namespace App\Support\I18n;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * @implements CastsAttributes<TranslatableList, TranslatableList|array<string, list<string>>|null>
 */
final class TranslatableListCast implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): TranslatableList
    {
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return TranslatableList::of(is_array($decoded) ? $decoded : []);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }
        $list = $value instanceof TranslatableList ? $value : TranslatableList::of($value);

        return $list->isEmpty() ? null : json_encode($list, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
