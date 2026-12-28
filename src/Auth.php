<?php
declare(strict_types=1);

final class Auth
{
    private const MAX_FAILS_USER = 5;
    private const MAX_FAILS_IP = 25;
    private const WINDOW_MIN = 15;
    private static ?array $user = null;

    public static function user(): ?array { return self::$user; }
    public static function id(): int { return (int) (self::$user['id'] ?? 0); }
    public static function can(string $perm): bool { return self::$user !== null && in_array($perm, self::$user['perms'], true); }
    /** Doar din consolă (autoverificarea): acționează ca utilizatorul dat, fără sesiune. */
    public static function actAs(?array $u): void { if (PHP_SAPI !== 'cli') throw new LogicException('actAs doar din consolă'); self::$user = $u; }
    public static function need(string $perm): void { if (!self::can($perm)) throw new HttpError('Nu ai dreptul necesar pentru această operațiune.', 403); }

    public static function startSession(): void
    {
        $https = self::https();
        ini_set('session.save_path', cfg('storage') . '/sessions');
        ini_set('session.gc_maxlifetime', '43200');
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '200');
        ini_set('session.use_strict_mode', '1');
        session_name($https ? '__Host-reg' : 'reg');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
        if (empty($_SESSION['uid'])) { self::resume(); return; }
        $u = self::load((int) $_SESSION['uid']);
        $idle = max(5, (int) setting('session_minutes', '60')) * 60;
        if (!$u || !$u['active'] || !Ldap::allowed($u) || (int) $u['session_version'] !== (int) $_SESSION['ver']
            || time() - (int) $_SESSION['seen'] > $idle || time() - (int) $_SESSION['login'] > 43200) {
            $_SESSION = [];
            session_regenerate_id(true);
            if (!self::resume()) flash('Sesiunea a expirat. Autentifică-te din nou.', 'warn');
            return;
        }
        $_SESSION['seen'] = time();
        self::$user = $u;
    }

    private static function load(int $id): ?array
    {
        $u = Db::one('SELECT u.*, r.name role_name, d.name department_name FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN departments d ON d.id=u.department_id WHERE u.id=?', [$id]);
        if ($u) $u['perms'] = Db::col('SELECT permission FROM role_permissions WHERE role_id=?', [$u['role_id']]);
        return $u;
    }

    private static function throttled(string $username): bool
    {
        $since = date('Y-m-d H:i:s', time() - self::WINDOW_MIN * 60);
        return Db::val('SELECT COUNT(*) FROM login_attempts WHERE username=? AND at>?', [$username, $since]) >= self::MAX_FAILS_USER
            || Db::val('SELECT COUNT(*) FROM login_attempts WHERE ip=? AND at>?', [client_ip(), $since]) >= self::MAX_FAILS_IP;
    }

    private static function fail(string $username, string $why): never
    {
        Db::insert('login_attempts', ['username' => $username, 'ip' => client_ip(), 'at' => now()]);
        Audit::log('login.esuat', '', null, ['utilizator' => $username, 'motiv' => $why]);
        throw new UserError($why === '2fa' ? 'Codul nu este valid sau a fost deja folosit.' : 'Utilizator sau parolă greșită.');
    }

    /** true = autentificat; false = mai e nevoie de codul 2FA */
    public static function login(string $username, string $password, bool $remember = false): bool
    {
        $mode = Ldap::mode();
        $username = mb_substr($mode === 'local' ? $username : Ldap::normalize($username), 0, 60);
        if (self::throttled($username)) throw new UserError('Prea multe încercări eșuate. Reîncearcă peste ' . self::WINDOW_MIN . ' minute.');
        $u = Db::one('SELECT * FROM users WHERE username=?', [$username]);
        if ($mode === 'domeniu' || ($mode === 'mixt' && (!$u || Ldap::isDomainUser($u)))) $u = self::domainLogin($username, $password, $u);
        else {
            // hash fictiv: timpul de răspuns nu dezvăluie dacă utilizatorul există
            $hash = $u['password_hash'] ?? '$2y$12$Z5Fswus/kMc3p5jKNCqEiuYaZ7oS5dS.I7YXQhAteV2kNDExTPH1G';
            $ok = password_verify($password, $hash);
            if (!$u || !$ok || !$u['active']) self::fail($username, !$u ? 'necunoscut' : ($ok ? 'cont dezactivat' : 'parola'));
            if (password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 12])) Db::update('users', ['password_hash' => self::hash($password)], 'id=?', [$u['id']]);
        }
        if ($u['totp_secret']) {
            session_regenerate_id(true);
            $_SESSION['pending2fa'] = ['uid' => (int) $u['id'], 'at' => time(), 'remember' => $remember];
            return false;
        }
        self::establish($u);
        if ($remember) self::remember($u);
        return true;
    }

    /** Parola verificată de domain controller; contul local se creează sau se actualizează după grupurile AD. */
    private static function domainLogin(string $username, string $password, ?array $u): array
    {
        try { $info = Ldap::authenticate($username, $password); }
        catch (RuntimeException $e) {
            error_log('LDAP: ' . $e->getMessage());
            Audit::log('login.esuat', '', null, ['utilizator' => $username, 'motiv' => 'domain controller indisponibil']);
            throw new UserError('Serverul de domeniu nu răspunde. Încearcă din nou peste câteva minute sau anunță administratorul.');
        }
        if (!$info) self::fail($username, 'parola (domeniu)');
        // contul redenumit în AD rămâne același cont: se caută întâi după identificatorul AD
        $u = Db::one('SELECT * FROM users WHERE password_hash=?', ['ldap:' . $info['guid']]) ?? ($info['username'] === $username ? $u : Db::one('SELECT * FROM users WHERE username=?', [$info['username']]));
        try { return Ldap::provision($info, $u); }
        catch (UserError $e) { Audit::log('login.esuat', '', null, ['utilizator' => $username, 'motiv' => $e->getMessage()]); throw $e; }
    }

    /** Confirmarea parolei pentru operațiuni sensibile: locală sau prin domain controller. */
    public static function checkPassword(array $u, string $password): bool
    {
        if (!Ldap::isDomainUser($u)) return password_verify($password, $u['password_hash']);
        try { $info = Ldap::authenticate($u['username'], $password); }
        catch (RuntimeException $e) { error_log('LDAP: ' . $e->getMessage()); throw new UserError('Serverul de domeniu nu răspunde. Încearcă din nou mai târziu.'); }
        return $info !== null && 'ldap:' . $info['guid'] === $u['password_hash'];
    }

    public static function login2fa(string $code): void
    {
        $p = $_SESSION['pending2fa'] ?? null;
        if (!$p || time() - $p['at'] > 300) { unset($_SESSION['pending2fa']); redirect('/login'); }
        $u = Db::one('SELECT * FROM users WHERE id=? AND active=1', [$p['uid']]) ?? redirect('/login');
        if (self::throttled($u['username'])) throw new UserError('Prea multe încercări eșuate. Reîncearcă mai târziu.');
        $step = Totp::verify(decrypt_secret($u['totp_secret']), $code, (int) $u['totp_last_step']);
        // UPDATE condiționat: același cod nu trece de două ori nici în cereri simultane
        if ($step === null || !Db::q('UPDATE users SET totp_last_step=? WHERE id=? AND totp_last_step<?', [$step, $u['id'], $step])->rowCount()) self::fail($u['username'], '2fa');
        self::establish($u);
        if (!empty($p['remember'])) self::remember($u);
    }

    private static function establish(array $u, bool $resumed = false): void
    {
        session_regenerate_id(true);
        $_SESSION = ['uid' => (int) $u['id'], 'ver' => (int) $u['session_version'], 'seen' => time(), 'login' => time()];
        Db::q('DELETE FROM login_attempts WHERE username=?', [$u['username']]);
        Db::update('users', ['last_login_at' => now()], 'id=?', [$u['id']]);
        self::$user = self::load((int) $u['id']);
        Audit::log('login', 'user', (int) $u['id'], $resumed ? ['mod' => 'autentificare păstrată'] : []);
    }

    /* ---- Păstrarea autentificării: cookie semnat cu app_key, valabil cel mult remember_days (≤ 30) de la autentificare.
       Conține versiunea sesiunii: schimbarea parolei, resetarea sau „deconectează celelalte dispozitive” îl anulează. ---- */
    public const REMEMBER_MAX_DAYS = 30;
    public static function rememberDays(): int { return max(0, min(self::REMEMBER_MAX_DAYS, (int) setting('remember_days', '30'))); }
    private static function https(): bool { return str_starts_with((string) cfg('base_url'), 'https://'); }
    private static function remCookie(): string { return self::https() ? '__Host-rem' : 'rem'; }
    private static function remSign(string $payload): string { return hash_hmac('sha256', $payload, 'remember' . cfg('app_key')); }
    private static function remSet(string $value, int $expires): void
    {
        setcookie(self::remCookie(), $value, ['expires' => $expires, 'path' => '/', 'secure' => self::https(), 'httponly' => true, 'samesite' => 'Lax']);
    }

    /** Emite cookie-ul; $expires păstrează termenul inițial când cookie-ul doar se reînnoiește (fără prelungire). */
    private static function remember(array $u, ?int $expires = null): void
    {
        $days = self::rememberDays();
        if (!$days) return;
        $expires ??= time() + $days * 86400;
        $payload = implode('.', [(int) $u['id'], (int) $u['session_version'], $expires, bin2hex(random_bytes(8))]);
        self::remSet($payload . '.' . self::remSign($payload), $expires);
    }

    /** Termenul și utilizatorul din cookie, dacă semnătura e validă și termenul nu a trecut. */
    private static function remRead(): ?array
    {
        $c = $_COOKIE[self::remCookie()] ?? '';
        if (!is_string($c) || !preg_match('/^(\d+)\.(\d+)\.(\d+)\.[0-9a-f]{16}\.([0-9a-f]{64})$/D', $c, $m)) return null;
        if (!hash_equals(self::remSign(substr($c, 0, -65)), $m[4])) return null;
        $exp = (int) $m[3];
        // termenul trecut sau mai lung decât permite acum setarea (dacă administratorul a redus-o)
        if ($exp <= time() || $exp > time() + self::rememberDays() * 86400) return null;
        return ['uid' => (int) $m[1], 'ver' => (int) $m[2], 'exp' => $exp];
    }

    /** Reface sesiunea din cookie; false dacă nu există unul valabil. */
    private static function resume(): bool
    {
        if (!isset($_COOKIE[self::remCookie()])) return false;
        $r = self::remRead();
        $u = $r ? Db::one('SELECT * FROM users WHERE id=? AND active=1', [$r['uid']]) : null;
        if (!$u || !Ldap::allowed($u) || (int) $u['session_version'] !== $r['ver']) { self::forget(); return false; }
        self::establish($u, true);
        return true;
    }

    public static function forget(): void { if (isset($_COOKIE[self::remCookie()])) self::remSet('', 1); }

    public static function logout(): void
    {
        if (self::$user) Audit::log('logout', 'user', self::id());
        self::forget();
        $_SESSION = [];
        session_regenerate_id(true);
    }

    public static function hash(string $p): string { return password_hash($p, PASSWORD_BCRYPT, ['cost' => 12]); }

    public static function checkPolicy(string $p, string $username): void
    {
        if (mb_strlen($p) < 12) throw new UserError('Parola trebuie să aibă cel puțin 12 caractere.');
        if (strlen($p) > 72) throw new UserError('Parola este prea lungă (maximum 72 de octeți).');
        if (count(array_unique(mb_str_split($p))) < 6) throw new UserError('Parola este prea simplă: folosește mai multe caractere diferite.');
        if (stripos($p, $username) !== false) throw new UserError('Parola nu poate conține numele de utilizator.');
    }

    /** Invalidează toate sesiunile utilizatorului; sesiunea curentă rămâne validă dacă este a lui. */
    public static function bumpSession(int $userId): void
    {
        Db::q('UPDATE users SET session_version=session_version+1 WHERE id=?', [$userId]);
        if ($userId === self::id()) {
            $r = self::remRead();
            session_regenerate_id(true); $_SESSION['ver'] = (int) Db::val('SELECT session_version FROM users WHERE id=?', [$userId]);
            // dispozitivul curent rămâne păstrat, cu același termen; celelalte își pierd cookie-ul
            if ($r && $r['uid'] === $userId) self::remember(['id' => $userId, 'session_version' => $_SESSION['ver']], $r['exp']);
        }
    }

    public static function randomPassword(): string
    {
        $a = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $s = '';
        for ($i = 0; $i < 16; $i++) $s .= ($i && $i % 4 === 0 ? '-' : '') . $a[random_int(0, strlen($a) - 1)];
        return $s;
    }
}
