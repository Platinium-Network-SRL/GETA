<?php
declare(strict_types=1);

/**
 * Autentificare prin Active Directory (LDAP), fără cont de serviciu: parola se verifică printr-un bind
 * cu contul utilizatorului (utilizator@domeniu), apoi, cu aceeași conexiune, se citesc datele și grupurile lui.
 * Conturile de domeniu au în password_hash marcajul „ldap:<objectGUID>”: nu pot intra cu parolă locală.
 * Toate datele domeniului (servere, domeniu, certificat, grupuri) sunt setări, completate din Setări.
 */
final class Ldap
{
    public const MODES = ['local' => 'Doar conturi locale', 'mixt' => 'Conturi locale și de domeniu', 'domeniu' => 'Doar conturi de domeniu'];

    public static function mode(): string
    {
        $m = setting('auth_mode', 'local');
        return isset(self::MODES[$m]) && ($m === 'local' || self::configured()) ? $m : 'local';
    }
    public static function configured(): bool { return function_exists('ldap_connect') && trim(setting('ldap_host')) !== '' && trim(setting('ldap_domain')) !== ''; }
    public static function isDomainUser(array $u): bool { return str_starts_with((string) $u['password_hash'], 'ldap:'); }
    /** Contul poate intra în modul curent? */
    public static function allowed(array $u): bool
    {
        return match (self::mode()) { 'local' => !self::isDomainUser($u), 'domeniu' => self::isDomainUser($u), default => true };
    }

    /** DOMENIU\utilizator sau utilizator@domeniu → utilizator */
    public static function normalize(string $u): string
    {
        $u = trim($u);
        if (str_contains($u, '\\')) $u = substr((string) strrchr($u, '\\'), 1);
        if (($p = strpos($u, '@')) !== false) $u = substr($u, 0, $p);
        return mb_strtolower($u);
    }

    public static function baseDn(): string
    {
        $b = trim(setting('ldap_base_dn'));
        return $b !== '' ? $b : implode(',', array_map(fn($p) => 'DC=' . $p, explode('.', trim(setting('ldap_domain')))));
    }

    /**
     * Verifică utilizatorul și parola în AD.
     * @return array{guid:string,username:string,name:string,email:string,dn:string,groups:list<string>}|null null = utilizator sau parolă greșită
     * @throws RuntimeException serverul nu răspunde sau configurarea e greșită
     */
    public static function authenticate(string $user, string $password): ?array
    {
        $user = self::normalize($user);
        // parola goală ar însemna bind anonim, acceptat de AD: se respinge înainte de conectare
        if ($password === '' || $user === '' || preg_match('/["\/\\\\\[\]:;|=,+*?<>]/', $user)) return null;
        if (!function_exists('ldap_connect')) throw new RuntimeException('Extensia PHP ldap nu este instalată pe server.');
        $c = self::bind("$user@" . trim(setting('ldap_domain')), $password);
        if (!$c) return null;
        try {
            $r = @ldap_search($c, self::baseDn(), '(&(objectCategory=person)(objectClass=user)(sAMAccountName=' . ldap_escape($user, '', LDAP_ESCAPE_FILTER) . '))',
                ['objectGUID', 'sAMAccountName', 'displayName', 'givenName', 'sn', 'mail', 'memberOf', 'distinguishedName'], 0, 2);
            $e = $r ? ldap_get_entries($c, $r) : ['count' => 0];
            if (($e['count'] ?? 0) !== 1) throw new RuntimeException('Contul nu a fost găsit în ' . self::baseDn() . ' (verifică „Baza de căutare”).');
            $a = $e[0];
            $v = fn(string $k) => (string) ($a[strtolower($k)][0] ?? '');
            $dn = $v('distinguishedName') ?: (string) $a['dn'];
            $groups = [];
            foreach ($a['memberof'] ?? [] as $k => $g) if (is_int($k)) $groups[] = (string) $g;
            // grupurile imbricate (regulă specifică AD); dacă serverul nu o suportă rămân cele directe
            $n = @ldap_search($c, self::baseDn(), '(&(objectClass=group)(member:1.2.840.113556.1.4.1941:=' . ldap_escape($dn, '', LDAP_ESCAPE_FILTER) . '))', ['distinguishedName'], 0, 1000);
            if ($n) foreach (ldap_get_entries($c, $n) as $i => $g) if (is_int($i) && isset($g['dn'])) $groups[] = (string) $g['dn'];
            $ids = [];
            foreach (array_unique($groups) as $g) { $ids[] = mb_strtolower($g); if (preg_match('/^CN=((?:\\\\.|[^,])+)/i', $g, $m)) $ids[] = mb_strtolower(stripslashes($m[1])); }
            return [
                'guid' => bin2hex($v('objectGUID')),
                'username' => mb_strtolower($v('sAMAccountName') ?: $user),
                'name' => $v('displayName') ?: (trim($v('givenName') . ' ' . $v('sn')) ?: $user),
                'email' => filter_var($v('mail'), FILTER_VALIDATE_EMAIL) ? $v('mail') : '',
                'dn' => $dn,
                'groups' => array_values(array_unique($ids)),
            ];
        } finally { @ldap_unbind($c); }
    }

