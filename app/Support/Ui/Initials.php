<?php

declare(strict_types=1);

namespace App\Support\Ui;

/**
 * Les initiales d'un nom pour les pastilles (« Awa Koné » → « AK »), deux lettres au plus.
 */
final class Initials
{
    public static function of(string $name): string
    {
        $words = preg_split('/[\s\-]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode('', array_map(fn (string $w): string => mb_strtoupper(mb_substr($w, 0, 1)), array_slice($words, 0, 2)));
    }
}
