<?php
declare(strict_types=1);

/** Date personale: ștergere definitivă, anonimizare, termene de păstrare, raport pentru cererile de acces. */
final class Gdpr
{
    public static function can(): bool { return Auth::can('gdpr.manage'); }

    public static function ipMonths(): int { return max(1, min(120, (int) setting('audit_ip_months', '12'))); }
    public static function notifMonths(): int { return max(1, min(60, (int) setting('notif_keep_months', '6'))); }
    public static function contractYears(): int { return max(1, min(100, (int) setting('contract_retention_years', '10'))); }

    /* ---------- CNP ---------- */

    public static function isCnp(string $s): bool
    {
        if (!preg_match('/^[1-9]\d{12}$/', $s)) return false;
        $sum = 0;
        foreach (str_split('279146358279') as $i => $k) $sum += (int) $s[$i] * (int) $k;
        $c = $sum % 11;
        return (string) ($c === 10 ? 1 : $c) === $s[12];
    }

    /** CNP-ul se afișează mascat: prima cifră și ultimele 4. CUI-urile rămân neschimbate. */
    public static function maskId(string $s): string { return preg_match('/^\d{13}$/', $s) ? $s[0] . str_repeat('*', 8) . substr($s, -4) : $s; }

    /* ---------- Ștergere definitivă ---------- */

    /** Șterge fișierul de pe disc și textul extras; în dosar rămâne doar mențiunea, fără numele fișierului. */
    public static function eraseFile(string $table, array $f, string $why, bool $unlink = true): string
    {
        [$entity, $owner] = $table === 'contract_files' ? ['contract', (int) $f['contract_id']] : ['document', (int) $f['document_id']];
        Db::tx(function () use ($table, $f, $why, $entity, $owner) {
            Db::q("UPDATE $table SET original_name='fișier șters definitiv', content_raw=NULL, content_text=NULL, index_status='empty',
                deleted_at=COALESCE(deleted_at,?), deleted_reason=?, purged_at=? WHERE id=?", [now(), mb_substr("Șters definitiv: $why", 0, 255), now(), $f['id']]);
            Audit::log('fisier.sters_definitiv', $entity, $owner, ['fisier' => (int) $f['id'], 'sha256' => $f['sha256'], 'motiv' => $why]);
        });
        $path = cfg('storage') . '/files/' . $f['stored_path'];
        if ($unlink) @unlink($path);
        return $path;
    }

    /* ---------- Anonimizare ---------- */

    public static function anonymizeUser(array $u): void
    {
        $id = (int) $u['id'];
        Db::tx(function () use ($u, $id) {
            Db::update('users', ['username' => "anonim-$id", 'full_name' => "Utilizator #$id", 'email' => '', 'active' => 0, 'email_notify' => 0,
                'password_hash' => Auth::hash(bin2hex(random_bytes(24))), 'totp_secret' => null, 'totp_last_step' => 0, 'anonymized_at' => now()], 'id=?', [$id]);
            foreach (['register_access', 'notifications', 'saved_searches'] as $t) Db::q("DELETE FROM $t WHERE user_id=?", [$id]);
            Db::q('DELETE FROM login_attempts WHERE username=?', [$u['username']]);
            Auth::bumpSession($id);
            Audit::log('utilizator.anonimizat', 'user', $id);
        });
    }

    /** Datele de contact se șterg; numele scris în registru și în contracte rămâne (evidență cu termen legal de păstrare). */
    public static function anonymizeCorrespondent(array $c): void
    {
        $id = (int) $c['id'];
        Db::tx(function () use ($id, $c) {
            // CNP-ul/CUI-ul copiat în textul de căutare al documentelor și contractelor dispare și de acolo
            if (($t = fold((string) $c['tax_id'])) !== '') foreach (['documents', 'contracts'] as $table) Db::q("UPDATE $table SET search_text=REPLACE(search_text, ?, ' ') WHERE correspondent_id=?", [" $t ", $id]);
            Db::update('correspondents', ['name' => "Persoană anonimizată #$id", 'tax_id' => '', 'address' => '', 'email' => '', 'phone' => '', 'notes' => '', 'active' => 0, 'anonymized_at' => now()], 'id=?', [$id]);
            Audit::log('corespondent.anonimizat', 'correspondent', $id);
        });
    }

    /* ---------- Termene ---------- */

    /** Rulată de worker o dată pe zi. */
    public static function housekeeping(): void
    {
        if (setting('retention_last_run') === date('Y-m-d')) return;
        Db::q("INSERT INTO settings (name,value) VALUES ('retention_last_run',?) ON DUPLICATE KEY UPDATE value=VALUES(value)", [date('Y-m-d')]);
        $ips = Audit::purgeIps(self::ipMonths());
        // notificările care ar fi retrimise (termene încă depășite) rămân până se închide documentul
        $n = Db::q("DELETE n FROM notifications n LEFT JOIN documents d ON d.id=n.document_id
            WHERE n.created_at<? AND (n.dedupe IS NULL OR n.contract_id IS NOT NULL OR d.status NOT IN ('inregistrat','repartizat','in_lucru'))",
            [date('Y-m-d H:i:s', strtotime('-' . self::notifMonths() . ' months'))])->rowCount();
        if ($ips || $n) Audit::log('date.curatate', '', null, ['ip sterse' => $ips, 'notificari sterse' => $n]);
    }

    /** Data până la care se păstrează un contract încheiat (încetat, reziliat sau expirat fără prelungire). */
    public static function contractUntil(array $c): ?string
    {
        $end = $c['status'] !== 'activ' ? $c['closed_date'] : (!$c['auto_renew'] && $c['end_date'] && $c['end_date'] < date('Y-m-d') ? $c['end_date'] : null);
        return $end ? date('Y-m-d', strtotime("$end +" . self::contractYears() . ' years')) : null;
    }

    /** Condiția SQL pentru contractele cu termenul de păstrare expirat. */
    public static function contractExpiredSql(): string
    {
        $y = self::contractYears();
        return "c.purged_at IS NULL AND ((c.status<>'activ' AND c.closed_date < DATE_SUB(CURDATE(), INTERVAL $y YEAR))
            OR (c.status='activ' AND c.auto_renew=0 AND c.end_date < DATE_SUB(CURDATE(), INTERVAL $y YEAR)))";
    }

