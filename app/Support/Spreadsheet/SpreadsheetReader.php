<?php

declare(strict_types=1);

namespace App\Support\Spreadsheet;

use XMLReader;
use ZipArchive;

/**
 * Lit la première feuille d'un classeur Excel (.xlsx) ou un fichier CSV, en texte brut.
 *
 * Pas de bibliothèque : un .xlsx est une archive ZIP de fichiers XML (ADR 0011). On ne lit que
 * les valeurs, jamais les formules ni les macros. Les cellules sont rendues telles qu'Excel les
 * garde : une date est un nombre de jours (« 45000 »), que l'appelant interprète s'il attend une date.
 */
final class SpreadsheetReader
{
    public const int MAX_ROWS = 20000;

    public const int MAX_COLUMNS = 60;

    public const int MAX_BYTES = 20 * 1024 * 1024;

    /**
     * Taille décompressée au-delà de laquelle on refuse (archive piégée). La feuille est lue en
     * mémoire : 20 000 lignes de 15 colonnes font environ 15 Mo, la marge reste large sous la
     * mémoire d'un hébergement mutualisé.
     */
    private const int MAX_XML_BYTES = 64 * 1024 * 1024;

    private const string RELATIONSHIPS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * Lignes non vides, indexées par leur numéro dans le fichier (1 pour la première).
     *
     * @return array<int, list<string>>
     */
    public static function read(string $path, string $extension): array
    {
        if (! is_file($path) || filesize($path) > self::MAX_BYTES) {
            throw SpreadsheetUnreadable::because(is_file($path) ? 'too_big' : 'unreadable');
        }

        $rows = match (strtolower($extension)) {
            'xlsx' => self::xlsx($path),
            'csv', 'txt' => self::csv($path),
            default => throw SpreadsheetUnreadable::because('format'),
        };

        if ($rows === []) {
            throw SpreadsheetUnreadable::because('empty');
        }

        return $rows;
    }

    /**
     * @return array<int, list<string>>
     */
    private static function xlsx(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw SpreadsheetUnreadable::because('format');
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw SpreadsheetUnreadable::because('unreadable');
        }

