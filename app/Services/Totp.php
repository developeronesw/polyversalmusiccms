<?php
namespace App\Services;

/** Standard RFC 4226/6238 SHA-1, six digits, 30 seconds. */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    public static function secret(): string
    {
        $bits = '';
        foreach (str_split(random_bytes(20)) as $byte) $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        $out = '';
        foreach (str_split($bits, 5) as $chunk) $out .= self::ALPHABET[bindec($chunk)];
        return $out;
    }
    public static function code(string $secret, int $step): string
    {
        if (!preg_match('/^[A-Z2-7]{32}$/D', $secret) || $step < 0) throw new \InvalidArgumentException('Invalid TOTP input');
        $bits = '';
        foreach (str_split($secret) as $char) $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        $key = '';
        foreach (str_split($bits, 8) as $chunk) $key .= chr(bindec($chunk));
        $hash = hash_hmac('sha1', pack('N2', intdiv($step, 4294967296), $step % 4294967296), $key, true);
        $offset = ord($hash[19]) & 15;
        $number = (unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff) % 1000000;
        return str_pad((string)$number, 6, '0', STR_PAD_LEFT);
    }
    public static function match(string $secret, string $code, ?int $last = null): ?int
    {
        if (!preg_match('/^[0-9]{6}$/D', $code)) return null;
        $now = intdiv(time(), 30);
        foreach ([$now, $now-1, $now+1] as $step)
            if (($last===null || $step>$last) && hash_equals(self::code($secret,$step),$code)) return $step;
        return null;
    }
}
