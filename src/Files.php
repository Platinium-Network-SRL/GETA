<?php
declare(strict_types=1);

final class Files
{
    /** extensie => tipuri MIME acceptate după conținut */
    private const ALLOWED = [
        'pdf' => ['application/pdf'], 'png' => ['image/png'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'tif' => ['image/tiff'], 'tiff' => ['image/tiff'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
        'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip'], 'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip'],
        'doc' => ['application/msword', 'application/CDFV2', 'application/vnd.ms-office', 'application/x-ole-storage'],
        'xls' => ['application/vnd.ms-excel', 'application/CDFV2', 'application/vnd.ms-office', 'application/x-ole-storage'],
        'txt' => ['text/plain'], 'csv' => ['text/plain', 'text/csv', 'application/csv'], 'eml' => ['message/rfc822', 'text/plain', 'text/html'], 'msg' => ['application/vnd.ms-outlook', 'application/CDFV2', 'application/vnd.ms-office', 'application/x-ole-storage'],
        'zip' => ['application/zip'], 'p7m' => ['application/pkcs7-mime', 'application/octet-stream', 'application/x-pkcs7-mime'], 'p7s' => ['application/pkcs7-signature', 'application/octet-stream', 'text/plain'], 'asice' => ['application/zip', 'application/octet-stream', 'application/vnd.etsi.asic-e+zip'],
        'xml' => ['text/xml', 'application/xml', 'text/plain'],
    ];
    public static function accept(): string { return '.' . implode(',.', array_keys(self::ALLOWED)); }

    /** Transformă $_FILES[name][] în listă. */
    public static function uploaded(string $field): array
    {
        $out = [];
        foreach ((array) ($_FILES[$field]['name'] ?? []) as $i => $name) {
            $err = ((array) $_FILES[$field]['error'])[$i];
            if ($err === UPLOAD_ERR_NO_FILE) continue;
            if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) throw new UserError("„{$name}” depășește limita de " . cfg('max_upload_mb') . ' MB.');
            if ($err !== UPLOAD_ERR_OK) throw new UserError("„{$name}” nu a putut fi încărcat (cod $err).");
            $out[] = ['name' => (string) $name, 'tmp' => ((array) $_FILES[$field]['tmp_name'])[$i], 'size' => ((array) $_FILES[$field]['size'])[$i]];
        }
        return $out;
    }

    public static function store(array $files): array
    {
        $stored = [];
        try {
            foreach ($files as $f) {
                $name = mb_substr(preg_replace('/[\x00-\x1f\x7f\/\\\\]+/u', '_', mb_scrub($f['name'], 'UTF-8')), -200);
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (!isset(self::ALLOWED[$ext])) throw new UserError("Tipul fișierului „{$name}” nu este acceptat.");
                if ($f['size'] < 1) throw new UserError("„{$name}” este gol.");
                if ($f['size'] > cfg('max_upload_mb') * 1048576) throw new UserError("„{$name}” depășește limita de " . cfg('max_upload_mb') . ' MB.');
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp']) ?: '';
                if (!in_array($mime, self::ALLOWED[$ext], true)) throw new UserError("Conținutul fișierului „{$name}” nu corespunde extensiei .$ext.");
                self::scan($f['tmp'], $name);
                $rel = date('Y/m') . '/' . bin2hex(random_bytes(20)) . '.bin';
                $abs = cfg('storage') . "/files/$rel";
                if (!is_dir(dirname($abs)) && !@mkdir(dirname($abs), 0750, true) && !is_dir(dirname($abs))) throw new RuntimeException('Nu pot crea directorul de stocare');
                if (!(is_uploaded_file($f['tmp']) ? move_uploaded_file($f['tmp'], $abs) : (PHP_SAPI === 'cli' && copy($f['tmp'], $abs)))) throw new RuntimeException('Nu pot scrie în stocare');
                chmod($abs, 0640);
                $stored[] = ['original_name' => $name, 'stored_path' => $rel, 'mime' => self::ALLOWED[$ext][0], 'size' => filesize($abs), 'sha256' => hash_file('sha256', $abs)];
            }
        } catch (Throwable $e) { self::discard($stored); throw $e; }
        return $stored;
    }

    public static function discard(array $stored): void { foreach ($stored as $s) @unlink(cfg('storage') . '/files/' . $s['stored_path']); }

    public static function attach(int $docId, array $stored): void
    {
        foreach ($stored as $s) Db::insert('attachments', $s + ['document_id' => $docId, 'uploaded_by' => Auth::id(), 'uploaded_at' => now()]);
    }

    private static function scan(string $path, string $name): void
    {
        if (!cfg('clamav')) return;
        // --fdpass: demonul clamd nu are drept de citire pe fișierul temporar al php-fpm
        [$code, $out] = run(['clamdscan', '--fdpass', '--no-summary', $path], 120);
        if ($code === 0) return;
        if ($code === 1) { Audit::log('fisier.infectat', '', null, ['fisier' => $name, 'rezultat' => mb_substr($out, -200)]); throw new UserError("„{$name}” a fost respins: antivirusul a detectat conținut periculos."); }
        error_log("clamdscan: cod $code $out");
        throw new UserError('Scanarea antivirus nu funcționează momentan, deci fișierul nu a fost acceptat. Anunță administratorul.');
    }

    public static function send(array $a, bool $inline): never
    {
        $path = cfg('storage') . '/files/' . $a['stored_path'];
        if (!is_file($path)) throw new HttpError('Fișierul lipsește din stocare. Anunță administratorul.', 404);
        $inline = $inline && in_array($a['mime'], ['application/pdf', 'image/png', 'image/jpeg'], true);
        $ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', $a['original_name']);
        session_write_close();
        header('Content-Type: ' . $a['mime']);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename=\"$ascii\"; filename*=UTF-8''" . rawurlencode($a['original_name']));
        header('Cache-Control: private, no-store');
        header('X-Frame-Options: SAMEORIGIN');
        // sandbox blochează vizualizatorul PDF din Chrome, deci se aplică doar celorlalte tipuri
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'self'; object-src 'self'; style-src 'unsafe-inline'; img-src 'self'" . ($a['mime'] === 'application/pdf' ? '' : '; sandbox'));
        while (ob_get_level()) ob_end_clean();
        readfile($path);
        exit;
    }
}

/** Rulează o comandă fără shell, cu limită de timp. @return array{0:int,1:string} */
function run(array $cmd, int $timeout): array
{
    $p = proc_open(['timeout', '-k', '5', (string) $timeout, ...$cmd], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    if (!is_resource($p)) return [127, ''];
    $out = (string) stream_get_contents($pipes[1], 20_000_000);
    fclose($pipes[1]);
    return [proc_close($p), $out];
}
