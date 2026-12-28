#!/usr/bin/env php
<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../src/bootstrap.php';

/** Accesul la documente, numerotarea, jurnalul și prelungirea contractelor, într-o tranzacție anulată la final. @return list<string> */
function self_test(): array
{
    $f = []; $ok = function (bool $c, string $what) use (&$f) { if (!$c) $f[] = $what; };
    foreach ([['2027-01-31', 1, '2027-02-28'], ['2026-12-31', 6, '2027-06-30'], ['2027-02-28', 1, '2027-03-31'], ['2026-01-15', 1, '2026-02-15'], ['2028-02-29', 12, '2029-02-28'], ['2027-04-30', 1, '2027-05-31']] as [$d, $m, $want]) {
        $ok(Contracts::addMonths($d, $m) === $want, "prelungire: $d + $m luni dă " . Contracts::addMonths($d, $m) . ", nu $want");
    }
    // înaintea tranzacției: verificarea parcurge tot jurnalul și nu trebuie să țină blocat capătul lui
    $audit = Audit::verify(); $ok($audit['ok'], 'jurnal: ' . $audit['message']);
    foreach (['12.500,00' => '12500.00', '1500.50' => '1500.50', '1500.5' => '1500.50', '12.500' => '12500.00', '1.250.000' => '1250000.00', '1 500,5' => '1500.50', '750' => '750.00'] as $in => $want) {
        $ok(Contracts::parseValue((string) $in) === $want, "valoare contract: „{$in}” dă " . Contracts::parseValue((string) $in) . ", nu $want");
    }
    // 2FA: exemplul oficial din RFC 6238 (secretul „12345678901234567890”, momentul 59 s = pasul 1) și refuzul codului deja folosit
    $ok(Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1) === '287082', '2FA: codul calculat nu corespunde standardului RFC 6238');
    $s2 = Totp::secret(); $now = intdiv(time(), 30);
    $ok(Totp::verify($s2, Totp::code($s2, $now)) === $now, '2FA: codul curent este respins');
    $ok(Totp::verify($s2, Totp::code($s2, $now), $now) === null, '2FA: același cod este acceptat de două ori');
    $pdo = Db::pdo(); $pdo->beginTransaction();
    try {
        $t = 'autotest-' . bin2hex(random_bytes(3)); $n = 0;
        $dep1 = Db::insert('departments', ['name' => "$t-1"]); $dep2 = Db::insert('departments', ['name' => "$t-2"]);
        $user = function (array $perms, ?int $dep) use ($t, &$n): array {
            $role = Db::insert('roles', ['name' => "$t-" . ++$n]);
            foreach ($perms as $p) Db::insert('role_permissions', ['role_id' => $role, 'permission' => $p]);
            $id = Db::insert('users', ['username' => "$t-$n", 'full_name' => "Test $n", 'password_hash' => '!', 'role_id' => $role, 'department_id' => $dep, 'active' => 0, 'created_at' => now()]);
            return Db::one('SELECT * FROM users WHERE id=?', [$id]) + ['perms' => $perms];
        };
        $clerk = $user(['doc.create_in'], $dep1); $chief = $user(['doc.view_dept'], $dep1); $other = $user(['doc.view_dept'], $dep2);
        $reg = Db::insert('registers', ['name' => $t]);
        $row = fn(string $conf) => ['handled_date' => date('Y-m-d'), 'doc_type_id' => null, 'correspondent_id' => null, 'correspondent_name' => $t, 'ext_number' => '', 'ext_date' => null,
            'subject' => $t, 'description' => '', 'keywords' => '', 'channel' => '', 'tracking_no' => '', 'pages' => null, 'annexes' => null, 'confidentiality' => $conf, 'due_date' => null, 'dossier' => '', 'location' => ''];
        Auth::actAs($clerk);
        $a = Docs::create('IN', $reg, $row('normal')); $b = Docs::create('IN', $reg, $row('confidential'));
        Db::q('UPDATE documents SET department_id=? WHERE id IN (?,?)', [$dep1, $a, $b]);
        $num = Db::pairs('SELECT id, number FROM documents WHERE id IN (?,?)', [$a, $b]);
        $ok($num[$a] === 1 && $num[$b] === 2, 'numerotare: registrul nou trebuia să dea 1 și 2, a dat ' . implode(' și ', $num));
        // anonimizarea scoate CNP-ul și din textul de căutare al documentelor
        $pers = Db::insert('correspondents', ['name' => $t, 'kind' => 'persoana', 'tax_id' => '1800101000004']);
        $pd = Docs::create('IN', $reg, ['correspondent_id' => $pers] + $row('normal'));
        $has = fn() => str_contains((string) Db::val('SELECT search_text FROM documents WHERE id=?', [$pd]), ' 1800101000004 ');
        $ok($has(), 'căutare: CNP-ul corespondentului lipsește din textul de căutare');
        Gdpr::anonymizeCorrespondent(Db::one('SELECT * FROM correspondents WHERE id=?', [$pers]));
        $ok(!$has(), 'anonimizare: CNP-ul rămâne în textul de căutare al documentelor');
        // prelungirea pornește de la data inițială (30.03), nu de la data salvată deja alunecată (31.03)
        $cid = Db::insert('contracts', ['partner_name' => $t, 'subject' => $t, 'end_date' => '2000-03-31', 'end_date_initial' => '2000-03-30', 'auto_renew' => 1, 'renew_months' => 12,
            'guarantees' => '', 'notes' => '', 'custom' => '[]', 'search_text' => '', 'created_by' => $clerk['id'], 'created_at' => now(), 'updated_at' => now()]);
        Contracts::reminders();
        $end = (string) Db::val('SELECT end_date FROM contracts WHERE id=?', [$cid]);
        $ok(substr($end, 5) === '03-30' && $end >= date('Y-m-d'), "prelungire automată: a dat $end, trebuia 30 martie dintr-un an viitor");
        $ok(Docs::find($b, $clerk) !== null, 'acces: cel care înregistrează nu își vede documentul');
        $ok(Docs::find($a, $chief) !== null, 'acces: șeful nu vede documentul obișnuit din departamentul lui');
        $ok(Docs::find($b, $chief) === null, 'acces: șeful vede un document confidențial fără dreptul de confidențial');
        $ok(Docs::find($a, $other) === null, 'acces: se vede documentul altui departament');
        Db::update('registers', ['restricted' => 1], 'id=?', [$reg]);
        $ok(Docs::find($a, $chief) === null, 'acces: se vede documentul dintr-un registru restricționat');
    } catch (Throwable $e) { $f[] = 'eroare: ' . $e->getMessage(); }
    finally { $pdo->rollBack(); Auth::actAs(null); }
    return $f;
}

