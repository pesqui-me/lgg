<?php

declare(strict_types=1);

namespace App\Support\Spreadsheet;

use RuntimeException;

/**
 * Le fichier ne se lit pas comme un tableau. La raison est un mot court (format, unreadable,
 * empty, too_many_rows, too_big), que chaque module traduit à sa façon.
 */
final class SpreadsheetUnreadable extends RuntimeException
{
    public string $reason = '';

    public static function because(string $reason): self
    {
        $e = new self('spreadsheet: '.$reason);
        $e->reason = $reason;

        return $e;
    }
}
