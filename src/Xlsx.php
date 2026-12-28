<?php
declare(strict_types=1);

/** Export XLSX fără dependențe. Valorile sunt text inline, deci nu pot deveni formule. */
final class Xlsx
{
    /** @param list<array{0:string,1:int}> $cols [titlu, lățime] */
    public static function send(string $file, string $sheet, array $cols, iterable $rows): never
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xl'); $xml = tempnam(sys_get_temp_dir(), 'xs');
        $x = fn($v) => htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', mb_strcut(mb_scrub((string) $v), 0, 32000)) ?? '', ENT_XML1 | ENT_QUOTES);
        $name = function (int $i): string { $s = ''; for ($i++; $i; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; };
        $f = fopen($xml, 'w');
        fwrite($f, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>');
        foreach ($cols as $i => $c) fwrite($f, '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $c[1] . '" customWidth="1"/>');
        fwrite($f, '</cols><sheetData>');
        $r = 0;
        $line = function (array $vals, int $style) use ($f, $x, $name, &$r) {
            $r++; fwrite($f, "<row r=\"$r\">");
            foreach (array_values($vals) as $i => $v) {
                if ($v === null || $v === '') continue;
                $ref = $name($i) . $r;
                fwrite($f, is_int($v) || is_float($v) ? "<c r=\"$ref\" s=\"$style\"><v>$v</v></c>" : "<c r=\"$ref\" s=\"$style\" t=\"inlineStr\"><is><t xml:space=\"preserve\">{$x($v)}</t></is></c>");
            }
            fwrite($f, '</row>');
        };
        $line(array_column($cols, 0), 1);
        foreach ($rows as $row) $line($row, 0);
        fwrite($f, '</sheetData><autoFilter ref="A1:' . $name(count($cols) - 1) . max(1, $r) . '"/></worksheet>');
        fclose($f);
        $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $x(mb_substr($sheet, 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $z->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf xfId="0"/><xf xfId="0" fontId="1" applyFont="1"/></cellXfs></styleSheet>');
        $z->addFile($xml, 'xl/worksheets/sheet1.xml');
        $z->close(); unlink($xml);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment; filename=\"$file\"");
        header('Content-Length: ' . filesize($tmp));
        header('Cache-Control: private, no-store');
        readfile($tmp); unlink($tmp);
        exit;
    }
}