        try {
            $sheet = self::firstSheet($zip);
            $strings = self::sharedStrings($zip);
            $xml = self::entry($zip, $sheet);
            if ($xml === null) {
                throw SpreadsheetUnreadable::because('unreadable');
            }

            return self::sheetRows($xml, $strings);
        } finally {
            $zip->close();
        }
    }

    private static function entry(ZipArchive $zip, string $name): ?string
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            return null;
        }
        if ($stat['size'] > self::MAX_XML_BYTES) {
            throw SpreadsheetUnreadable::because('too_big');
        }
        $contents = $zip->getFromName($name);

        return $contents === false ? null : $contents;
    }

    /** Chemin de la première feuille dans l'archive (souvent xl/worksheets/sheet1.xml). */
    private static function firstSheet(ZipArchive $zip): string
    {
        $fallback = 'xl/worksheets/sheet1.xml';
        $workbook = self::entry($zip, 'xl/workbook.xml');
        $rels = self::entry($zip, 'xl/_rels/workbook.xml.rels');
        if ($workbook === null || $rels === null) {
            return $fallback;
        }

        $id = null;
        $reader = self::xml($workbook);
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'sheet') {
                $id = $reader->getAttributeNs('id', self::RELATIONSHIPS);
                break;
            }
        }
        $reader->close();
        if ($id === null || $id === '') {
            return $fallback;
        }

        $reader = self::xml($rels);
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'Relationship' && $reader->getAttribute('Id') === $id) {
                $target = (string) $reader->getAttribute('Target');
                $reader->close();

                return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
            }
        }
        $reader->close();

        return $fallback;
    }

    /**
     * @return list<string>
     */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $xml = self::entry($zip, 'xl/sharedStrings.xml');
        if ($xml === null) {
            return [];
        }

        $strings = [];
        $current = null;
        $phonetic = 0;
        $reader = self::xml($xml);
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                if ($reader->localName === 'si') {
                    $current = '';
                    if ($reader->isEmptyElement) {
                        $strings[] = '';
                        $current = null;
                    }
                } elseif ($reader->localName === 'rPh' && ! $reader->isEmptyElement) {
                    $phonetic++;
                } elseif ($reader->localName === 't' && $current !== null && $phonetic === 0) {
                    $current .= $reader->readString();
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->localName === 'rPh') {
                    $phonetic = max(0, $phonetic - 1);
                } elseif ($reader->localName === 'si' && $current !== null) {
                    $strings[] = $current;
                    $current = null;
                }
            }
        }
        $reader->close();

        return $strings;
    }

    /**
     * @param  list<string>  $strings
     * @return array<int, list<string>>
     */
    private static function sheetRows(string $xml, array $strings): array
    {
        $rows = [];
        $line = 0;
        $cells = [];
        $column = -1;
        $type = '';
        $value = null;
        $inline = null;
        $phonetic = 0;

        $reader = self::xml($xml);
        while ($reader->read()) {
            $name = $reader->localName;
            if ($reader->nodeType === XMLReader::ELEMENT) {
                if ($name === 'row') {
                    $r = (int) $reader->getAttribute('r');
                    $line = $r > 0 ? $r : $line + 1;
                    $cells = [];
                    $column = -1;
                } elseif ($name === 'c') {
                    $ref = (string) $reader->getAttribute('r');
                    $column = $ref !== '' ? self::columnIndex($ref) : $column + 1;
                    $type = (string) $reader->getAttribute('t');
                    $value = null;
                    $inline = null;
                } elseif ($name === 'v') {
                    $value = $reader->readString();
                } elseif ($name === 'is') {
                    $inline = '';
                } elseif ($name === 'rPh' && ! $reader->isEmptyElement) {
                    $phonetic++;
                } elseif ($name === 't' && $inline !== null && $phonetic === 0) {
                    $inline .= $reader->readString();
                }

                continue;
            }

            if ($reader->nodeType !== XMLReader::END_ELEMENT) {
                continue;
            }
            if ($name === 'rPh') {
                $phonetic = max(0, $phonetic - 1);
            } elseif ($name === 'c') {
                self::put($cells, $column, self::cellText($type, $value, $inline, $strings));
            } elseif ($name === 'row') {
                self::keep($rows, $line, $cells);
                $cells = [];
            }
        }
        $reader->close();

        // Une cellule écrite <c …/> (vide, sans balise de fin) n'apporte rien : elle reste vide.
        return $rows;
    }

    /**
     * @param  list<string>  $strings
     */
    private static function cellText(string $type, ?string $value, ?string $inline, array $strings): string
    {
        return match ($type) {
            's' => $strings[(int) $value] ?? '',
            'inlineStr' => (string) $inline,
            'b' => $value === '1' ? 'TRUE' : ($value === null ? '' : 'FALSE'),
            'e' => '',
            'str' => (string) $value,
            default => self::number((string) $value),
        };
    }

    /** « 2.290197000001E+12 » → « 2290197000001 » : un long numéro tapé comme un nombre. */
    private static function number(string $value): string
    {
        if ($value !== '' && is_numeric($value) && stripos($value, 'e') !== false) {
            $float = (float) $value;
            if (abs($float) < 1e15 && floor($float) === $float) {
                return sprintf('%.0f', $float);
            }
        }

        return $value;
    }

    /** « B12 » → 1 (colonnes comptées à partir de 0). */
    private static function columnIndex(string $ref): int
    {
        $letters = strtoupper((string) preg_replace('/\d+/', '', $ref));
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    /**
     * @param  array<int, string>  $cells
     */
    private static function put(array &$cells, int $column, string $text): void
    {
        if ($column >= 0 && $column < self::MAX_COLUMNS) {
            $cells[$column] = $text;
        }
    }

    /**
     * Garde une ligne si elle a au moins une valeur ; les cases manquantes deviennent du texte vide.
     *
     * @param  array<int, list<string>>  $rows
     * @param  array<int, string>  $cells
     */
    private static function keep(array &$rows, int $line, array $cells): void
    {
        $clean = [];
        $last = -1;
        foreach ($cells as $column => $text) {
            $text = self::clean($text);
            $clean[$column] = $text;
            if ($text !== '') {
                $last = max($last, $column);
            }
        }
        if ($last < 0) {
            return;
        }
        if (count($rows) >= self::MAX_ROWS) {
            throw SpreadsheetUnreadable::because('too_many_rows');
        }
        $row = [];
        for ($i = 0; $i <= $last; $i++) {
            $row[] = $clean[$i] ?? '';
        }
        $rows[$line] = $row;
    }

    private static function clean(string $text): string
    {
        // Espaces insécables et retours à la ligne d'une cellule : un simple espace.
        return trim((string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', $text));
    }

    /**
     * @return array<int, list<string>>
     */
    private static function csv(string $path): array
    {
        $raw = (string) file_get_contents($path);
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        } elseif (str_starts_with($raw, "\xFF\xFE")) {
            $raw = (string) mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
        } elseif (str_starts_with($raw, "\xFE\xFF")) {
            $raw = (string) mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
        }
        if (! mb_check_encoding($raw, 'UTF-8')) {
            // Un CSV enregistré par un ancien Excel : Windows-1252 (accents d'Europe de l'Ouest).
            $raw = (string) mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        if (str_contains($raw, "\0")) {
            throw SpreadsheetUnreadable::because('unreadable');
        }

        $firstLine = (string) strtok($raw, "\n");
        $delimiter = ';';
        $best = -1;
        foreach ([';', ',', "\t", '|'] as $candidate) {
            $count = substr_count($firstLine, $candidate);
            if ($count > $best) {
                $best = $count;
                $delimiter = $candidate;
            }
        }

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw SpreadsheetUnreadable::because('unreadable');
        }
        fwrite($handle, $raw);
        rewind($handle);

        $rows = [];
        $line = 0;
        while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $line++;
            $kept = [];
            foreach (array_slice($cells, 0, self::MAX_COLUMNS) as $column => $text) {
                $kept[$column] = (string) $text;
            }
            self::keep($rows, $line, $kept);
        }
        fclose($handle);

        return $rows;
    }

    private static function xml(string $contents): XMLReader
    {
        $reader = XMLReader::XML($contents, null, LIBXML_NONET | LIBXML_COMPACT);
        if (! $reader instanceof XMLReader) {
            throw SpreadsheetUnreadable::because('unreadable');
        }

        return $reader;
    }
}
