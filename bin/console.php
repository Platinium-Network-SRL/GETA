#!/usr/bin/env php
<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../src/bootstrap.php';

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
        case 'test-mail':
            Mailer::send($argv[2] ?? '', 'Test registratură', "Mesaj de test trimis la " . now() . ".\nDiacritice: ăâîșț."); echo "Trimis.\n";
            break;
        default:
            echo "Comenzi: worker | create-admin | reset-password | auth-local | verify-audit | verify-files | reindex | test-mail\n"; exit($cmd === '' ? 0 : 1);
    }
} catch (Throwable $e) { fwrite(STDERR, 'Eroare: ' . $e->getMessage() . "\n"); exit(1); }
