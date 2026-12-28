<?php
declare(strict_types=1);

/** Eroare cu mesaj destinat utilizatorului. */
final class UserError extends RuntimeException {}
final class HttpError extends RuntimeException {}

const PERMISSIONS = [
    'Vizibilitate' => [
        'doc.view_all' => 'Vede toate documentele (exceptând cele confidențiale)',
        'doc.view_dept' => 'Vede documentele departamentului propriu',
        'doc.confidential' => 'Vede și documentele confidențiale dintre cele la care are acces',
    ],
    'Documente' => [
        'doc.create_in' => 'Înregistrează intrări',
        'doc.create_out' => 'Înregistrează ieșiri',
        'doc.create_int' => 'Înregistrează documente interne',
        'doc.edit' => 'Modifică orice document vizibil',
        'doc.assign' => 'Repartizează documente',
        'doc.archive' => 'Clasează și redeschide documente',
        'doc.cancel' => 'Anulează înregistrări',
        'doc.purge' => 'Elimină definitiv fișiere după expirarea termenului de păstrare',
    ],
    'Contracte' => [
        'contract.view' => 'Vede toate contractele (fără drept, fiecare vede doar contractele în grija lui)',
        'contract.manage' => 'Adaugă și modifică contracte, fișierele și documentele lor',
    ],
    'Rapoarte' => [
        'report.view' => 'Vede rapoarte și tipărește registrul',
        'report.export' => 'Exportă în Excel',
    ],
    'Administrare' => [
        'nomen.manage' => 'Administrează corespondenți',
        'user.manage' => 'Administrează utilizatori, roluri și departamente',
        'settings.manage' => 'Administrează registre, tipuri de documente și setări',
        'audit.view' => 'Vede jurnalul de audit',
    ],
    'Date personale' => [
        'gdpr.manage' => 'Răspunde la cererile privind datele personale: caută tot ce există despre o persoană, anonimizează și șterge definitiv fișiere',
    ],
];
const DIRECTIONS = ['IN' => 'Intrare', 'OUT' => 'Ieșire', 'INT' => 'Intern'];
const STATUSES = ['inregistrat' => 'Înregistrat', 'repartizat' => 'Repartizat', 'in_lucru' => 'În lucru', 'finalizat' => 'Finalizat', 'clasat' => 'Clasat', 'anulat' => 'Anulat'];
const OPEN_STATUSES = ['inregistrat', 'repartizat', 'in_lucru'];
const CHANNELS = ['' => '—', 'posta' => 'Poștă', 'curier' => 'Curier', 'email' => 'E-mail', 'personal' => 'Personal, la sediu', 'fax' => 'Fax', 'portal' => 'Portal / platformă online'];
const CONFIDENTIALITY = ['normal' => 'Normal', 'confidential' => 'Confidențial'];
const CORR_KINDS = ['companie' => 'Companie', 'institutie' => 'Instituție', 'persoana' => 'Persoană fizică'];

function cfg(?string $key = null): mixed
{
    static $c = null;
    $c ??= require (getenv('REGISTRATURA_CONFIG') ?: __DIR__ . '/../config/config.php');
    return $key === null ? $c : ($c[$key] ?? null);
}

function setting(string $name, string $default = ''): string
{
    static $s = null;
    $s ??= Db::pairs('SELECT name, value FROM settings');
    return $s[$name] ?? $default;
}