    /* ---------- Raport pentru o persoană ---------- */

    /** Tot ce conține aplicația despre o persoană: după nume, CNP/CUI, e-mail sau telefon. */
    public static function find(string $q): array
    {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $folded = '%' . addcslashes(fold($q), '%_\\') . '%';
        $corr = Db::all('SELECT * FROM correspondents WHERE name LIKE ? OR tax_id=? OR email LIKE ? OR (phone<>"" AND REPLACE(REPLACE(phone," ",""),".","") LIKE ?) ORDER BY name LIMIT 200',
            [$like, $q, $like, '%' . addcslashes(preg_replace('/[\s.]/', '', $q), '%_\\') . '%']);
        $ids = array_map('intval', array_column($corr, 'id')) ?: [0];
        $in = implode(',', $ids);
        $docs = Db::all(Docs::SELECT . " WHERE d.correspondent_id IN ($in) OR d.correspondent_name LIKE ? OR d.search_text LIKE ?
            OR EXISTS (SELECT 1 FROM attachments a WHERE a.document_id=d.id AND a.deleted_at IS NULL AND a.content_text LIKE ?) ORDER BY d.reg_date DESC LIMIT 1000", [$like, $folded, $folded]);
        $contracts = Db::all(Contracts::SELECT . " WHERE c.correspondent_id IN ($in) OR c.partner_name LIKE ? OR c.search_text LIKE ?
            OR EXISTS (SELECT 1 FROM contract_files f WHERE f.contract_id=c.id AND f.deleted_at IS NULL AND f.content_text LIKE ?) ORDER BY c.id DESC LIMIT 500", [$like, $folded, $folded]);
        $users = Db::all('SELECT u.id, u.username, u.full_name, u.email, u.active, u.created_at, u.last_login_at, r.name role_name FROM users u JOIN roles r ON r.id=u.role_id
            WHERE u.full_name LIKE ? OR u.email LIKE ? OR u.username LIKE ? ORDER BY u.full_name LIMIT 50', [$like, $like, $like]);
        return compact('corr', 'docs', 'contracts', 'users');
    }
}
