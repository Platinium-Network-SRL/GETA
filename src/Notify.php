<?php
declare(strict_types=1);

final class Notify
{
    public static function user(int $userId, array $d, string $what, ?string $dedupe = null): void
    {
        if ($userId === Auth::id() && $dedupe === null) return;
        // obiectul documentelor confidențiale nu ajunge în notificări / e-mail
        $subject = $d['confidentiality'] === 'confidential' ? 'document confidențial' : mb_strimwidth($d['subject'], 0, 200, '…');
        Db::q('INSERT IGNORE INTO notifications (user_id, document_id, message, dedupe, created_at) VALUES (?,?,?,?,?)',
            [$userId, $d['id'], "$what: nr. " . doc_no($d) . " – $subject", $dedupe, now()]);
    }

    public static function dueReminders(): void
    {
        $days = max(0, (int) setting('due_warning_days', '3'));
        $rows = Db::all(Docs::SELECT . " WHERE d.assigned_user_id IS NOT NULL AND au.active=1 AND d.status IN ('repartizat','in_lucru','inregistrat') AND d.due_date<=?", [date('Y-m-d', strtotime("+$days days"))]);
        foreach ($rows as $d) {
            $late = $d['due_date'] < date('Y-m-d');
            self::user((int) $d['assigned_user_id'], $d, $late ? 'Termen depășit (' . d($d['due_date']) . ')' : 'Termen ' . d($d['due_date']), ($late ? 'late' : 'due') . "-{$d['id']}-{$d['due_date']}");
        }
    }

    public static function sendMails(): int
    {
        if ((cfg('smtp')['host'] ?? '') === '') return 0;
        $n = 0;
        $rows = Db::all("SELECT n.*, u.email, u.full_name FROM notifications n JOIN users u ON u.id=n.user_id WHERE n.emailed_at IS NULL AND n.created_at>? AND u.active=1 AND u.email_notify=1 AND u.email<>'' ORDER BY n.user_id, n.id LIMIT 300", [date('Y-m-d H:i:s', time() - 172800)]);
        $by = [];
        foreach ($rows as $r) $by[$r['user_id']][] = $r;
        foreach ($by as $list) {
            $body = "Bună, {$list[0]['full_name']},\n\n";
            foreach ($list as $r) $body .= "- {$r['message']}\n  " . full_url($r['contract_id'] ? "/contracte/{$r['contract_id']}" : "/documente/{$r['document_id']}") . "\n\n";
            $body .= setting('company_name') . ', ' . APP_NAME . '. Poți opri aceste mesaje din profilul tău.';
            try { Mailer::send($list[0]['email'], count($list) === 1 ? mb_strimwidth($list[0]['message'], 0, 120, '…') : APP_NAME . ': ' . nr(count($list), 'notificare nouă', 'notificări noi'), $body); }
            catch (RuntimeException $e) {
                error_log("E-mail către {$list[0]['email']}: " . $e->getMessage());
                // refuz definitiv (5xx): nu reîncerca; altfel rămâne în coadă, fără să îi blocheze pe ceilalți
                if (!preg_match('/^SMTP: 5\d\d/', $e->getMessage())) continue;
            }
            foreach ($list as $r) Db::update('notifications', ['emailed_at' => now()], 'id=?', [$r['id']]);
            $n++;
        }
        return $n;
    }
}
