<?php
declare(strict_types=1);

/**
 * Conținutul pentru fereastra de previzualizare, pentru formatele pe care browserul nu le afișează singur.
 * Răspunsuri: text, paragrafe, tabele (foi) sau mesaj; mereu limitate ca mărime.
 */
final class Preview
{
    private const MAX_TEXT = 1_000_000;
    private const MAX_ROWS = 1000;
    private const MAX_COLS = 60;
    private const MAX_XML = 40_000_000;

    public static function build(array $a): array
    {
        $f = cfg('storage') . '/files/' . $a['stored_path'];
        if (!is_file($f)) return ['kind' => 'none', 'message' => 'Fișierul lipsește din stocare.'];
        $ext = strtolower(pathinfo($a['original_name'], PATHINFO_EXTENSION));
        try {
            $r = match ($ext) {
                'txt', 'xml', 'eml' => ['kind' => 'text', 'text' => self::plain($f)],
                'csv' => ['kind' => 'sheets', 'sheets' => [['name' => 'CSV', 'rows' => self::csv($f)]]],
                'xlsx' => ['kind' => 'sheets', 'sheets' => self::xlsx($f)],
                'docx' => ['kind' => 'paras', 'paras' => self::paras($f, '#^word/document\.xml$#', 'w:p', '#<w:pStyle w:val="(Heading|Titlu|Title)#i')],
                'odt' => ['kind' => 'paras', 'paras' => self::paras($f, '#^content\.xml$#', 'text:(?:p|h)', '#^<text:h#')],
                'pptx' => ['kind' => 'paras', 'paras' => self::slides($f)],
                'zip', 'asice' => ['kind' => 'sheets', 'sheets' => [['name' => 'Conținutul arhivei', 'rows' => self::zipList($f)]]],
                default => null,
            };
        } catch (Throwable $e) {
            error_log("Previzualizare atașament {$a['id']}: " . $e->getMessage());
            $r = null;
        }
        // altfel: textul extras la indexare (PDF, imagini prin OCR, ODS, DOC, XLS)
        $r ??= trim((string) $a['content_raw']) !== ''
            ? ['kind' => 'text', 'text' => (string) $a['content_raw'], 'extracted' => true]
            : ['kind' => 'none', 'message' => match ($a['index_status']) {
                'pending' => 'Textul fișierului se extrage în acest moment. Revino peste un minut.',
                'error' => 'Fișierul nu a putut fi citit (protejat sau deteriorat). Descarcă-l pentru a-l deschide.',
                default => 'Acest tip de fișier nu poate fi previzualizat. Descarcă-l pentru a-l deschide.',
            }];
        return $r;
    }

    /** Doar textul extras la indexare, pentru comutarea „Text” la PDF și imagini. */
    public static function extracted(array $a): array
    {
        return trim((string) $a['content_raw']) !== ''
            ? ['kind' => 'text', 'text' => (string) $a['content_raw'], 'extracted' => true]
            : ['kind' => 'none', 'message' => $a['index_status'] === 'pending' ? 'Textul se extrage în acest moment. Revino peste un minut.' : 'Fișierul nu conține text recunoscut.'];
    }

    private static function utf8(string $s): string
    {
        if (str_starts_with($s, "\xEF\xBB\xBF")) $s = substr($s, 3);
        return mb_check_encoding($s, 'UTF-8') ? $s : (string) @iconv('WINDOWS-1250', 'UTF-8//IGNORE', $s);
    }

    private static function plain(string $f): string
    {
        return mb_scrub(self::utf8((string) file_get_contents($f, false, null, 0, self::MAX_TEXT)), 'UTF-8');
    }

    private static function csv(string $f): array
    {
        $s = self::plain($f);
        $line = strtok($s, "\n") ?: '';
        $counts = [';' => substr_count($line, ';'), ',' => substr_count($line, ','), "\t" => substr_count($line, "\t")];
        arsort($counts);
        $h = fopen('php://temp', 'r+'); fwrite($h, $s); rewind($h);
        $rows = [];
        while (count($rows) < self::MAX_ROWS && ($r = fgetcsv($h, null, (string) array_key_first($counts), '"', '')) !== false) {
            if ($r !== [null]) $rows[] = array_slice(array_map('strval', $r), 0, self::MAX_COLS);
        }
        fclose($h);
        return $rows;
    }

    private static function zip(string $f): ZipArchive
    {
        $z = new ZipArchive();
        if ($z->open($f, ZipArchive::RDONLY) !== true) throw new RuntimeException('arhivă invalidă');
        return $z;
    }

    private static function entry(ZipArchive $z, string $name): string
    {
        $st = $z->statName($name);
        if ($st === false) return '';
        if ($st['size'] > self::MAX_XML) throw new RuntimeException("$name prea mare"); // protecție la zip bomb
        return (string) $z->getFromName($name, self::MAX_XML);
    }