    /** Bind pe primul controller care răspunde; null = date de autentificare greșite. */
    private static function bind(string $upn, string $password): mixed
    {
        self::tlsOptions();
        $last = 'niciun server configurat';
        $starttls = setting('ldap_security', 'ldaps') === 'starttls';
        foreach (preg_split('/[\s,;]+/', trim(setting('ldap_host'))) ?: [] as $host) {
            if ($host === '') continue;
            $c = @ldap_connect(($starttls ? 'ldap://' : 'ldaps://') . $host . ':' . ($starttls ? 389 : 636));
            if (!$c) { $last = "$host: adresă invalidă"; continue; }
            ldap_set_option($c, LDAP_OPT_PROTOCOL_VERSION, 3);
            ldap_set_option($c, LDAP_OPT_REFERRALS, 0);
            ldap_set_option($c, LDAP_OPT_NETWORK_TIMEOUT, 5);
            ldap_set_option($c, LDAP_OPT_TIMELIMIT, 10);
            if ($starttls && !@ldap_start_tls($c)) { $last = "$host: StartTLS a eșuat (" . ldap_error($c) . ')'; continue; }
            if (@ldap_bind($c, $upn, $password)) return $c;
            $no = ldap_errno($c);
            if ($no === 49) { @ldap_unbind($c); return null; } // date greșite, cont blocat sau dezactivat
            $last = "$host: " . ldap_error($c) . ($no === -1 ? ' (serverul nu răspunde, numele nu corespunde certificatului sau certificatul nu este de încredere)' : '');
        }
        throw new RuntimeException("Nu mă pot conecta la domain controller. $last");
    }

    /** Opțiunile TLS se dau global, înainte de conectare: se aplică noilor conexiuni. Certificatul se verifică mereu. */
    private static function tlsOptions(): void
    {
        $ca = trim(setting('ldap_ca'));
        if ($ca !== '') {
            // fișierul poartă amprenta conținutului: se scrie o singură dată, atomic, indiferent de utilizatorul procesului
            $f = cfg('storage') . '/ldap-ca-' . substr(hash('sha256', $ca), 0, 16) . '.pem';
            if (!is_file($f)) {
                $tmp = $f . '.' . bin2hex(random_bytes(4));
                if (@file_put_contents($tmp, $ca . "\n") === false) throw new RuntimeException('Certificatul CA nu poate fi scris în directorul storage.');
                @chmod($tmp, 0644); // certificat public, nu secret
                rename($tmp, $f);
                foreach (glob(cfg('storage') . '/ldap-ca-*.pem') ?: [] as $old) if ($old !== $f) @unlink($old);
            }
            ldap_set_option(null, LDAP_OPT_X_TLS_CACERTFILE, $f);
        } elseif (is_file('/etc/ssl/certs/ca-certificates.crt')) {
            // procesele PHP-FPM sunt refolosite: o setare anterioară nu trebuie să rămână activă
            ldap_set_option(null, LDAP_OPT_X_TLS_CACERTFILE, '/etc/ssl/certs/ca-certificates.crt');
        }
        ldap_set_option(null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_DEMAND);
        ldap_set_option(null, LDAP_OPT_X_TLS_PROTOCOL_MIN, LDAP_OPT_X_TLS_PROTOCOL_TLS1_2);
    }

