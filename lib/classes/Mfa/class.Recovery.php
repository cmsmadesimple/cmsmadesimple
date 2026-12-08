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
 * Hashed one-time recovery codes. Plaintext codes are returned only at generation time.
 *
 * @since 2.2.24
 */
final class Recovery
{
    /**
     * @return array{plain:string[],hashes:string[]}
     */
    public static function generate(int $count = 8): array
    {
        $plain = [];
        $hashes = [];
        for ($i = 0; $i < $count; $i++) {
            $code = strtoupper(bin2hex(random_bytes(4)) . '-' . bin2hex(random_bytes(2)));
            $plain[] = $code;
            $hashes[] = password_hash($code, PASSWORD_DEFAULT);
        }
        return ['plain' => $plain, 'hashes' => $hashes];
    }

    public static function verify_and_consume(string $realm, int $user_id, string $code): bool
    {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $code = strtoupper(trim($code));
        if ($code === '') {
            return false;
        }

        $rows = $db->GetArray(
            'SELECT id, code_hash FROM ' . $prefix . 'mfa_recovery WHERE realm = ? AND user_id = ? AND used_at IS NULL',
            [$realm, $user_id]
        );
        if (!$rows) {
            return false;
        }

        foreach ($rows as $row) {
            if (password_verify($code, $row['code_hash'])) {
                $db->Execute(
                    'UPDATE ' . $prefix . 'mfa_recovery SET used_at = ? WHERE id = ? AND used_at IS NULL',
                    [date('Y-m-d H:i:s'), (int) $row['id']]
                );
                return ($db->Affected_Rows() > 0);
            }
        }
        return false;
    }

    /**
     * @param string[] $hashes
     */
    public static function store(string $realm, int $user_id, array $hashes): void
    {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $db->Execute('DELETE FROM ' . $prefix . 'mfa_recovery WHERE realm = ? AND user_id = ?', [$realm, $user_id]);
        $now = date('Y-m-d H:i:s');
        foreach ($hashes as $hash) {
            $db->Execute(
                'INSERT INTO ' . $prefix . 'mfa_recovery (realm, user_id, code_hash, create_date) VALUES (?,?,?,?)',
                [$realm, $user_id, $hash, $now]
            );
        }
    }

    /**
     * Remove all recovery codes for a user (admin unlock / forgotten MFA).
     *
     * @return int Deleted rows
     */
    public static function clear(string $realm, int $user_id): int
    {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $db->Execute('DELETE FROM ' . $prefix . 'mfa_recovery WHERE realm = ? AND user_id = ?', [$realm, $user_id]);
        return (int) $db->Affected_Rows();
    }

    public static function unused_count(string $realm, int $user_id): int
    {
        Schema::ensure();
        $db = \CmsApp::get_instance()->GetDb();
        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        return (int) $db->GetOne(
            'SELECT COUNT(*) FROM ' . $prefix . 'mfa_recovery WHERE realm = ? AND user_id = ? AND used_at IS NULL',
            [$realm, $user_id]
        );
    }
}
