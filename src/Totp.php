<?php
declare(strict_types=1);

/** RFC 6238: SHA-1, 6 cifre, 30 s. */
final class Totp
{
    private const A = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function secret(): string { $s = ''; for ($i = 0; $i < 32; $i++) $s .= self::A[random_int(0, 31)]; return $s; }

    public static function code(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $c) $bits .= str_pad(decbin((int) strpos(self::A, $c)), 5, '0', STR_PAD_LEFT);
        $key = '';
        foreach (str_split($bits, 8) as $b) if (strlen($b) === 8) $key .= chr(bindec($b));
        $h = hash_hmac('sha1', pack('J', $step), $key, true);
        $o = ord($h[19]) & 15;
        return str_pad((string) ((unpack('N', substr($h, $o, 4))[1] & 0x7fffffff) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Întoarce pasul de timp folosit (pentru blocarea reutilizării) sau null. */
    public static function verify(string $secret, string $code, int $lastStep = 0): ?int
    {
        $code = preg_replace('/\s+/', '', $code);
        $t = intdiv(time(), 30);
        for ($s = $t - 1; $s <= $t + 1; $s++) if ($s > $lastStep && hash_equals(self::code($secret, $s), $code)) return $s;
        return null;
    }

    public static function uri(string $secret, string $user): string
    {
        $iss = 'Registratura ' . setting('company_name');
        return 'otpauth://totp/' . rawurlencode("$iss:$user") . '?secret=' . $secret . '&issuer=' . rawurlencode($iss);
    }
}
