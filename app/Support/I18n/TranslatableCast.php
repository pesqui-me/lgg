<?php

declare(strict_types=1);

namespace App\Support\I18n;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * @implements CastsAttributes<TranslatableText, TranslatableText|array<string, string>|null>
 */
final class TranslatableCast implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): TranslatableText
    {
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return TranslatableText::of(is_array($decoded) ? $decoded : []);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = $value instanceof TranslatableText ? $value : TranslatableText::of($value);

        return json_encode($text, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
