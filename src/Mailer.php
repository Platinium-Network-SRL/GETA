<?php
declare(strict_types=1);

/** Client SMTP minimal: STARTTLS / TLS implicit cu verificarea certificatului, AUTH LOGIN. */
final class Mailer
{
    public static function send(string $to, string $subject, string $body): void
    {
        $c = cfg('smtp');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new RuntimeException("Adresă invalidă: $to");
        $s = stream_socket_client(($c['security'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['port'], $no, $err, 15,
            STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => ['peer_name' => $c['host']]]));
        if (!$s) throw new RuntimeException("SMTP: $err");
        stream_set_timeout($s, 20);
        $cmd = function (?string $line, int $expect) use ($s): string {
            if ($line !== null) fwrite($s, "$line\r\n");
            $all = '';
            do { $l = fgets($s, 2048); if ($l === false) throw new RuntimeException('SMTP: conexiune întreruptă'); $all .= $l; } while (($l[3] ?? ' ') === '-');
            if ((int) $l !== $expect) throw new RuntimeException('SMTP: ' . trim($l));
            return $all;
        };
        $me = parse_url((string) cfg('base_url'), PHP_URL_HOST) ?: 'localhost';
        $cmd(null, 220); $cmd("EHLO $me", 250);
        if ($c['security'] === 'starttls') {
            $cmd('STARTTLS', 220);
            if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new RuntimeException('SMTP: negocierea TLS a eșuat');
            $cmd("EHLO $me", 250);
        }
        if ($c['user'] !== '') { $cmd('AUTH LOGIN', 334); $cmd(base64_encode($c['user']), 334); $cmd(base64_encode($c['pass']), 235); }
        $cmd("MAIL FROM:<{$c['from']}>", 250); $cmd("RCPT TO:<$to>", 250); $cmd('DATA', 354);
        $h = fn(string $x) => mb_encode_mimeheader(str_replace(["\r", "\n"], ' ', $x), 'UTF-8', 'B', "\r\n");
        $msg = 'Date: ' . date('r') . "\r\nMessage-ID: <" . bin2hex(random_bytes(12)) . "@$me>\r\nFrom: " . $h($c['from_name']) . " <{$c['from']}>\r\nTo: <$to>\r\nSubject: " . $h($subject)
            . "\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\nAuto-Submitted: auto-generated\r\n\r\n" . chunk_split(base64_encode($body));
        fwrite($s, $msg); $cmd('.', 250);
        fwrite($s, "QUIT\r\n"); fclose($s);
    }
}
