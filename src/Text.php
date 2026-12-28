<?php
declare(strict_types=1);

/** Extrage textul din atașamente (rulat de worker), inclusiv OCR pentru scanări. */
final class Text
{
    private const MAX = 400_000;
    private const MAX_XML = 60_000_000;
    private const OCR_PAGES = 30;

    public static function indexPending(int $limit = 20): int
    {
        $n = 0;
        foreach (['attachments', 'contract_files'] as $table) foreach (Db::all("SELECT id, stored_path, original_name FROM $table WHERE index_status='pending' AND deleted_at IS NULL ORDER BY id LIMIT $limit") as $a) {
            try { $raw = self::extract(cfg('storage') . '/files/' . $a['stored_path'], strtolower(pathinfo($a['original_name'], PATHINFO_EXTENSION))); $st = trim($raw) === '' ? 'empty' : 'ok'; }
            catch (Throwable $e) { error_log("Indexare atașament {$a['id']}: " . $e->getMessage()); $raw = ''; $st = 'error'; }
            $raw = trim(preg_replace('/\s+/u', ' ', mb_strcut(mb_scrub($raw, 'UTF-8'), 0, self::MAX, 'UTF-8')) ?? '');
            Db::update($table, ['content_raw' => $raw, 'content_text' => ' ' . fold($a['original_name'] . ' ' . $raw) . ' ', 'index_status' => $st], 'id=? AND deleted_at IS NULL', [$a['id']]);
            $n++;
        }
        return $n;
    }

    public static function extract(string $f, string $ext): string
    {
        return match ($ext) {
            'pdf' => self::pdf($f),
            'png', 'jpg', 'jpeg', 'tif', 'tiff' => self::ocr($f),
            'docx' => self::zipXml($f, '#^word/(document|header\d*|footer\d*|footnotes)\.xml$#'),
            'xlsx' => self::zipXml($f, '#^xl/(sharedStrings|worksheets/sheet\d+)\.xml$#'),
            'pptx' => self::zipXml($f, '#^ppt/slides/slide\d+\.xml$#'),
            'odt', 'ods' => self::zipXml($f, '#^content\.xml$#'),
            'txt', 'csv', 'eml', 'xml' => self::plain($f),
            default => '',
        };
    }

    private static function plain(string $f): string
    {
        $s = (string) file_get_contents($f, false, null, 0, self::MAX * 2);
        if (!mb_check_encoding($s, 'UTF-8')) $s = (string) @iconv('WINDOWS-1250', 'UTF-8//IGNORE', $s);
        return strip_tags($s);
    }

    private static function pdf(string $f): string
    {
        [$code, $t] = run(['pdftotext', '-q', '-enc', 'UTF-8', $f, '-'], 60);
        if (mb_strlen(trim($t)) > 40) return $t;
        // fără strat de text: scanare
        $dir = sys_get_temp_dir() . '/ocr' . bin2hex(random_bytes(6));
        mkdir($dir, 0700);
        try {
            run(['pdftoppm', '-r', '200', '-gray', '-png', '-l', (string) self::OCR_PAGES, $f, "$dir/p"], 180);
            foreach (glob("$dir/*.png") ?: [] as $p) { $t .= ' ' . self::ocr($p); if (strlen($t) > self::MAX) break; }
        } finally { array_map('unlink', glob("$dir/*") ?: []); @rmdir($dir); }
        if ($code !== 0 && trim($t) === '') throw new RuntimeException("pdftotext cod $code (fișier protejat sau deteriorat)");
        return $t;
    }

    private static function ocr(string $f): string { return run(['tesseract', $f, 'stdout', '-l', (string) cfg('ocr_languages')], 120)[1]; }

    private static function zipXml(string $f, string $re): string
    {
        $z = new ZipArchive();
        if ($z->open($f, ZipArchive::RDONLY) !== true) throw new RuntimeException('arhivă invalidă');
        $t = ''; $total = 0;
        for ($i = 0; $i < min($z->numFiles, 5000); $i++) {
            $st = $z->statIndex($i);
            if (!preg_match($re, $st['name'])) continue;
            if (($total += $st['size']) > self::MAX_XML) break; // protecție la zip bomb
            $xml = (string) $z->getFromIndex($i, self::MAX_XML);
            $t .= ' ' . html_entity_decode(strip_tags(preg_replace('#</(w:p|a:p|text:p|si|c|text:h|w:tab)>|<w:(tab|br)/>#', ' ', $xml) ?? ''), ENT_QUOTES | ENT_XML1, 'UTF-8');
        }
        $z->close();
        return $t;
    }
}
