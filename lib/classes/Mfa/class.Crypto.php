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
 * Encrypt MFA secrets at rest. Never log plaintext output from these helpers.
 *
 * @since 2.2.24
 */
final class Crypto
{
    /**
     * Derive a 32-byte key from site config / login salt material.
     */
    private static function key(): string
    {
        $config = \cms_config::get_instance();
        $parts = [];
        if (!empty($config['ssl_key_salt'])) {
            $parts[] = (string) $config['ssl_key_salt'];
        }
        if (!empty($config['db_prefix'])) {
            $parts[] = (string) $config['db_prefix'];
        }
        $parts[] = (string) \cms_siteprefs::get('CMSMS\\LoginOperations', 'cmsms-mfa');
        $material = hash('sha256', implode('|', $parts), true);
        return $material;
    }

    public static function encrypt(string $plaintext): string
    {
        $key = self::key();
        if (function_exists('sodium_crypto_secretbox')) {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $cipher = sodium_crypto_secretbox($plaintext, $nonce, $key);
            return 'n1:' . base64_encode($nonce . $cipher);
        }

        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plaintext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new \RuntimeException('MFA encrypt failed');
        }
        $mac = hash_hmac('sha256', $iv . $cipher, $key, true);
        return 'o1:' . base64_encode($iv . $mac . $cipher);
    }

    public static function decrypt(string $payload): string
    {
        if ($payload === '') {
            throw new \InvalidArgumentException('Empty MFA payload');
        }

        $key = self::key();
        if (strpos($payload, 'n1:') === 0) {
            $raw = base64_decode(substr($payload, 3), true);
            if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + 16) {
                throw new \RuntimeException('MFA decrypt failed');
            }
            $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $cipher = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $plain = sodium_crypto_secretbox_open($cipher, $nonce, $key);
            if ($plain === false) {
                throw new \RuntimeException('MFA decrypt failed');
            }
            return $plain;
        }

        if (strpos($payload, 'o1:') === 0) {
            $raw = base64_decode(substr($payload, 3), true);
            if ($raw === false || strlen($raw) < 16 + 32 + 1) {
                throw new \RuntimeException('MFA decrypt failed');
            }
            $iv = substr($raw, 0, 16);
            $mac = substr($raw, 16, 32);
            $cipher = substr($raw, 48);
            $calc = hash_hmac('sha256', $iv . $cipher, $key, true);
            if (!hash_equals($mac, $calc)) {
                throw new \RuntimeException('MFA decrypt failed');
            }
            $plain = openssl_decrypt($cipher, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
            if ($plain === false) {
                throw new \RuntimeException('MFA decrypt failed');
            }
            return $plain;
        }

        throw new \RuntimeException('Unknown MFA payload format');
    }
}