    /** Regulile grup AD → rol [+ departament], în ordinea priorității. */
    public static function map(): array
    {
        $m = json_decode(setting('ldap_map', '[]'), true);
        return is_array($m) ? array_values(array_filter($m, fn($r) => is_array($r) && ($r['group'] ?? '') !== '' && !empty($r['role_id']))) : [];
    }

    /** Prima regulă care se potrivește cu grupurile utilizatorului. */
    public static function match(array $groups): ?array
    {
        foreach (self::map() as $r) if (in_array(mb_strtolower(trim($r['group'])), $groups, true)) return $r;
        return null;
    }

    /**
     * Creează sau actualizează contul local al utilizatorului de domeniu, după grupurile lui.
     * Un cont local cu același nume devine cont de domeniu (își păstrează istoricul).
     */
    public static function provision(array $info, ?array $u): array
    {
        $rule = self::match($info['groups']) ?? throw new UserError('Contul tău de domeniu nu face parte dintr-un grup cu acces la Registratură. Cere administratorului să te adauge.');
        $roleId = (int) $rule['role_id'];
        if (!Db::val('SELECT 1 FROM roles WHERE id=?', [$roleId])) throw new UserError('Rolul asociat grupului tău nu mai există. Anunță administratorul.');
        $dep = !empty($rule['department_id']) && Db::val('SELECT 1 FROM departments WHERE id=? AND active=1', [(int) $rule['department_id']]) ? (int) $rule['department_id'] : null;
        $hash = 'ldap:' . $info['guid'];
        $row = ['full_name' => mb_substr($info['name'], 0, 120), 'role_id' => $roleId, 'department_id' => $dep, 'password_hash' => $hash, 'must_change_password' => 0];
        if ($info['email'] !== '') $row['email'] = mb_substr($info['email'], 0, 190);
        if (!$u) {
            $id = Db::insert('users', $row + ['username' => $info['username'], 'email' => $row['email'] ?? '', 'created_at' => now()]);
            Audit::log('utilizator.creat', 'user', $id, ['nume' => $row['full_name'], 'rol' => Db::val('SELECT name FROM roles WHERE id=?', [$roleId]), 'sursa' => 'domeniu']);
        } else {
            // același nume, alt cont AD (ex. recreat): nu preia automat istoricul celuilalt
            if (self::isDomainUser($u) && $u['password_hash'] !== $hash) throw new UserError('Numele de utilizator aparține altui cont de domeniu în Registratură. Anunță administratorul.');
            if (!$u['active']) throw new UserError('Contul este dezactivat în Registratură. Anunță administratorul.');
            $id = (int) $u['id'];
            $diff = [];
            foreach (['full_name' => 'nume', 'email' => 'e-mail', 'role_id' => 'rol', 'department_id' => 'departament'] as $k => $label) {
                if (array_key_exists($k, $row) && (string) $u[$k] !== (string) $row[$k]) $diff[$label] = [(string) $u[$k], (string) $row[$k]];
            }
            if (!self::isDomainUser($u)) $diff['tip cont'] = ['local', 'domeniu'];
            Db::update('users', $row, 'id=?', [$id]);
            if ((int) $u['role_id'] !== $roleId) Auth::bumpSession($id);
            if ($diff) Audit::log('utilizator.modificat', 'user', $id, $diff + ['sursa' => 'domeniu']);
        }
        return Db::one('SELECT * FROM users WHERE id=?', [$id]);
    }
}