    private static function xml(string $s): ?SimpleXMLElement
    {
        if ($s === '') return null;
        return simplexml_load_string($s, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT) ?: null;
    }

    private static function xlsx(string $f): array
    {
        $z = self::zip($f);
        try {
            $strings = [];
            if ($x = self::xml(self::entry($z, 'xl/sharedStrings.xml'))) {
                foreach ($x->si as $si) $strings[] = isset($si->t) ? (string) $si->t : implode('', array_map('strval', $si->xpath('.//*[local-name()="t"]') ?: []));
            }
            $targets = [];
            if ($x = self::xml(self::entry($z, 'xl/_rels/workbook.xml.rels'))) {
                foreach ($x->Relationship as $r) $targets[(string) $r['Id']] = ltrim(preg_replace('#^/?xl/#', '', (string) $r['Target']) ?? '', '/');
            }
            $sheets = [];
            $wb = self::xml(self::entry($z, 'xl/workbook.xml'));
            foreach ($wb ? ($wb->xpath('//*[local-name()="sheet"]') ?: []) : [] as $sh) {
                $rid = (string) ($sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? '');
                $path = 'xl/' . ($targets[$rid] ?? '');
                if (count($sheets) >= 30 || !($x = self::xml(self::entry($z, $path)))) continue;
                $rows = [];
                foreach ($x->sheetData->row ?? [] as $row) {
                    if (count($rows) >= self::MAX_ROWS) break;
                    $cells = [];
                    foreach ($row->c as $c) {
                        $col = self::colIndex((string) $c['r']) ?? count($cells);
                        if ($col >= self::MAX_COLS) continue;
                        $t = (string) $c['t'];
                        $v = match ($t) {
                            's' => $strings[(int) $c->v] ?? '',
                            'inlineStr' => implode('', array_map('strval', $c->xpath('.//*[local-name()="t"]') ?: [])),
                            'b' => (string) $c->v === '1' ? 'ADEVĂRAT' : 'FALS',
                            default => (string) $c->v,
                        };
                        $cells[$col] = $v;
                    }
                    if (!$cells) continue;
                    $out = array_fill(0, max(array_keys($cells)) + 1, '');
                    foreach ($cells as $i => $v) $out[$i] = $v;
                    $rows[] = $out;
                }
                $sheets[] = ['name' => (string) $sh['name'], 'rows' => $rows];
            }
            return $sheets;
        } finally { $z->close(); }
    }

    private static function colIndex(string $ref): ?int
    {
        if (!preg_match('/^([A-Z]{1,3})\d*$/', $ref, $m)) return null;
        $n = 0;
        foreach (str_split($m[1]) as $ch) $n = $n * 26 + ord($ch) - 64;
        return $n - 1;
    }

    /** Paragrafe din XML-ul unui document; [text, titlu?]. */
    private static function paras(string $f, string $re, string $tag, string $headingRe): array
    {
        $z = self::zip($f);
        try {
            for ($i = 0; $i < min($z->numFiles, 5000); $i++) if (preg_match($re, (string) $z->getNameIndex($i))) return self::splitParas(self::entry($z, (string) $z->getNameIndex($i)), $tag, $headingRe);
            return [];
        } finally { $z->close(); }
    }

    private static function splitParas(string $xml, string $tag, string $headingRe): array
    {
        $out = []; $len = 0;
        preg_match_all("#<$tag\\b.*?</$tag>#s", $xml, $m);
        foreach ($m[0] as $p) {
            $t = preg_replace('#<w:tab/>|<w:br/>|<text:tab/>|<text:line-break/>#', ' ', $p) ?? '';
            $t = trim(html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_XML1, 'UTF-8'));
            if ($t === '') continue;
            $out[] = [$t, (bool) preg_match($headingRe, $p)];
            if (($len += strlen($t)) > self::MAX_TEXT) break;
        }
        return $out;
    }

    private static function slides(string $f): array
    {
        $z = self::zip($f);
        try {
            $names = [];
            for ($i = 0; $i < min($z->numFiles, 5000); $i++) if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', (string) $z->getNameIndex($i), $m)) $names[(int) $m[1]] = $m[0];
            ksort($names);
            $out = [];
            foreach ($names as $n => $name) {
                $out[] = ["Diapozitivul $n", true];
                array_push($out, ...self::splitParas(self::entry($z, $name), 'a:p', '#^$#'));
            }
            return $out;
        } finally { $z->close(); }
    }

    private static function zipList(string $f): array
    {
        $z = self::zip($f);
        try {
            $rows = [['Fișier', 'Mărime']];
            for ($i = 0; $i < min($z->numFiles, self::MAX_ROWS); $i++) {
                $st = $z->statIndex($i);
                if (!str_ends_with($st['name'], '/')) $rows[] = [$st['name'], human_size((int) $st['size'])];
            }
            return $rows;
        } finally { $z->close(); }
    }
}
