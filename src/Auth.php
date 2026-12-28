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
    public static function need(string $perm): void { if (!self::can($perm)) throw new HttpError('Nu ai dreptul necesar pentru această operațiune.', 403); }

    public static function startSession(): void
    {
        $https = str_starts_with((string) cfg('base_url'), 'https://');
        ini_set('session.save_path', cfg('storage') . '/sessions');
        ini_set('session.gc_maxlifetime', '43200');
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '200');
        ini_set('session.use_strict_mode', '1');
        session_name($https ? '__Host-reg' : 'reg');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
        if (empty($_SESSION['uid'])) return;
        $u = self::load((int) $_SESSION['uid']);
        $idle = max(5, (int) setting('session_minutes', '60')) * 60;
        if (!$u || !$u['active'] || (int) $u['session_version'] !== (int) $_SESSION['ver']
            || time() - (int) $_SESSION['seen'] > $idle || time() - (int) $_SESSION['login'] > 43200) {
            $_SESSION = [];
            session_regenerate_id(true);
            flash('Sesiunea a expirat. Autentifică-te din nou.', 'warn');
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
    public static function login(string $username, string $password): bool
    {
        $username = mb_substr($username, 0, 60);
        if (self::throttled($username)) throw new UserError('Prea multe încercări eșuate. Reîncearcă peste ' . self::WINDOW_MIN . ' minute.');
        $u = Db::one('SELECT * FROM users WHERE username=?', [$username]);
        // hash fictiv: timpul de răspuns nu dezvăluie dacă utilizatorul există
        $hash = $u['password_hash'] ?? '$2y$12$Z5Fswus/kMc3p5jKNCqEiuYaZ7oS5dS.I7YXQhAteV2kNDExTPH1G';
        $ok = password_verify($password, $hash);
        if (!$u || !$ok || !$u['active']) self::fail($username, !$u ? 'necunoscut' : ($ok ? 'cont dezactivat' : 'parola'));
        if (password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 12])) Db::update('users', ['password_hash' => self::hash($password)], 'id=?', [$u['id']]);
        if ($u['totp_secret']) {
            session_regenerate_id(true);
            $_SESSION['pending2fa'] = ['uid' => (int) $u['id'], 'at' => time()];
            return false;
        }
        self::establish($u);
        return true;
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
    }

    private static function establish(array $u): void
    {
        session_regenerate_id(true);
        $_SESSION = ['uid' => (int) $u['id'], 'ver' => (int) $u['session_version'], 'seen' => time(), 'login' => time()];
        Db::q('DELETE FROM login_attempts WHERE username=?', [$u['username']]);
        Db::update('users', ['last_login_at' => now()], 'id=?', [$u['id']]);
        self::$user = self::load((int) $u['id']);
        Audit::log('login', 'user', (int) $u['id']);
    }

    public static function logout(): void
    {
        if (self::$user) Audit::log('logout', 'user', self::id());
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
        if ($userId === self::id()) { session_regenerate_id(true); $_SESSION['ver'] = (int) Db::val('SELECT session_version FROM users WHERE id=?', [$userId]); }
    }

    public static function randomPassword(): string
    {
        $a = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $s = '';
        for ($i = 0; $i < 16; $i++) $s .= ($i && $i % 4 === 0 ? '-' : '') . $a[random_int(0, strlen($a) - 1)];
        return $s;
    }
}
