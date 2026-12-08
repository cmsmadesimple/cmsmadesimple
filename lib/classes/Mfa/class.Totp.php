<?php
#CMS - CMS Made Simple
#(c) 2026 by the CMS Made Simple Development Team / contributors
#Visit our homepage at: https://www.cmsmadesimple.org
#
#This program is free software; you can redistribute it and/or modify
#it under the terms of the GNU General Public License as published by
#the Free Software Foundation; either version 2 of the License, or
#(at your option) any later version.

namespace CMSMS\Mfa;

/**
 * RFC 6238 TOTP (SHA-1, 6 digits, 30s step) with small clock skew window.
 *
 * @since 2.2.24
 */
final class Totp
{
    const PERIOD = 30;
    const DIGITS = 6;
    const WINDOW = 1;

    public static function generate_secret(int $bytes = 20): string
    {
        return self::base32_encode(random_bytes($bytes));
    }

    public static function provisioning_uri(string $secret, string $account, string $issuer = 'CMS Made Simple'): string
    {
        $label = rawurlencode($issuer . ':' . $account);
        $query = http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
        return 'otpauth://totp/' . $label . '?' . $query;
    }

    public static function code(string $secret, ?int $time = null): string
    {
        $time = $time ?? time();
        $counter = intdiv($time, self::PERIOD);
        return self::hotp($secret, $counter);
    }

    public static function verify(string $secret, string $code, ?int $time = null): bool
    {
        $code = preg_replace('/\s+/', '', $code);
        if ($code === null || !preg_match('/^\d{' . self::DIGITS . '}$/', $code)) {
            return false;
        }
        $time = $time ?? time();
        for ($i = -self::WINDOW; $i <= self::WINDOW; $i++) {
            $candidate = self::hotp($secret, intdiv($time, self::PERIOD) + $i);
            if (hash_equals($candidate, $code)) {
                return true;
            }
        }
        return false;
    }

    private static function hotp(string $secret, int $counter): string
    {
        $key = self::base32_decode($secret);
        $bin_counter = pack('N*', 0, $counter);
        $hash = hash_hmac('sha1', $bin_counter, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $value = (
            ((ord($hash[$offset]) & 0x7f) << 24) |
            ((ord($hash[$offset + 1]) & 0xff) << 16) |
            ((ord($hash[$offset + 2]) & 0xff) << 8) |
            (ord($hash[$offset + 3]) & 0xff)
        );
        $mod = 10 ** self::DIGITS;
        return str_pad((string) ($value % $mod), self::DIGITS, '0', STR_PAD_LEFT);
    }

    public static function base32_encode(string $data): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $binary = '';
        foreach (str_split($data) as $char) {
            $binary .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $five = str_split($binary, 5);
        $out = '';
        foreach ($five as $chunk) {
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $out .= $alphabet[bindec($chunk)];
        }
        return $out;
    }

    public static function base32_decode(string $b32): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $b32 = strtoupper(preg_replace('/[^A-Z2-7]/', '', $b32));
        $binary = '';
        foreach (str_split($b32) as $char) {
            $pos = strpos($alphabet, $char);
            if ($pos === false) {
                continue;
            }
            $binary .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $bytes = str_split($binary, 8);
        $out = '';
        foreach ($bytes as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }
}