function e(mixed $v): string { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function base_path(): string { return rtrim((string) parse_url((string) cfg('base_url'), PHP_URL_PATH), '/'); }
function url(string $path, array $query = []): string
{
    $query = array_filter($query, fn($v) => $v !== null && $v !== '');
    return base_path() . $path . ($query ? '?' . http_build_query($query) : '');
}
function asset(string $f): string { return url("/assets/$f", ['v' => (string) @filemtime(__DIR__ . "/../public/assets/$f")]); }
/** Codul sursă (AGPL): utilizatorii trebuie să-l poată obține. Se poate schimba din config, cu 'source_url'. */
/** Numele produsului. Căile, baza de date și serviciile păstrează intenționat „registratura”. */
const APP_NAME = 'GETA';
const APP_TAGLINE = 'Gestiune, Evidență, Termene, Alerte';

/** Text jucăuș dacă „modul Geta” e pornit, altfel varianta sobră. Doar pentru interfață. */
function geta(string $sober, string $playful): string { return setting('geta_mode', '0') === '1' ? $playful : $sober; }
const SOURCE_URL = 'https://github.com/Platinium-Network-SRL/registratura';
function source_url(): string { return (string) (cfg('source_url') ?: SOURCE_URL); }
/** Versiunea, de forma AAAA.LL.ZZ.NN (src/VERSION, scrisă de tools/release.sh; goală până la prima publicare)
 *  și, pe server, commit-ul instalat (src/BUILD: „hash dată”, scris la publicare). */
function app_version(): string { static $v = null; return $v ??= trim((string) @file_get_contents(__DIR__ . '/VERSION')); }
function version_label(): string { return app_version() === '' ? 'versiune nepublicată' : 'v' . app_version(); }
function app_build(): ?array
{
    static $b = false;
    if ($b === false) { $p = preg_split('/\s+/', trim((string) @file_get_contents(__DIR__ . '/BUILD'))); $b = count($p) === 2 ? ['commit' => $p[0], 'date' => $p[1]] : null; }
    return $b;
}
/** Adresa logo-ului companiei sau null dacă nu e încărcat. */
function logo_url(): ?string { $v = setting('logo'); return $v === '' ? null : url('/logo', ['v' => $v]); }
/** Etichetele pentru favicon: din logo-ul companiei, dacă există. */
function favicon_tags(): string
{
    $v = setting('logo');
    if ($v === '') return '<link rel="icon" href="' . asset('favicon.svg') . '">';
    return '<link rel="icon" type="image/png" href="' . e(url('/favicon', ['v' => $v])) . '"><link rel="apple-touch-icon" href="' . e(url('/apple-touch-icon', ['v' => $v])) . '">';
}
function full_url(string $path): string { return rtrim((string) cfg('base_url'), '/') . $path; }
function redirect(string $path, array $query = []): never { header('Location: ' . url($path, $query), true, 303); exit; }
function now(): string { return date('Y-m-d H:i:s'); }

function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    $trusted = cfg('trusted_proxies') ?: [];
    if (in_array($ip, $trusted, true) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        // de la dreapta la stânga, prima adresă care nu e proxy de încredere
        foreach (array_reverse(array_map('trim', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']))) as $hop) {
            if (!filter_var($hop, FILTER_VALIDATE_IP)) break;
            $ip = $hop;
            if (!in_array($hop, $trusted, true)) break;
        }
    }
    return $ip;
}

function in(string $k, string $default = ''): string
{
    $v = $_POST[$k] ?? $_GET[$k] ?? $default;
    if (!is_string($v)) return $default;
    $v = mb_scrub($v, 'UTF-8');
    return trim(str_replace(["\0", "\r\n"], ['', "\n"], $v));
}
function in_id(string $k): ?int { $v = in($k); return ctype_digit($v) && (int) $v > 0 && strlen($v) < 10 ? (int) $v : null; }
function in_ids(string $k): array
{
    $v = $_POST[$k] ?? $_GET[$k] ?? [];
    return is_array($v) ? array_values(array_unique(array_filter(array_map(fn($x) => is_string($x) && ctype_digit($x) && strlen($x) < 10 ? (int) $x : 0, $v)))) : [];
}
function in_date(string $k, string $label = 'Data'): ?string
{
    $v = in($k);
    if ($v === '') return null;
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
    if (!$d || $d->format('Y-m-d') !== $v || (int) $d->format('Y') < 1900 || (int) $d->format('Y') > 2200) throw new UserError("$label nu este o dată validă.");
    return $v;
}
function in_enum(string $k, array $allowed, string $default): string { $v = in($k); return array_key_exists($v, $allowed) ? $v : $default; }
function in_text(string $k, int $max, string $label, bool $required = false): string
{
    $v = in($k);
    if ($required && $v === '') throw new UserError("Completează câmpul „{$label}”.");
    if (mb_strlen($v) > $max) throw new UserError("Câmpul „{$label}” depășește $max caractere.");
    return $v;
}

function d(?string $date): string { $t = $date ? strtotime($date) : false; return $t === false ? '' : date('d.m.Y', $t); }
function dt(?string $date): string { return $date ? date('d.m.Y, H:i', strtotime($date)) : ''; }
function human_size(int $b): string { return $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : max(1, (int) round($b / 1024)) . ' KB'; }
/** Numeral românesc corect: 1 document, 2 documente, 20 de documente. */
function nr(int $n, string $one, string $many): string
{
    if ($n === 1) return "1 $one";
    $r = $n % 100;
    return number_format($n, 0, ',', '.') . (($n === 0 || ($r > 0 && $r < 20)) ? ' ' : ' de ') . $many;
}
function doc_no(array $d): string { return ($d['prefix'] !== '' ? $d['prefix'] . '-' : '') . $d['number'] . '/' . $d['year']; }

/** Normalizare pentru căutare: fără diacritice, litere mici, orice altceva decât litere/cifre devine spațiu. */
function fold(string $s): string
{
    $s = Normalizer::normalize(mb_scrub($s, 'UTF-8'), Normalizer::FORM_D) ?: $s;
    $s = preg_replace('/\p{Mn}+/u', '', $s) ?? $s;
    $s = strtr(mb_strtolower($s, 'UTF-8'), ['ß' => 'ss', 'ł' => 'l', 'ø' => 'o', 'đ' => 'd', 'æ' => 'ae', 'œ' => 'oe']);
    return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s) ?? '');
}

