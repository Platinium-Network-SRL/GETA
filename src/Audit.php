<?php
declare(strict_types=1);

/** Jurnal append-only: fiecare rând e semnat HMAC și legat de hash-ul celui anterior. */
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
                'ip' => client_ip(), 'action' => $action, 'entity' => $entity, 'entity_id' => $id,
                'details' => $details ? mb_strcut(json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), 0, 60000) : '',
                'prev_hash' => $head['last_hash'],
            ];
            $row['hash'] = self::hash($row);
            $newId = Db::insert('audit_log', $row);
            Db::q('UPDATE audit_head SET last_id=?, last_hash=? WHERE id=1', [$newId, $row['hash']]);
        });
    }

    private static function hash(array $r): string
    {
        return hash_hmac('sha256', json_encode([
            $r['prev_hash'], $r['at'], $r['user_id'] === null ? null : (int) $r['user_id'], $r['username'], $r['ip'],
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
                if (!hash_equals($prev, $r['prev_hash']) || !hash_equals(self::hash($r), $r['hash'])) {
                    return ['ok' => false, 'count' => $n, 'message' => "Lanțul este rupt la înregistrarea #{$r['id']} din {$r['at']}: rândul a fost modificat sau unul anterior a fost șters."];
                }
                $prev = $r['hash']; $last = (int) $r['id']; $n++;
            }
        }
        if (!hash_equals($head['last_hash'], $prev)) return ['ok' => false, 'count' => $n, 'message' => 'Lipsesc înregistrări de la sfârșitul jurnalului.'];
        return ['ok' => true, 'count' => $n, 'message' => 'Jurnal integru: ' . nr($n, 'înregistrare verificată', 'înregistrări verificate') . '.'];
    }
}
