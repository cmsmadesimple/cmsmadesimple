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
 * Uses plain CREATE TABLE IF NOT EXISTS rather than ADOdb DataDictionary tabopts.
 * On MariaDB 10.11+, DataDictionary can emit conflicting CHARACTER SET utf8mb4
 * plus CHARACTER SET utf8 and the CREATE fails silently.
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
            self::create_factors_table($db, $factors, $prefix);
        }

        if (!self::table_exists($db, $recovery)) {
            self::create_recovery_table($db, $recovery, $prefix);
        }

        if (self::table_exists($db, $factors)) {
            self::ensure_factors_meta_column($db, $factors);
        }

        // Only mark ready when both tables are present; retry next request otherwise.
        if (self::table_exists($db, $factors) && self::table_exists($db, $recovery)) {
            self::$ready = true;
        } else {
            audit('', 'MFA', 'Schema ensure incomplete: factors or recovery table missing');
        }
    }

    private static function create_factors_table($db, string $factors, string $prefix): void
    {
        $sql = 'CREATE TABLE IF NOT EXISTS `' . self::qi($factors) . '` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `realm` varchar(16) NOT NULL,
  `user_id` int(11) NOT NULL,
  `factor_type` varchar(32) NOT NULL,
  `label` varchar(128) DEFAULT NULL,
  `secret_enc` mediumtext,
  `credential_id` varchar(255) DEFAULT NULL,
  `public_key` mediumtext,
  `meta_json` mediumtext,
  `sign_count` int(11) DEFAULT 0,
  `phone_e164_enc` mediumtext,
  `enabled` tinyint(1) DEFAULT 1,
  `create_date` datetime DEFAULT NULL,
  `modified_date` datetime DEFAULT NULL,
  `last_used` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `' . self::qi($prefix . 'idx_mfa_factors_user') . '` (`realm`,`user_id`,`factor_type`),
  KEY `' . self::qi($prefix . 'idx_mfa_factors_cred') . '` (`credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        $ok = $db->Execute($sql);
        if (!$ok || !self::table_exists($db, $factors)) {
            $msg = method_exists($db, 'ErrorMsg') ? (string) $db->ErrorMsg() : 'unknown';
            audit('', 'MFA', 'Failed creating mfa_factors: ' . $msg);
        }
    }

    /**
     * Soft-heal: add meta_json for WebAuthn authenticator display metadata.
     */
    private static function ensure_factors_meta_column($db, string $factors): void
    {
        if (self::column_exists($db, $factors, 'meta_json')) {
            return;
        }
        $sql = 'ALTER TABLE `' . self::qi($factors) . '` ADD COLUMN `meta_json` mediumtext NULL AFTER `public_key`';
        $ok = $db->Execute($sql);
        if (!$ok || !self::column_exists($db, $factors, 'meta_json')) {
            $msg = method_exists($db, 'ErrorMsg') ? (string) $db->ErrorMsg() : 'unknown';
            audit('', 'MFA', 'Failed adding mfa_factors.meta_json: ' . $msg);
        }
    }

    private static function column_exists($db, string $table, string $column): bool
    {
        $rs = @$db->Execute(
            'SELECT `' . self::qi($column) . '` FROM `' . self::qi($table) . '` WHERE 1=0'
        );
        if ($rs) {
            $rs->Close();
            return true;
        }
        return false;
    }

    private static function create_recovery_table($db, string $recovery, string $prefix): void
    {
        $sql = 'CREATE TABLE IF NOT EXISTS `' . self::qi($recovery) . '` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `realm` varchar(16) NOT NULL,
  `user_id` int(11) NOT NULL,
  `code_hash` varchar(255) NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `create_date` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `' . self::qi($prefix . 'idx_mfa_recovery_user') . '` (`realm`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        $ok = $db->Execute($sql);
        if (!$ok || !self::table_exists($db, $recovery)) {
            $msg = method_exists($db, 'ErrorMsg') ? (string) $db->ErrorMsg() : 'unknown';
            audit('', 'MFA', 'Failed creating mfa_recovery: ' . $msg);
        }
    }

    private static function qi(string $ident): string
    {
        return str_replace('`', '``', $ident);
    }

    private static function table_exists($db, string $table): bool
    {
        $rs = @$db->Execute('SELECT 1 FROM `' . self::qi($table) . '` WHERE 1=0');
        if ($rs) {
            $rs->Close();
            return true;
        }
        return false;
    }
}
