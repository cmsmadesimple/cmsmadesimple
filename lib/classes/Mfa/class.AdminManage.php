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
 * Admin recovery: list/disable another admin user's MFA factors.
 * Requires Manage Users. Never returns secrets, hashes, or full credential ids.
 *
 * @since 2.2.24
 */
final class AdminManage
{
    public static function actor_can_manage(int $actor_user_id): bool
    {
        if ($actor_user_id < 1) {
            return false;
        }
        return \check_permission($actor_user_id, 'Manage Users');
    }

    /**
     * Safe factor rows for UI/CLI (no secrets).
     *
     * @return array<int,array<string,mixed>>
     */
    public static function list_factor_summary(string $realm, int $user_id): array
    {
        Schema::ensure();
        $rows = Store::list_factors($realm, $user_id);
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'factor_type' => (string) ($row['factor_type'] ?? ''),
                'label' => (string) ($row['label'] ?? ''),
                'enabled' => (int) ($row['enabled'] ?? 0) === 1,
                'credential_suffix' => FactorDisplay::credential_suffix(
                    isset($row['credential_id']) ? (string) $row['credential_id'] : null
                ),
                'create_date' => (string) ($row['create_date'] ?? ''),
                'last_used' => (string) ($row['last_used'] ?? ''),
            ];
        }
        return $out;
    }

    /**
     * @return array{factors:array<int,array<string,mixed>>,recovery_unused:int,enabled_count:int}
     */
    public static function user_mfa_overview(string $realm, int $user_id): array
    {
        $factors = self::list_factor_summary($realm, $user_id);
        $enabled = 0;
        foreach ($factors as $f) {
            if (!empty($f['enabled'])) {
                $enabled++;
            }
        }
        return [
            'factors' => $factors,
            'recovery_unused' => Recovery::unused_count($realm, $user_id),
            'enabled_count' => $enabled,
        ];
    }

    public static function disable_factor(int $actor_user_id, string $realm, int $target_user_id, int $factor_id): bool
    {
        if (!self::actor_can_manage($actor_user_id) || $factor_id < 1 || $target_user_id < 1) {
            return false;
        }
        $ok = Store::disable_factor($realm, $target_user_id, $factor_id);
        if ($ok) {
            audit(
                $actor_user_id,
                'MFA',
                'Admin disabled factor id=' . $factor_id . ' for user_id=' . $target_user_id . ' realm=' . $realm
            );
        }
        return $ok;
    }

    /**
     * Permanently delete a disabled factor row (dead enrollments). Refuses enabled factors.
     */
    public static function delete_factor(int $actor_user_id, string $realm, int $target_user_id, int $factor_id): bool
    {
        if (!self::actor_can_manage($actor_user_id) || $factor_id < 1 || $target_user_id < 1) {
            return false;
        }
        $row = Store::get_factor($realm, $target_user_id, $factor_id);
        if ($row === null || (int) ($row['enabled'] ?? 0) === 1) {
            return false;
        }
        $ok = Store::delete_factor($realm, $target_user_id, $factor_id);
        if ($ok) {
            audit(
                $actor_user_id,
                'MFA',
                'Admin deleted factor id=' . $factor_id . ' for user_id=' . $target_user_id . ' realm=' . $realm
            );
        }
        return $ok;
    }

    /**
     * @param string $type totp|webauthn|sms|all
     * @return int Disabled count
     */
    public static function disable_all(int $actor_user_id, string $realm, int $target_user_id, string $type = 'all'): int
    {
        if (!self::actor_can_manage($actor_user_id) || $target_user_id < 1) {
            return 0;
        }
        $type = strtolower(trim($type));
        if (!in_array($type, ['totp', 'webauthn', 'sms', 'all', ''], true)) {
            return 0;
        }
        $n = Store::disable_all_factors($realm, $target_user_id, $type === '' ? 'all' : $type);
        if ($n > 0) {
            audit(
                $actor_user_id,
                'MFA',
                'Admin disabled MFA type=' . ($type !== '' ? $type : 'all')
                . ' count=' . $n . ' for user_id=' . $target_user_id . ' realm=' . $realm
            );
        }
        return $n;
    }

    public static function clear_recovery(int $actor_user_id, string $realm, int $target_user_id): int
    {
        if (!self::actor_can_manage($actor_user_id) || $target_user_id < 1) {
            return 0;
        }
        $n = Recovery::clear($realm, $target_user_id);
        audit(
            $actor_user_id,
            'MFA',
            'Admin cleared recovery codes for user_id=' . $target_user_id . ' realm=' . $realm . ' rows=' . $n
        );
        return $n;
    }

    /**
     * Full unlock: disable all factors + clear recovery codes.
     *
     * @return array{disabled:int,recovery_cleared:int}
     */
    public static function unlock_user(int $actor_user_id, string $realm, int $target_user_id): array
    {
        $disabled = self::disable_all($actor_user_id, $realm, $target_user_id, 'all');
        $recovery = self::clear_recovery($actor_user_id, $realm, $target_user_id);
        RateLimit::clear($realm, $target_user_id);
        return ['disabled' => $disabled, 'recovery_cleared' => $recovery];
    }
}
