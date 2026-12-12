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

    /**
     * @param array<string,mixed>|null $meta Authenticator display metadata (no secrets)
     */
    public static function save_webauthn(
        string $realm,
        int $user_id,
        string $credential_id_b64,
        string $public_key_json,
        string $label = 'Passkey',
        int $sign_count = 0,
        ?array $meta = null
    ): int {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $now = date('Y-m-d H:i:s');
        $meta_json = $meta !== null ? FactorDisplay::encode_meta($meta) : null;
        $db->Execute(
            'INSERT INTO ' . $prefix . 'mfa_factors
             (realm, user_id, factor_type, label, credential_id, public_key, meta_json, sign_count, enabled, create_date, modified_date)
             VALUES (?,?,?,?,?,?,?,?,1,?,?)',
            [$realm, $user_id, 'webauthn', $label, $credential_id_b64, $public_key_json, $meta_json, $sign_count, $now, $now]
        );
        return (int) $db->Insert_ID();
    }

    public static function update_factor_label(string $realm, int $user_id, int $factor_id, string $label): bool
    {
        Schema::ensure();
        $label = trim($label);
        if ($label === '' || strlen($label) > 128) {
            return false;
        }
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $row = $db->GetRow(
            'SELECT id, meta_json FROM ' . $prefix . 'mfa_factors WHERE id = ? AND realm = ? AND user_id = ?',
            [$factor_id, $realm, $user_id]
        );
        if (!$row) {
            return false;
        }
        $meta = FactorDisplay::decode_meta($row);
        $meta['label_custom'] = true;
        $now = date('Y-m-d H:i:s');
        $db->Execute(
            'UPDATE ' . $prefix . 'mfa_factors SET label = ?, meta_json = ?, modified_date = ? WHERE id = ? AND realm = ? AND user_id = ?',
            [$label, FactorDisplay::encode_meta($meta), $now, $factor_id, $realm, $user_id]
        );
        return $db->Affected_Rows() > 0;
    }

    /**
     * Merge authenticator metadata (e.g. after assertion heal). Optionally refresh auto label.
     *
     * @param array<string,mixed> $meta_patch
     */
    public static function merge_webauthn_meta(int $factor_id, array $meta_patch, bool $refresh_auto_label = true): void
    {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $row = $db->GetRow('SELECT id, label, meta_json, factor_type FROM ' . $prefix . 'mfa_factors WHERE id = ?', [$factor_id]);
        if (!$row || ($row['factor_type'] ?? '') !== 'webauthn') {
            return;
        }
        $meta = FactorDisplay::decode_meta($row);
        $incoming = FactorDisplay::normalize_meta($meta_patch);
        if ($incoming['authenticatorAttachment'] !== null) {
            $meta['authenticatorAttachment'] = $incoming['authenticatorAttachment'];
        }
        if ($incoming['transports']) {
            $meta['transports'] = $incoming['transports'];
        }
        if ($incoming['credentialDeviceType'] !== null) {
            $meta['credentialDeviceType'] = $incoming['credentialDeviceType'];
        }
        $label = (string) ($row['label'] ?? '');
        $custom = !empty($meta['label_custom']) || ($label !== '' && !in_array($label, FactorDisplay::auto_labels(), true));
        if ($refresh_auto_label && !$custom) {
            $label = FactorDisplay::suggest_label(
                $meta['authenticatorAttachment'],
                $meta['transports'],
                $meta['credentialDeviceType']
            );
        }
        $db->Execute(
            'UPDATE ' . $prefix . 'mfa_factors SET label = ?, meta_json = ?, modified_date = ? WHERE id = ?',
            [$label, FactorDisplay::encode_meta($meta), date('Y-m-d H:i:s'), $factor_id]
        );
    }

    public static function find_webauthn_by_credential(string $realm, string $credential_id_b64): ?array
    {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        foreach (WebAuthn::credential_id_lookup_variants($credential_id_b64) as $variant) {
            $row = $db->GetRow(
                'SELECT * FROM ' . $prefix . 'mfa_factors WHERE realm = ? AND factor_type = ? AND credential_id = ? AND enabled = 1',
                [$realm, 'webauthn', $variant]
            );
            if ($row) {
                return $row;
            }
        }
        return null;
    }

    /**
     * Disable all enabled factors for a user (optional type filter).
     *
     * @return int Number of factors disabled
     */
    public static function disable_all_factors(string $realm, int $user_id, ?string $type = null): int
    {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $now = date('Y-m-d H:i:s');
        if ($type !== null && $type !== '' && $type !== 'all') {
            $db->Execute(
                'UPDATE ' . $prefix . 'mfa_factors SET enabled = 0, modified_date = ? WHERE realm = ? AND user_id = ? AND factor_type = ? AND enabled = 1',
                [$now, $realm, $user_id, $type]
            );
        } else {
            $db->Execute(
                'UPDATE ' . $prefix . 'mfa_factors SET enabled = 0, modified_date = ? WHERE realm = ? AND user_id = ? AND enabled = 1',
                [$now, $realm, $user_id]
            );
        }
        return (int) $db->Affected_Rows();
    }

    /**
     * Soft-delete recovery codes for a user (mark used / remove unused).
     *
     * @return int Rows affected
     */
    public static function clear_recovery_codes(string $realm, int $user_id): int
    {
        return Recovery::clear($realm, $user_id);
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

    /**
     * @return array<string,mixed>|null
     */
    public static function get_factor(string $realm, int $user_id, int $factor_id): ?array
    {
        if ($factor_id < 1 || $user_id < 1) {
            return null;
        }
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $row = $db->GetRow(
            'SELECT * FROM ' . $prefix . 'mfa_factors WHERE id = ? AND realm = ? AND user_id = ?',
            [$factor_id, $realm, $user_id]
        );
        return is_array($row) ? $row : null;
    }

    public static function disable_factor(string $realm, int $user_id, int $factor_id): bool
    {
        $row = self::get_factor($realm, $user_id, $factor_id);
        if ($row === null) {
            return false;
        }
        if ((int) ($row['enabled'] ?? 0) !== 1) {
            // Already disabled; treat as success so callers can hard-delete next.
            return true;
        }
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $db->Execute(
            'UPDATE ' . $prefix . 'mfa_factors SET enabled = 0, modified_date = ? WHERE id = ? AND realm = ? AND user_id = ? AND enabled = 1',
            [date('Y-m-d H:i:s'), $factor_id, $realm, $user_id]
        );
        $fresh = self::get_factor($realm, $user_id, $factor_id);
        return $fresh !== null && (int) ($fresh['enabled'] ?? 0) === 0;
    }

    public static function enable_factor(string $realm, int $user_id, int $factor_id): bool
    {
        $row = self::get_factor($realm, $user_id, $factor_id);
        if ($row === null) {
            return false;
        }
        if ((int) ($row['enabled'] ?? 0) === 1) {
            return true;
        }
        // Refuse re-enabling broken WebAuthn enrollments (empty COSE public key).
        if (($row['factor_type'] ?? '') === 'webauthn') {
            $pk = trim((string) ($row['public_key'] ?? ''));
            if ($pk === '' || $pk === '[]' || $pk === '{}') {
                return false;
            }
        }
        if (($row['factor_type'] ?? '') === 'totp' && empty($row['secret_enc'])) {
            return false;
        }
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $db->Execute(
            'UPDATE ' . $prefix . 'mfa_factors SET enabled = 1, modified_date = ? WHERE id = ? AND realm = ? AND user_id = ?',
            [date('Y-m-d H:i:s'), $factor_id, $realm, $user_id]
        );
        $fresh = self::get_factor($realm, $user_id, $factor_id);
        return $fresh !== null && (int) ($fresh['enabled'] ?? 0) === 1;
    }

    /**
     * Permanently remove a factor row (used for disabled / dead enrollments).
     */
    public static function delete_factor(string $realm, int $user_id, int $factor_id): bool
    {
        if ($factor_id < 1 || $user_id < 1) {
            return false;
        }
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $db->Execute(
            'DELETE FROM ' . $prefix . 'mfa_factors WHERE id = ? AND realm = ? AND user_id = ?',
            [$factor_id, $realm, $user_id]
        );
        return self::get_factor($realm, $user_id, $factor_id) === null;
    }

    /**
     * Soft-disable when enabled; hard-delete when already disabled (clears dead rows).
     *
     * @return array{ok:bool,action:string} action is disable|delete|missing
     */
    public static function remove_factor(string $realm, int $user_id, int $factor_id): array
    {
        $row = self::get_factor($realm, $user_id, $factor_id);
        if ($row === null) {
            return ['ok' => false, 'action' => 'missing'];
        }
        if ((int) ($row['enabled'] ?? 0) === 1) {
            $ok = self::disable_factor($realm, $user_id, $factor_id);
            return ['ok' => $ok, 'action' => 'disable'];
        }
        $ok = self::delete_factor($realm, $user_id, $factor_id);
        return ['ok' => $ok, 'action' => 'delete'];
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
