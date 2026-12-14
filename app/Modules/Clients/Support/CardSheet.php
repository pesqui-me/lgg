<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

/**
 * Planche A4 de 10 cartes (2 colonnes × 5 rangées) au format carte bancaire, en millimètres.
 * Un léger écart entre les cartes laisse un trait de coupe à chacune ; les marges restent hors de
 * la zone que les imprimantes de bureau ne savent pas imprimer.
 */
final readonly class CardSheet
{
    public const float WIDTH = 85.6;

    public const float HEIGHT = 54.0;

    public const float COLUMN_GAP = 4.0;

    public const float ROW_GAP = 3.0;

    public const int COLUMNS = 2;

    public const int PER_SHEET = 10;

    public static function left(int $position, bool $mirrored = false): float
    {
        $column = $position % self::COLUMNS;
        $column = $mirrored ? self::COLUMNS - 1 - $column : $column;
        $margin = (210 - self::COLUMNS * self::WIDTH - (self::COLUMNS - 1) * self::COLUMN_GAP) / 2;

        return round($margin + $column * (self::WIDTH + self::COLUMN_GAP), 2);
    }

    public static function top(int $position): float
    {
        $rows = intdiv(self::PER_SHEET, self::COLUMNS);
        $margin = (297 - $rows * self::HEIGHT - ($rows - 1) * self::ROW_GAP) / 2;

        return round($margin + intdiv($position % self::PER_SHEET, self::COLUMNS) * (self::HEIGHT + self::ROW_GAP), 2);
    }
}
