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
 * Minimal WebAuthn helper with Windows Hello / platform passkey defaults.
 * Prefer platform authenticators and internal transports; do not emit USB-only hints.
 *
 * @since 2.2.24
 */
final class WebAuthn
{
    public static function rp_id(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $host = preg_replace('/:\d+$/', '', $host);
        $host = strtolower((string) $host);
        if ($host === '' || $host === 'localhost' || $host === '127.0.0.1') {
            $configured = self::configured_host();
            if ($configured !== '') {
                return $configured;
            }
        }
        return $host !== '' ? $host : 'localhost';
    }

    public static function origin(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host === '' || strtolower($host) === 'localhost' || strtolower($host) === '127.0.0.1') {
            try {
                $config = \cms_config::get_instance();
                $root = (string) ($config['root_url'] ?? '');
                if ($root !== '') {
                    return rtrim($root, '/');
                }
            } catch (\Throwable $e) {
                // fall through
            }
        }
        if ($host === '') {
            $host = 'localhost';
        }
        return ($https ? 'https' : 'http') . '://' . $host;
    }

    private static function configured_host(): string
    {
        try {
            $config = \cms_config::get_instance();
            foreach (['root_url', 'admin_url'] as $key) {
                $host = parse_url((string) ($config[$key] ?? ''), PHP_URL_HOST);
                if (is_string($host) && $host !== '') {
                    return strtolower($host);
                }
            }
        } catch (\Throwable $e) {
            return '';
        }
        return '';
    }

    /**
     * @return array<string,mixed>
     */
    public static function create_challenge(string $session_key = 'cms_mfa_wa_challenge'): array
    {
        $challenge = random_bytes(32);
        $_SESSION[$session_key] = [
            'challenge' => base64_encode($challenge),
            'time' => time(),
        ];
        return [
            'challenge' => self::b64url($challenge),
            'rpId' => self::rp_id(),
            'timeout' => 60000,
        ];
    }

    /**
     * Stable WebAuthn user handle for an account (1-64 bytes).
     * Random handles break Windows Hello re-enroll and stale-passkey cleanup.
     */
    public static function user_handle(int $user_id): string
    {
        return hash('sha256', 'cmsms-mfa:' . $user_id, true);
    }

    /**
     * Build excludeCredentials from stored WebAuthn factors (enabled or disabled).
     * Prevents Hello from silently replacing / conflicting with known credential ids.
     *
     * @param array<int,array<string,mixed>> $factors
     * @return array<int,array<string,mixed>>
     */
    public static function exclude_credentials_from_factors(array $factors): array
    {
        $out = [];
        foreach ($factors as $cred) {
            $type = (string) ($cred['factor_type'] ?? 'webauthn');
            if ($type !== '' && $type !== 'webauthn') {
                continue;
            }
            if (empty($cred['credential_id'])) {
                continue;
            }
            $raw = self::credential_id_to_raw((string) $cred['credential_id']);
            if ($raw === false || $raw === '') {
                continue;
            }
            $entry = [
                'type' => 'public-key',
                'id' => self::b64url($raw),
            ];
            $meta = FactorDisplay::decode_meta($cred);
            if (!empty($meta['transports']) && is_array($meta['transports'])) {
                $entry['transports'] = array_values($meta['transports']);
            }
            $out[] = $entry;
        }
        return $out;
    }

    /**
     * Registration options for passkeys and security keys.
     * Default attachment is any (omit authenticatorAttachment) so one enroll
     * control can offer Windows Hello and roaming keys. Platform mode uses
     * discoverable + UV required (Hello will not save non-resident keys).
     * Do not emit hybrid/security-key hints on platform or any: those steer
     * Edge/Windows away from local Hello and toward failing cloud/USB paths.
     *
     * @param string $attachment any|platform|cross-platform
     * @param array<int,array<string,mixed>> $exclude_credentials
     * @return array<string,mixed>
     */
    public static function registration_options(
        int $user_id,
        string $username,
        string $display_name,
        string $attachment = 'any',
        array $exclude_credentials = []
    ): array {
        $base = self::create_challenge('cms_mfa_wa_reg');
        $attachment = strtolower(trim($attachment));
        if (!in_array($attachment, ['platform', 'cross-platform', 'any', 'preferred'], true)) {
            $attachment = 'any';
        }
        if ($attachment === 'preferred') {
            $attachment = 'any';
        }

        // Hello-friendly discoverable defaults. preferred + security-key hints
        // previously let the OS dialog open then fail with "problem saving".
        $selection = [
            'residentKey' => 'required',
            'requireResidentKey' => true,
            'userVerification' => 'preferred',
        ];
        $hints = ['client-device'];
        if ($attachment === 'platform') {
            $selection['authenticatorAttachment'] = 'platform';
            $selection['userVerification'] = 'required';
            $hints = ['client-device'];
        } elseif ($attachment === 'cross-platform') {
            $selection['authenticatorAttachment'] = 'cross-platform';
            // Roaming keys: prefer discoverable when available, do not require.
            $selection['residentKey'] = 'preferred';
            $selection['requireResidentKey'] = false;
            $selection['userVerification'] = 'preferred';
            $hints = ['security-key'];
        }
        // any: leave authenticatorAttachment unset; keep residentKey required so
        // Windows Hello can persist a local passkey when the user picks it.

        $opts = [
            'challenge' => $base['challenge'],
            'rp' => [
                'name' => 'CMS Made Simple',
                'id' => self::rp_id(),
            ],
            'user' => [
                'id' => self::b64url(self::user_handle($user_id)),
                'name' => $username,
                'displayName' => $display_name !== '' ? $display_name : $username,
            ],
            'pubKeyCredParams' => [
                ['type' => 'public-key', 'alg' => -7],
                ['type' => 'public-key', 'alg' => -257],
            ],
            'timeout' => 60000,
            'attestation' => 'none',
            'authenticatorSelection' => $selection,
            'hints' => $hints,
            'extensions' => [
                'credProps' => true,
            ],
        ];
        if ($exclude_credentials !== []) {
            $opts['excludeCredentials'] = array_values($exclude_credentials);
        }
        return $opts;
    }

    /**
     * Classify a stored WebAuthn factor as platform (Hello) or cross-platform (security key).
     *
     * @param array<string,mixed> $cred
     */
    public static function credential_attachment_kind(array $cred): string
    {
        $meta = FactorDisplay::decode_meta($cred);
        $label = FactorDisplay::suggest_label(
            $meta['authenticatorAttachment'],
            $meta['transports'],
            $meta['credentialDeviceType']
        );
        if ($label === FactorDisplay::LABEL_SECURITY_KEY) {
            return 'cross-platform';
        }
        if ($meta['authenticatorAttachment'] === 'cross-platform') {
            return 'cross-platform';
        }
        if ($meta['authenticatorAttachment'] === 'platform') {
            return 'platform';
        }
        $transports = $meta['transports'];
        $roaming = array_values(array_intersect($transports, ['usb', 'nfc']));
        $internal = in_array('internal', $transports, true);
        if ($roaming && !$internal) {
            return 'cross-platform';
        }
        // Prefer platform when unknown so Hello assert is attempted first.
        return 'platform';
    }

    /**
     * Assertion (get) options. Mirrors enroll: platform-first / Hello-friendly defaults.
     * Do not emit security-key-only hints on platform or mixed "any" requests; those steer
     * Edge/Windows away from local Hello toward a failing security-key dialog.
     *
     * @param array<int,array<string,mixed>> $credentials
     * @param string $mode any|platform|cross-platform
     * @return array<string,mixed>
     */
    public static function assertion_options(array $credentials, string $mode = 'any'): array
    {
        $mode = strtolower(trim($mode));
        if (!in_array($mode, ['any', 'platform', 'cross-platform', 'preferred'], true)) {
            $mode = 'any';
        }
        if ($mode === 'preferred') {
            $mode = 'any';
        }

        $filtered = [];
        foreach ($credentials as $cred) {
            if (empty($cred['credential_id'])) {
                continue;
            }
            $kind = self::credential_attachment_kind($cred);
            if ($mode === 'platform' && $kind !== 'platform') {
                continue;
            }
            if ($mode === 'cross-platform' && $kind === 'platform') {
                continue;
            }
            $filtered[] = $cred;
        }
        // Empty filter is intentional for sequenced JS (try platform, then roaming).
        $use = $filtered;

        $base = self::create_challenge('cms_mfa_wa_assert');
        $allow = [];
        $saw_platform = false;
        $saw_roaming = false;
        foreach ($use as $cred) {
            $raw = self::credential_id_to_raw((string) $cred['credential_id']);
            if ($raw === false) {
                continue;
            }
            $kind = self::credential_attachment_kind($cred);
            $meta = FactorDisplay::decode_meta($cred);
            $transports = $meta['transports'];
            if ($kind === 'platform') {
                $saw_platform = true;
                if (!$transports) {
                    $transports = ['internal', 'ble'];
                } elseif (!in_array('internal', $transports, true)) {
                    $transports[] = 'internal';
                }
            } else {
                $saw_roaming = true;
                if (!$transports) {
                    $transports = ['usb', 'nfc', 'ble', 'hybrid'];
                }
            }
            $allow[] = [
                'type' => 'public-key',
                'id' => self::b64url($raw),
                'transports' => array_values(array_unique($transports)),
            ];
        }

        $hints = ['client-device'];
        $uv = 'preferred';
        if ($mode === 'platform' || ($mode === 'any' && $saw_platform && !$saw_roaming)) {
            $hints = ['client-device'];
            $uv = 'required';
        } elseif ($mode === 'cross-platform') {
            $hints = ['security-key'];
            $uv = 'preferred';
        } else {
            // Mixed credentials: prefer local device first; never lead with security-key.
            $hints = ['client-device'];
            $uv = 'preferred';
        }

        return [
            'challenge' => $base['challenge'],
            'timeout' => 60000,
            'rpId' => self::rp_id(),
            'userVerification' => $uv,
            'allowCredentials' => $allow,
            'hints' => $hints,
        ];
    }

    public static function consume_challenge(string $session_key, string $client_challenge_b64url): string
    {
        if (empty($_SESSION[$session_key]['challenge']) || empty($_SESSION[$session_key]['time'])) {
            throw new \RuntimeException('expired_challenge');
        }
        if ($_SESSION[$session_key]['time'] < (time() - 300)) {
            unset($_SESSION[$session_key]);
            throw new \RuntimeException('expired_challenge');
        }
        $expected = base64_decode($_SESSION[$session_key]['challenge'], true);
        $got = self::b64url_decode($client_challenge_b64url);
        unset($_SESSION[$session_key]);
        if ($expected === false || $got === false || !hash_equals($expected, $got)) {
            throw new \RuntimeException('expired_challenge');
        }
        return $expected;
    }

    /**
     * Verify clientDataJSON common fields. Returns decoded client data array.
     *
     * @return array<string,mixed>
     */
    public static function verify_client_data(string $client_data_json, string $type, string $expected_challenge_raw): array
    {
        $data = json_decode($client_data_json, true);
        if (!is_array($data)) {
            throw new \RuntimeException('verify_failed');
        }
        if (($data['type'] ?? '') !== $type) {
            throw new \RuntimeException('verify_failed');
        }
        if (($data['origin'] ?? '') !== self::origin()) {
            throw new \RuntimeException('verify_failed');
        }
        $chal = self::b64url_decode((string) ($data['challenge'] ?? ''));
        if ($chal === false || !hash_equals($expected_challenge_raw, $chal)) {
            throw new \RuntimeException('expired_challenge');
        }
        return $data;
    }

    /**
     * Storeable public key JSON from registration attestationObject (ES256 COSE key).
     * Supports attestation none / packed-lite: extracts authData credential public key.
     *
     * @return array{credential_id:string,public_key:string,sign_count:int}
     */
    public static function parse_attestation(string $attestation_object_b64url, string $client_data_json): array
    {
        $raw = self::b64url_decode($attestation_object_b64url);
        if ($raw === false) {
            throw new \RuntimeException('verify_failed');
        }
        $map = Cbor::decode($raw);
        if (!is_array($map) || empty($map['authData'])) {
            throw new \RuntimeException('verify_failed');
        }
        $auth = $map['authData'];
        if (!is_string($auth) || strlen($auth) < 37) {
            throw new \RuntimeException('verify_failed');
        }

        $rp_hash = substr($auth, 0, 32);
        if (!hash_equals(hash('sha256', self::rp_id(), true), $rp_hash)) {
            throw new \RuntimeException('verify_failed');
        }
        $flags = ord($auth[32]);
        if (($flags & 0x40) !== 0x40) {
            throw new \RuntimeException('verify_failed'); // attested credential data missing
        }
        $sign_count = unpack('N', substr($auth, 33, 4))[1];
        $cred = self::parse_attested_credential(substr($auth, 37));
        $client_hash = hash('sha256', $client_data_json, true);
        // For attestation=none we accept presence of attested credential data + RP hash.
        unset($client_hash);
        $public_key = self::encode_public_key_json($cred['cose']);
        if ($public_key === '') {
            throw new \RuntimeException('verify_failed');
        }
        return [
            'credential_id' => base64_encode($cred['id']),
            'public_key' => $public_key,
            'sign_count' => $sign_count,
        ];
    }

    /**
     * Verify an assertion against a stored COSE public key (alg -7 ES256).
     */
    public static function verify_assertion(
        array $stored_factor,
        string $authenticator_data_b64url,
        string $client_data_json,
        string $signature_b64url,
        string $expected_challenge_raw
    ): int {
        self::verify_client_data($client_data_json, 'webauthn.get', $expected_challenge_raw);
        $auth = self::b64url_decode($authenticator_data_b64url);
        $sig = self::b64url_decode($signature_b64url);
        if ($auth === false || $sig === false || strlen($auth) < 37) {
            throw new \RuntimeException('verify_failed');
        }
        $rp_hash = substr($auth, 0, 32);
        if (!hash_equals(hash('sha256', self::rp_id(), true), $rp_hash)) {
            throw new \RuntimeException('verify_failed');
        }
        $flags = ord($auth[32]);
        if (($flags & 0x01) !== 0x01) {
            throw new \RuntimeException('verify_failed'); // user present
        }
        $sign_count = unpack('N', substr($auth, 33, 4))[1];
        $prev = (int) ($stored_factor['sign_count'] ?? 0);
        if ($prev > 0 && $sign_count > 0 && $sign_count <= $prev) {
            throw new \RuntimeException('verify_failed');
        }

        try {
            $cose = self::decode_public_key_json((string) ($stored_factor['public_key'] ?? ''));
        } catch (\Throwable $e) {
            // Empty/corrupt public_key (legacy json_encode of raw COSE bytes) cannot verify.
            throw new \RuntimeException('unknown_credential');
        }
        $pem = self::cose_ec_to_pem($cose);
        $data = $auth . hash('sha256', $client_data_json, true);
        $ok = openssl_verify($data, self::ecdsa_der_from_raw($sig), $pem, OPENSSL_ALGO_SHA256);
        if ($ok !== 1) {
            // Some authenticators already send DER
            $ok = openssl_verify($data, $sig, $pem, OPENSSL_ALGO_SHA256);
        }
        if ($ok !== 1) {
            throw new \RuntimeException('verify_failed');
        }
        return $sign_count;
    }

    /**
     * @return array{id:string,cose:array<int|string,mixed>}
     */
    private static function parse_attested_credential(string $data): array
    {
        if (strlen($data) < 18) {
            throw new \RuntimeException('verify_failed');
        }
        // aaguid (16) + credIdLen (2) + credId + COSE key
        $cred_len = unpack('n', substr($data, 16, 2))[1];
        $id = substr($data, 18, $cred_len);
        $cose_raw = substr($data, 18 + $cred_len);
        $cose = Cbor::decode($cose_raw);
        if (!is_array($cose)) {
            throw new \RuntimeException('verify_failed');
        }
        return ['id' => $id, 'cose' => $cose];
    }

    /**
     * @param array<int|string,mixed> $cose
     */
    private static function cose_ec_to_pem(array $cose): string
    {
        // COSE keys use integer labels: 1=kty, 3=alg, -1=crv, -2=x, -3=y
        $x = $cose[-2] ?? $cose['-2'] ?? null;
        $y = $cose[-3] ?? $cose['-3'] ?? null;
        if (!is_string($x) || !is_string($y) || strlen($x) !== 32 || strlen($y) !== 32) {
            throw new \RuntimeException('unknown_credential');
        }
        $uncompressed = "\x04" . $x . $y;
        // SubjectPublicKeyInfo for P-256
        $oid_ec = hex2bin('301306072a8648ce3d020106082a8648ce3d030107');
        $bitstring = "\x03" . self::asn1_len(strlen($uncompressed) + 1) . "\x00" . $uncompressed;
        $spki = "\x30" . self::asn1_len(strlen($oid_ec) + strlen($bitstring)) . $oid_ec . $bitstring;
        return "-----BEGIN PUBLIC KEY-----\n" .
            chunk_split(base64_encode($spki), 64, "\n") .
            "-----END PUBLIC KEY-----\n";
    }

    private static function asn1_len(int $len): string
    {
        if ($len < 0x80) {
            return chr($len);
        }
        $bin = ltrim(pack('N', $len), "\x00");
        return chr(0x80 | strlen($bin)) . $bin;
    }

    private static function ecdsa_der_from_raw(string $raw): string
    {
        if (strlen($raw) !== 64) {
            return $raw;
        }
        $r = ltrim(substr($raw, 0, 32), "\x00");
        $s = ltrim(substr($raw, 32, 32), "\x00");
        if ($r === '' || (ord($r[0]) & 0x80)) {
            $r = "\x00" . $r;
        }
        if ($s === '' || (ord($s[0]) & 0x80)) {
            $s = "\x00" . $s;
        }
        $ri = "\x02" . chr(strlen($r)) . $r;
        $si = "\x02" . chr(strlen($s)) . $s;
        return "\x30" . chr(strlen($ri . $si)) . $ri . $si;
    }

    public static function b64url(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    /**
     * @return string|false
     */
    public static function b64url_decode(string $b64)
    {
        $pad = 4 - (strlen($b64) % 4);
        if ($pad < 4) {
            $b64 .= str_repeat('=', $pad);
        }
        return base64_decode(strtr($b64, '-_', '+/'), true);
    }

    /**
     * Store COSE EC keys without corrupting binary x/y via json_encode.
     * Format: {"v":1,"b64":{"-2":"...","-3":"..."},"raw":{"1":2,"3":-7,"-1":1}}
     *
     * @param array<int|string,mixed> $cose
     */
    public static function encode_public_key_json(array $cose): string
    {
        $raw = [];
        $b64 = [];
        foreach ($cose as $k => $v) {
            $key = (string) $k;
            if (is_string($v)) {
                // Always base64 string fields (COSE x/y are raw bytes; json_encode would empty them).
                $b64[$key] = base64_encode($v);
            } elseif (is_int($v) || is_float($v) || is_bool($v) || $v === null) {
                $raw[$key] = $v;
            }
        }
        if ($b64 === [] && $raw === []) {
            return '';
        }
        $json = json_encode(['v' => 1, 'raw' => $raw, 'b64' => $b64], JSON_UNESCAPED_SLASHES);
        return is_string($json) ? $json : '';
    }

    /**
     * @return array<int|string,mixed>
     */
    public static function decode_public_key_json(string $json): array
    {
        $data = json_decode($json, true);
        if (!is_array($data) || $data === []) {
            throw new \RuntimeException('unknown_credential');
        }
        if ((int) ($data['v'] ?? 0) === 1) {
            $cose = [];
            foreach ((array) ($data['raw'] ?? []) as $k => $v) {
                $cose[self::cose_key($k)] = $v;
            }
            foreach ((array) ($data['b64'] ?? []) as $k => $v) {
                $bin = base64_decode((string) $v, true);
                if ($bin === false) {
                    throw new \RuntimeException('unknown_credential');
                }
                $cose[self::cose_key($k)] = $bin;
            }
            return $cose;
        }
        // Legacy direct COSE JSON (only usable if values were never binary).
        return $data;
    }

    /**
     * @param int|string $k
     * @return int|string
     */
    private static function cose_key($k)
    {
        if (is_int($k)) {
            return $k;
        }
        $s = (string) $k;
        if (preg_match('/^-?\d+$/', $s)) {
            return (int) $s;
        }
        return $s;
    }

    /**
     * Canonical standard-base64 credential id (with padding).
     */
    public static function normalize_credential_id_b64(string $raw_or_encoded): string
    {
        // Already raw binary (contains non-base64 alphabet): encode it.
        if (preg_match('/[^A-Za-z0-9+\/=_-]/', $raw_or_encoded) || $raw_or_encoded === '') {
            return base64_encode($raw_or_encoded);
        }
        $raw = self::credential_id_to_raw($raw_or_encoded);
        if ($raw === false) {
            return base64_encode($raw_or_encoded);
        }
        return base64_encode($raw);
    }

    /**
     * @return string|false
     */
    public static function credential_id_to_raw(string $credential_id)
    {
        $std = base64_decode($credential_id, true);
        if ($std !== false && base64_encode($std) === $credential_id) {
            return $std;
        }
        // Tolerate missing padding / url-safe alphabet.
        $url = self::b64url_decode($credential_id);
        if ($url !== false) {
            return $url;
        }
        if ($std !== false) {
            return $std;
        }
        return false;
    }

    /**
     * @return string[]
     */
    public static function credential_id_lookup_variants(string $credential_id_b64): array
    {
        $out = [$credential_id_b64];
        $raw = self::credential_id_to_raw($credential_id_b64);
        if ($raw !== false) {
            $out[] = base64_encode($raw);
            $out[] = rtrim(base64_encode($raw), '=');
            $out[] = self::b64url($raw);
        }
        return array_values(array_unique($out));
    }

    public static function map_error(\Throwable $e): string
    {
        $code = $e->getMessage();
        if (in_array($code, ['expired_challenge', 'unknown_credential', 'verify_failed', 'cancelled'], true)) {
            return $code;
        }
        return 'verify_failed';
    }
}
