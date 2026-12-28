<?php
declare(strict_types=1);

/** Jurnal append-only: fiecare rând e semnat HMAC și legat de hash-ul celui anterior.
 *  IP-ul intră în semnătură prin amprenta lui (ip_mac), ca să poată fi șters la expirarea termenului fără a rupe lanțul. */
final class Audit
{
    public static function log(string $action, string $entity = '', ?int $id = null, array $details = [], ?array $user = null): void
    {
        $user ??= Auth::user();
        Db::tx(function () use ($action, $entity, $id, $details, $user) {
            $head = Db::one('SELECT last_id, last_hash FROM audit_head WHERE id=1 FOR UPDATE');
            $row = [
                'at' => now(), 'user_id' => $user['id'] ?? null,
                'username' => mb_substr($user['username'] ?? (PHP_SAPI === 'cli' ? 'sistem' : ''), 0, 60),
                'ip' => $ip = client_ip(), 'ip_mac' => self::ipMac($ip), 'action' => $action, 'entity' => $entity, 'entity_id' => $id,
                'details' => $details ? mb_strcut(json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), 0, 60000) : '',
                'prev_hash' => $head['last_hash'],
            ];
            $row['hash'] = self::hash($row);
            $newId = Db::insert('audit_log', $row);
            Db::q('UPDATE audit_head SET last_id=?, last_hash=? WHERE id=1', [$newId, $row['hash']]);
        });
    }

    private static function ipMac(string $ip): string { return $ip === '' ? '' : hash_hmac('sha256', "ip|$ip", (string) cfg('app_key')); }

    private static function hash(array $r): string
    {
        // rândurile vechi, de dinainte de ip_mac, au IP-ul direct în semnătură
        $ip = ($r['ip_mac'] ?? '') !== '' ? $r['ip_mac'] : $r['ip'];
        return hash_hmac('sha256', json_encode([
            $r['prev_hash'], $r['at'], $r['user_id'] === null ? null : (int) $r['user_id'], $r['username'], $ip,
            $r['action'], $r['entity'], $r['entity_id'] === null ? null : (int) $r['entity_id'], $r['details'],
        ], JSON_THROW_ON_ERROR), (string) cfg('app_key'));
    }

    /** @return array{ok:bool,count:int,message:string} */
    public static function verify(): array
    {
        $prev = str_repeat('0', 64); $n = 0; $last = 0;
        // capătul se citește înaintea parcurgerii, ca înregistrările noi să nu dea alarme false
        $head = Db::one('SELECT last_id, last_hash FROM audit_head WHERE id=1');
        while (true) {
            $rows = Db::all('SELECT * FROM audit_log WHERE id>? AND id<=? ORDER BY id LIMIT 2000', [$last, $head['last_id']]);
            if (!$rows) break;
            foreach ($rows as $r) {
                $ipBad = $r['ip_mac'] !== '' && $r['ip'] !== '' && !hash_equals(self::ipMac($r['ip']), $r['ip_mac']);
                if ($ipBad || !hash_equals($prev, $r['prev_hash']) || !hash_equals(self::hash($r), $r['hash'])) {
                    return ['ok' => false, 'count' => $n, 'message' => "Lanțul este rupt la înregistrarea #{$r['id']} din {$r['at']}: rândul a fost modificat sau unul anterior a fost șters."];
                }
                $prev = $r['hash']; $last = (int) $r['id']; $n++;
            }
        }
        if (!hash_equals($head['last_hash'], $prev)) return ['ok' => false, 'count' => $n, 'message' => 'Lipsesc înregistrări de la sfârșitul jurnalului.'];
        return ['ok' => true, 'count' => $n, 'message' => 'Jurnal integru: ' . nr($n, 'înregistrare verificată', 'înregistrări verificate') . '.'];
    }

    /** Șterge IP-urile mai vechi de $months luni. Rândurile vechi (IP direct în semnătură) se resigilează întâi. */
    public static function purgeIps(int $months): int
    {
        self::reseal();
        return Db::q("UPDATE audit_log SET ip='' WHERE ip<>'' AND ip_mac<>'' AND at<?", [date('Y-m-d H:i:s', strtotime("-$months months"))])->rowCount();
    }

    /** Trece rândurile vechi la amprenta IP-ului și reface semnăturile de acolo încolo, doar dacă lanțul e intact. */
    private static function reseal(): void
    {
        $first = Db::val("SELECT MIN(id) FROM audit_log WHERE ip_mac='' AND ip<>''");
        if (!$first) return;
        $check = self::verify();
        if (!$check['ok']) { error_log('Audit: nu resigilez, ' . $check['message']); return; }
        Db::tx(function () use ($first) {
            $head = Db::one('SELECT last_id, last_hash FROM audit_head WHERE id=1 FOR UPDATE');
            $prev = (string) (Db::val('SELECT hash FROM audit_log WHERE id<? ORDER BY id DESC LIMIT 1', [$first]) ?: str_repeat('0', 64));
            $last = (int) $first - 1; $n = 0;
            while ($rows = Db::all('SELECT * FROM audit_log WHERE id>? AND id<=? ORDER BY id LIMIT 2000', [$last, $head['last_id']])) foreach ($rows as $r) {
                if ($r['ip_mac'] === '') $r['ip_mac'] = self::ipMac($r['ip']);
                $r['prev_hash'] = $prev; $r['hash'] = self::hash($r);
                Db::update('audit_log', ['ip_mac' => $r['ip_mac'], 'prev_hash' => $r['prev_hash'], 'hash' => $r['hash']], 'id=?', [$r['id']]);
                $prev = $r['hash']; $last = (int) $r['id']; $n++;
            }
            Db::q('UPDATE audit_head SET last_hash=? WHERE id=1', [$prev]);
            Audit::log('audit.resigilat', '', null, ['de la' => (int) $first, 'inregistrari' => $n, 'capat anterior' => $head['last_hash']]);
        });
    }
}
