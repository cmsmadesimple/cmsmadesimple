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
 * Persistence for MFA factors (admin and member realms).
 *
 * @since 2.2.24
 */
final class Store
{
    public static function user_has_enabled_factor(string $realm, int $user_id): bool
    {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $n = (int) $db->GetOne(
            'SELECT COUNT(*) FROM ' . $prefix . 'mfa_factors WHERE realm = ? AND user_id = ? AND enabled = 1',
            [$realm, $user_id]
        );
        return $n > 0;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function list_factors(string $realm, int $user_id, ?string $type = null): array
    {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        if ($type) {
            return $db->GetArray(
                'SELECT * FROM ' . $prefix . 'mfa_factors WHERE realm = ? AND user_id = ? AND factor_type = ? ORDER BY id',
                [$realm, $user_id, $type]
            ) ?: [];
        }
        return $db->GetArray(
            'SELECT * FROM ' . $prefix . 'mfa_factors WHERE realm = ? AND user_id = ? ORDER BY id',
            [$realm, $user_id]
        ) ?: [];
    }

    public static function get_totp_secret(string $realm, int $user_id): ?string
    {
        $rows = self::list_factors($realm, $user_id, 'totp');
        foreach ($rows as $row) {
            if (!(int) $row['enabled'] || empty($row['secret_enc'])) {
                continue;
            }
            try {
                return Crypto::decrypt($row['secret_enc']);
            } catch (\Throwable $e) {
                audit($user_id, 'MFA', 'TOTP decrypt failed');
                return null;
            }
        }
        return null;
    }

    public static function save_totp(string $realm, int $user_id, string $secret, string $label = 'Authenticator'): int
    {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $now = date('Y-m-d H:i:s');
        $db->Execute(
            'UPDATE ' . $prefix . 'mfa_factors SET enabled = 0, modified_date = ? WHERE realm = ? AND user_id = ? AND factor_type = ?',
            [$now, $realm, $user_id, 'totp']
        );
        $db->Execute(
            'INSERT INTO ' . $prefix . 'mfa_factors (realm, user_id, factor_type, label, secret_enc, enabled, create_date, modified_date)
             VALUES (?,?,?,?,?,1,?,?)',
            [$realm, $user_id, 'totp', $label, Crypto::encrypt($secret), $now, $now]
        );
        return (int) $db->Insert_ID();
    }

    public static function save_webauthn(
        string $realm,
        int $user_id,
        string $credential_id_b64,
        string $public_key_json,
        string $label = 'Passkey',
        int $sign_count = 0
    ): int {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $now = date('Y-m-d H:i:s');
        $db->Execute(
            'INSERT INTO ' . $prefix . 'mfa_factors
             (realm, user_id, factor_type, label, credential_id, public_key, sign_count, enabled, create_date, modified_date)
             VALUES (?,?,?,?,?,?,?,1,?,?)',
            [$realm, $user_id, 'webauthn', $label, $credential_id_b64, $public_key_json, $sign_count, $now, $now]
        );
        return (int) $db->Insert_ID();
    }

    public static function find_webauthn_by_credential(string $realm, string $credential_id_b64): ?array
    {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $row = $db->GetRow(
            'SELECT * FROM ' . $prefix . 'mfa_factors WHERE realm = ? AND factor_type = ? AND credential_id = ? AND enabled = 1',
            [$realm, 'webauthn', $credential_id_b64]
        );
        return $row ?: null;
    }

    public static function touch_factor(int $id, ?int $sign_count = null): void
    {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $now = date('Y-m-d H:i:s');
        if ($sign_count === null) {
            $db->Execute('UPDATE ' . $prefix . 'mfa_factors SET last_used = ?, modified_date = ? WHERE id = ?', [$now, $now, $id]);
        } else {
            $db->Execute(
                'UPDATE ' . $prefix . 'mfa_factors SET last_used = ?, modified_date = ?, sign_count = ? WHERE id = ?',
                [$now, $now, $sign_count, $id]
            );
        }
    }

    public static function disable_factor(string $realm, int $user_id, int $factor_id): bool
    {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $db->Execute(
            'UPDATE ' . $prefix . 'mfa_factors SET enabled = 0, modified_date = ? WHERE id = ? AND realm = ? AND user_id = ?',
            [date('Y-m-d H:i:s'), $factor_id, $realm, $user_id]
        );
        return $db->Affected_Rows() > 0;
    }

    public static function save_sms_factor(string $realm, int $user_id, string $e164, string $label = 'SMS'): int
    {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $now = date('Y-m-d H:i:s');
        $db->Execute(
            'UPDATE ' . $prefix . 'mfa_factors SET enabled = 0, modified_date = ? WHERE realm = ? AND user_id = ? AND factor_type = ?',
            [$now, $realm, $user_id, 'sms']
        );
        $db->Execute(
            'INSERT INTO ' . $prefix . 'mfa_factors (realm, user_id, factor_type, label, phone_e164_enc, enabled, create_date, modified_date)
             VALUES (?,?,?,?,?,1,?,?)',
            [$realm, $user_id, 'sms', $label, Crypto::encrypt($e164), $now, $now]
        );
        return (int) $db->Insert_ID();
    }

    public static function get_sms_e164(string $realm, int $user_id): ?string
    {
        $rows = self::list_factors($realm, $user_id, 'sms');
        foreach ($rows as $row) {
            if (!(int) $row['enabled'] || empty($row['phone_e164_enc'])) {
                continue;
            }
            try {
                return Crypto::decrypt($row['phone_e164_enc']);
            } catch (\Throwable $e) {
                audit($user_id, 'MFA', 'SMS decrypt failed');
                return null;
            }
        }
        return null;
    }
}
