<?php

declare(strict_types=1);

namespace App\Support\Spreadsheet;

use RuntimeException;
use ZipArchive;

/**
 * Écrit un classeur Excel (.xlsx) d'une feuille : une ligne d'en-tête en gras et figée, puis
 * des lignes de texte. Tout est écrit en texte (format « @ ») : un téléphone ou un code garde
 * ses zéros de tête, et une colonne vide reste au format texte pour ce qu'on y tapera. Seul un
 * nombre à virgule (float, un montant) s'écrit comme un nombre, pour que le tableur puisse l'additionner.
 */
final class SpreadsheetWriter
{
    /**
     * Crée le fichier dans le dossier temporaire et rend son chemin (à effacer après l'envoi).
     *
     * @param  list<string>  $header
     * @param  iterable<list<string|int|float|null>>  $rows
     */
    public static function xlsx(array $header, iterable $rows, string $sheet = 'Sheet1'): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('ZipArchive manquant : extension PHP zip requise.');
        }
        $path = tempnam(sys_get_temp_dir(), 'ngx');
        if ($path === false) {
            throw new RuntimeException('Fichier temporaire impossible.');
        }

        $widths = array_map(fn (string $h): int => mb_strlen($h), $header);
        $body = '';
        $line = 1;
        foreach ($rows as $row) {
            $line++;
            $body .= self::row($line, $row, 2);
            foreach ($row as $i => $value) {
                $widths[$i] = max($widths[$i] ?? 0, mb_strlen((string) $value));
            }
        }

        $columns = max(1, count($widths));
        $cols = '';
        for ($i = 0; $i < $columns; $i++) {
            $width = min(60, max(10, ($widths[$i] ?? 0) + 3));
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$width.'" style="2" customWidth="1"/>';
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15"/>'
            .'<cols>'.$cols.'</cols>'
            .'<sheetData>'.self::row(1, $header, 1).$body.'</sheetData>'
            .'</worksheet>';

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Archive impossible.');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.self::escape(self::sheetName($sheet)).'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="4">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="49" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/>'
            .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        return $path;
    }

    /**
     * @param  list<string|int|float|null>  $cells
     */
    private static function row(int $line, array $cells, int $style): string
    {
        $xml = '<row r="'.$line.'">';
        foreach ($cells as $i => $value) {
            $ref = self::column($i).$line;
            if (is_float($value)) {
                $xml .= '<c r="'.$ref.'" s="3"><v>'.rtrim(rtrim(sprintf('%.6F', $value), '0'), '.').'</v></c>';

                continue;
            }
            $text = (string) $value;
            $xml .= $text === ''
                ? '<c r="'.$ref.'" s="'.$style.'"/>'
                : '<c r="'.$ref.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.self::escape($text).'</t></is></c>';
        }

        return $xml.'</row>';
    }

    /** 0 → A, 25 → Z, 26 → AA. */
    private static function column(int $index): string
    {
        $name = '';
        $index++;
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $name = chr(65 + $mod).$name;
            $index = intdiv($index - $mod, 26);
        }

        return $name;
    }

    private static function escape(string $text): string
    {
        // Les caractères de contrôle sont interdits en XML : on les retire.
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** Un nom de feuille Excel : 31 caractères au plus, sans : \ / ? * [ ]. */
    private static function sheetName(string $name): string
    {
        $name = trim((string) preg_replace('#[:\\\\/?*\[\]]#', ' ', $name));

        return mb_substr($name === '' ? 'Sheet1' : $name, 0, 31);
    }
}