$cmd = $argv[1] ?? '';
try {
    switch ($cmd) {
        case 'worker': // rulat de cron în fiecare minut
            $lock = fopen(cfg('storage') . '/worker.lock', 'c');
            if (!flock($lock, LOCK_EX | LOCK_NB)) exit(0);
            $beat = fn() => Db::q("INSERT INTO settings (name,value) VALUES ('worker_last_run',?) ON DUPLICATE KEY UPDATE value=VALUES(value)", [now()]);
            $beat(); $end = time() + 240;
            while (time() < $end && Text::indexPending(5)) $beat();
            Notify::dueReminders();
            Contracts::reminders();
            Gdpr::housekeeping();
            try { Notify::sendMails(); } catch (Throwable $e) { error_log('E-mail: ' . $e->getMessage()); }
            Db::q('DELETE FROM login_attempts WHERE at<?', [date('Y-m-d H:i:s', time() - 86400)]);
            break;
        case 'create-admin': // create-admin <utilizator> <nume complet> [email]
            if (empty($argv[3])) throw new RuntimeException('Utilizare: console.php create-admin <utilizator> "<nume complet>" [email]');
            if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,59}$/', $argv[2])) throw new RuntimeException('Nume de utilizator invalid.');
            $pw = Auth::randomPassword();
            $id = Db::insert('users', ['username' => $argv[2], 'full_name' => $argv[3], 'email' => $argv[4] ?? '', 'password_hash' => Auth::hash($pw), 'role_id' => 1, 'must_change_password' => 1, 'created_at' => now()]);
            Audit::log('utilizator.creat', 'user', $id, ['nume' => $argv[3], 'rol' => 'Administrator', 'sursa' => 'consolă']);
            echo "Utilizator: {$argv[2]}\nParolă temporară: $pw\n";
            break;
        case 'reset-password': // recuperare acces: resetează parola și 2FA
            $u = Db::one('SELECT id FROM users WHERE username=?', [$argv[2] ?? '']) ?? throw new RuntimeException('Utilizatorul nu există.');
            $pw = Auth::randomPassword();
            Db::q('UPDATE users SET password_hash=?, must_change_password=1, totp_secret=NULL, active=1, session_version=session_version+1 WHERE id=?', [Auth::hash($pw), $u['id']]);
            Db::q('DELETE FROM login_attempts WHERE username=?', [$argv[2]]);
            Audit::log('parola.resetata', 'user', (int) $u['id'], ['utilizator' => $argv[2], 'sursa' => 'consolă']);
            echo "Parolă temporară: $pw\n";
            break;
        case 'auth-local': // recuperare acces: revine la conturile locale (ex. domain controller indisponibil)
            Db::q("INSERT INTO settings (name,value) VALUES ('auth_mode','local') ON DUPLICATE KEY UPDATE value='local'");
            Audit::log('setari.modificate', '', null, ['auth_mode' => ['', 'local'], 'sursa' => 'consolă']);
            echo "Autentificarea se face din nou cu conturile locale. Pentru acces: console.php reset-password <utilizator>\n";
            break;
        case 'verify-audit':
            $r = Audit::verify(); echo $r['message'] . "\n"; exit($r['ok'] ? 0 : 2);
        case 'verify-files': // recalculează SHA-256 pentru fiecare fișier
            $bad = 0; $n = 0; $last = 0;
            while ($rows = Db::all('SELECT a.id, a.document_id, a.stored_path, a.sha256 FROM attachments a JOIN documents d ON d.id=a.document_id WHERE a.id>? AND d.purged_at IS NULL AND a.purged_at IS NULL ORDER BY a.id LIMIT 500', [$last])) foreach ($rows as $a) {
                $last = $a['id']; $n++; $p = cfg('storage') . '/files/' . $a['stored_path'];
                $st = !is_file($p) ? 'LIPSĂ' : (hash_file('sha256', $p) === $a['sha256'] ? '' : 'MODIFICAT');
                if ($st) { $bad++; echo "$st: fișier #{$a['id']}, document #{$a['document_id']} ({$a['stored_path']})\n"; }
            }
            echo "Verificate: $n. Probleme: $bad.\n"; exit($bad ? 2 : 0);
        case 'reindex': // reface textul de căutare al atașamentelor
            echo Db::q("UPDATE attachments SET index_status='pending' WHERE deleted_at IS NULL")->rowCount() + Db::q("UPDATE contract_files SET index_status='pending' WHERE deleted_at IS NULL")->rowCount() . " fișiere puse la indexat; worker-ul le procesează.\n";
            break;
        case 'self-test': // verifică regulile critice pe date temporare; totul se anulează la final
            $fails = self_test(); echo $fails ? "EȘUAT:\n- " . implode("\n- ", $fails) . "\n" : "Autoverificare reușită.\n"; exit($fails ? 2 : 0);
        case 'test-mail':
            Mailer::send($argv[2] ?? '', 'Test ' . APP_NAME, "Mesaj de test trimis la " . now() . ".\nDiacritice: ăâîșț."); echo "Trimis.\n";
            break;
        default:
            echo "Comenzi: worker | create-admin | reset-password | auth-local | verify-audit | verify-files | reindex | self-test | test-mail\n"; exit($cmd === '' ? 0 : 1);
    }
} catch (Throwable $e) { fwrite(STDERR, 'Eroare: ' . $e->getMessage() . "\n"); exit(1); }