function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'; }
/** Token de unică folosință: dublul click pe „Înregistrează” nu consumă două numere. */
function once_field(): string
{
    $t = bin2hex(random_bytes(12));
    $_SESSION['once'] = array_slice(($_SESSION['once'] ?? []) + [$t => time()], -30, null, true);
    return '<input type="hidden" name="_once" value="' . $t . '">';
}
function once_valid(): bool { return isset($_SESSION['once'][in('_once')]); }
function once_consume(): void { unset($_SESSION['once'][in('_once')]); }

function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'][] = [$type, $msg]; }

function render(string $view, array $data = [], string $layout = 'layout'): void
{
    $content = partial($view, $data);
    extract($data, EXTR_SKIP);
    require __DIR__ . "/../views/$layout.php";
}
function partial(string $view, array $data = []): string
{
    extract($data, EXTR_SKIP);
    ob_start();
    require __DIR__ . "/../views/$view.php";
    return (string) ob_get_clean();
}

function options(array $opts, mixed $selected, ?string $empty = null): string
{
    $h = $empty !== null ? '<option value="">' . e($empty) . '</option>' : '';
    foreach ($opts as $k => $v) $h .= '<option value="' . e($k) . '"' . ((string) $k === (string) $selected ? ' selected' : '') . '>' . e($v) . '</option>';
    return $h;
}
function icon(string $n): string { return '<svg class="i" aria-hidden="true"><use href="' . asset('icons.svg') . '#' . $n . '"/></svg>'; }

function encrypt_secret(string $plain): string
{
    $iv = random_bytes(12);
    $ct = openssl_encrypt($plain, 'aes-256-gcm', hash('sha256', 'totp' . cfg('app_key'), true), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $ct);
}
function decrypt_secret(string $enc): string
{
    $b = (string) base64_decode($enc, true);
    $p = openssl_decrypt(substr($b, 28), 'aes-256-gcm', hash('sha256', 'totp' . cfg('app_key'), true), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));
    if ($p === false) throw new RuntimeException('Secretul 2FA nu poate fi decriptat (app_key schimbat?)');
    return $p;
}
