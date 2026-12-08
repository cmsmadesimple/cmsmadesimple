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
 * SMS OTP factor helpers. Secondary to TOTP/WebAuthn; disabled unless gateway configured.
 *
 * @since 2.2.24
 */
final class SmsFactor
{
    const CODE_TTL = 300;
    const CODE_DIGITS = 6;

    public static function provider(): SmsProviderInterface
    {
        return new SmsHttpGateway();
    }

    public static function is_available(string $realm, int $user_id): bool
    {
        if (!self::provider()->is_enabled()) {
            return false;
        }
        return Store::get_sms_e164($realm, $user_id) !== null;
    }

    /**
     * Issue and send a one-time code. Stores only a hash in session.
     */
    public static function send_challenge(string $realm, int $user_id): bool
    {
        if (RateLimit::too_many($realm, $user_id)) {
            return false;
        }
        $e164 = Store::get_sms_e164($realm, $user_id);
        if ($e164 === null) {
            return false;
        }
        $code = str_pad((string) random_int(0, (10 ** self::CODE_DIGITS) - 1), self::CODE_DIGITS, '0', STR_PAD_LEFT);
        $_SESSION['cms_mfa_sms'] = [
            'realm' => $realm,
            'uid' => $user_id,
            'hash' => password_hash($code, PASSWORD_DEFAULT),
            'time' => time(),
        ];
        $msg = 'Your CMSMS verification code is ' . $code;
        $ok = self::provider()->send($e164, $msg);
        if (!$ok) {
            unset($_SESSION['cms_mfa_sms']);
            return false;
        }
        // Do not audit the code or phone number.
        audit($user_id, 'MFA SMS', 'Challenge sent');
        return true;
    }

    public static function verify(string $realm, int $user_id, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);
        if (!preg_match('/^\d{' . self::CODE_DIGITS . '}$/', (string) $code)) {
            return false;
        }
        if (empty($_SESSION['cms_mfa_sms']) || !is_array($_SESSION['cms_mfa_sms'])) {
            return false;
        }
        $row = $_SESSION['cms_mfa_sms'];
        if (($row['realm'] ?? '') !== $realm || (int) ($row['uid'] ?? 0) !== $user_id) {
            return false;
        }
        if (($row['time'] ?? 0) < (time() - self::CODE_TTL)) {
            unset($_SESSION['cms_mfa_sms']);
            return false;
        }
        if (!password_verify($code, (string) $row['hash'])) {
            return false;
        }
        unset($_SESSION['cms_mfa_sms']);
        foreach (Store::list_factors($realm, $user_id, 'sms') as $factor) {
            if ((int) $factor['enabled'] === 1) {
                Store::touch_factor((int) $factor['id']);
                break;
            }
        }
        return true;
    }

    /**
     * Admin policy: SMS may assist login but should not be the only admin factor when stronger factors exist.
     * Returns true when SMS-only admin enroll should be blocked.
     */
    public static function block_sms_only_admin(string $realm, int $user_id): bool
    {
        if ($realm !== Schema::REALM_ADMIN) {
            return false;
        }
        $has_strong = Store::get_totp_secret($realm, $user_id) !== null
            || count(array_filter(Store::list_factors($realm, $user_id, 'webauthn'), static function ($r) {
                return (int) $r['enabled'] === 1;
            })) > 0;
        // Prefer requiring a strong factor first for admin; allow SMS enroll only after TOTP/passkey.
        return !$has_strong;
    }
}
