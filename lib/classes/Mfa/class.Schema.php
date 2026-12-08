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
 * Soft-create MFA tables when needed (no hard schema bump required to enable).
 *
 * @since 2.2.24
 */
final class Schema
{
    const REALM_ADMIN = 'admin';
    const REALM_MEMBER = 'member';

    /** @var bool */
    private static $ready = false;

    public static function ensure(): void
    {
        if (self::$ready) {
            return;
        }
        if (defined('DONT_LOAD_DB') && DONT_LOAD_DB) {
            return;
        }

        $db = \CmsApp::get_instance()->GetDb();
        if (!$db) {
            return;
        }

        $prefix = \CmsApp::get_instance()->GetDbPrefix();
        $factors = $prefix . 'mfa_factors';
        $recovery = $prefix . 'mfa_recovery';

        if (!self::table_exists($db, $factors)) {
            $dict = NewDataDictionary($db);
            $tabopt = ['mysql' => 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'];
            $flds = "
                id I KEY AUTO,
                realm C(16) NOTNULL,
                user_id I NOTNULL,
                factor_type C(32) NOTNULL,
                label C(128),
                secret_enc X,
                credential_id C(255),
                public_key X,
                sign_count I DEFAULT 0,
                phone_e164_enc X,
                enabled I1 DEFAULT 1,
                create_date " . CMS_ADODB_DT . ",
                modified_date " . CMS_ADODB_DT . ",
                last_used " . CMS_ADODB_DT . "
            ";
            $sql = $dict->CreateTableSQL($factors, $flds, $tabopt);
            $dict->ExecuteSQLArray($sql);
            @$db->Execute('CREATE INDEX ' . $prefix . 'idx_mfa_factors_user ON ' . $factors . ' (realm, user_id, factor_type)');
            @$db->Execute('CREATE INDEX ' . $prefix . 'idx_mfa_factors_cred ON ' . $factors . ' (credential_id)');
        }

        if (!self::table_exists($db, $recovery)) {
            $dict = NewDataDictionary($db);
            $tabopt = ['mysql' => 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'];
            $flds = "
                id I KEY AUTO,
                realm C(16) NOTNULL,
                user_id I NOTNULL,
                code_hash C(255) NOTNULL,
                used_at " . CMS_ADODB_DT . ",
                create_date " . CMS_ADODB_DT . "
            ";
            $sql = $dict->CreateTableSQL($recovery, $flds, $tabopt);
            $dict->ExecuteSQLArray($sql);
            @$db->Execute('CREATE INDEX ' . $prefix . 'idx_mfa_recovery_user ON ' . $recovery . ' (realm, user_id)');
        }

        self::$ready = true;
    }

    private static function table_exists($db, string $table): bool
    {
        $rs = @$db->Execute('SELECT 1 FROM ' . $table . ' WHERE 1=0');
        if ($rs) {
            $rs->Close();
            return true;
        }
        return false;
    }
}
