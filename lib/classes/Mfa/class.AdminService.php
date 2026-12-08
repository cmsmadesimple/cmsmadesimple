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
 * Admin MFA gate on Core::LoginVerified. Does not weaken CSRF / __c.
 *
 * @since 2.2.24
 */
final class AdminService
{
    public const PREF_ADMIN_SSO = 'admin_sso_login';
    public const PREF_ADMIN_DISCORD = self::PREF_ADMIN_SSO;

    /**
     * Registered from std_hooks.php.
     *
     * @param array{user?:\User} $params
     */
    public static function on_login_verified(array $params): void
    {
        try {
            Schema::ensure();
        } catch (\Throwable $e) {
            // Soft-fail: never block password login if schema cannot be created.
            audit('', 'MFA', 'Schema ensure failed during login');
            return;
        }

        if (empty($params['user']) || !($params['user'] instanceof \User)) {
            return;
        }
        /** @var \User $user */
        $user = $params['user'];
        $uid = (int) $user->id;
        if ($uid < 1) {
            return;
        }

        if (!Store::user_has_enabled_factor(Schema::REALM_ADMIN, $uid)) {
            return;
        }

        // Stay in pending auth; send operator to MFA challenge.
        $_SESSION['cms_mfa_required'] = 1;
        $_SESSION['cms_mfa_realm'] = Schema::REALM_ADMIN;
        $_SESSION['cms_mfa_uid'] = $uid;

        $config = \cms_config::get_instance();
        $url = rtrim((string) $config['admin_url'], '/') . '/mfa_challenge.php';
        redirect($url);
    }

    public static function pending_admin_uid(): int
    {
        if (empty($_SESSION['cms_pending_auth_userid'])) {
            return 0;
        }
        if (empty($_SESSION['cms_mfa_required'])) {
            return 0;
        }
        return (int) $_SESSION['cms_pending_auth_userid'];
    }

    public static function clear_mfa_session(): void
    {
        unset($_SESSION['cms_mfa_required'], $_SESSION['cms_mfa_realm'], $_SESSION['cms_mfa_uid'], $_SESSION['cms_mfa_enroll_totp']);
    }

    /**
     * Remember how the operator started admin auth (Password, Discord, ...).
     */
    public static function set_login_primary(string $primary): void
    {
        $primary = trim($primary);
        if ($primary === '') {
            $primary = 'Password';
        }
        $_SESSION['cms_login_primary'] = $primary;
    }

    public static function get_login_primary(): string
    {
        $primary = trim((string) ($_SESSION['cms_login_primary'] ?? ''));
        return $primary !== '' ? $primary : 'Password';
    }

    /**
     * Build Admin Log action text, e.g. Logged In (Password + TOTP).
     */
    public static function login_audit_action(string $factor = '', bool $consume_primary = true): string
    {
        $primary = self::get_login_primary();
        if ($consume_primary) {
            unset($_SESSION['cms_login_primary']);
        }
        $factor = trim($factor);
        if ($factor === '') {
            return 'Logged In (' . $primary . ')';
        }
        return 'Logged In (' . $primary . ' + ' . $factor . ')';
    }

    /**
     * Short factor label for Admin Log (no per-user custom names).
     *
     * @param array<string,mixed> $factor
     */
    public static function webauthn_method_label(array $factor): string
    {
        $kind = WebAuthn::credential_attachment_kind($factor);
        if ($kind === 'cross-platform') {
            return 'Security key';
        }
        $meta = FactorDisplay::decode_meta($factor);
        $suggested = FactorDisplay::suggest_label(
            $meta['authenticatorAttachment'],
            $meta['transports'],
            $meta['credentialDeviceType']
        );
        if ($suggested === FactorDisplay::LABEL_PLATFORM || stripos($suggested, 'Hello') !== false) {
            return 'Windows Hello';
        }
        return 'Passkey';
    }

    /**
     * Complete admin login after successful MFA.
     */
    public static function finalize_admin(\User $user, string $factor = ''): void
    {
        RateLimit::clear(Schema::REALM_ADMIN, (int) $user->id);
        self::clear_mfa_session();
        $login_ops = \CMSMS\LoginOperations::get_instance();
        $login_ops->finalize_authentication($user);
        audit($user->id, 'Admin Username: ' . $user->username, self::login_audit_action($factor, true));
    }

    /**
     * Per-user admin SSO opt-in (cms_userprefs). Default off.
     */
    public static function admin_sso_enabled(int $user_id): bool
    {
        if ($user_id < 1) {
            return false;
        }
        return (int) \cms_userprefs::get_for_user($user_id, self::PREF_ADMIN_SSO, '0') === 1;
    }

    public static function set_admin_sso_enabled(int $user_id, bool $enabled): void
    {
        if ($user_id < 1) {
            return;
        }
        \cms_userprefs::set_for_user($user_id, self::PREF_ADMIN_SSO, $enabled ? '1' : '0');
    }

    /**
     * True when at least one active admin has opted into admin SSO.
     */
    public static function any_admin_sso_enabled(): bool
    {
        try {
            $db = \CmsApp::get_instance()->GetDb();
            $prefix = \CmsApp::get_instance()->GetDbPrefix();
            $n = (int) $db->GetOne(
                'SELECT COUNT(*) FROM ' . $prefix . 'userprefs up
                 INNER JOIN ' . $prefix . 'users u ON u.user_id = up.user_id
                 WHERE up.preference = ? AND up.value = ? AND u.active = 1',
                [self::PREF_ADMIN_SSO, '1']
            );
            return $n > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Backward-compatible aliases for integrations released before the
     * account-wide SSO gate replaced the provider-specific preference.
     */
    public static function admin_discord_enabled(int $user_id): bool
    {
        return self::admin_sso_enabled($user_id);
    }

    public static function set_admin_discord_enabled(int $user_id, bool $enabled): void
    {
        self::set_admin_sso_enabled($user_id, $enabled);
    }

    public static function any_admin_discord_enabled(): bool
    {
        return self::any_admin_sso_enabled();
    }

    /**
     * Resolve post-login homepage and reject frontend/profile URLs.
     */
    public static function safe_post_login_url(?string $homepage): string
    {
        $config = \cms_config::get_instance();
        $fallback = rtrim((string) $config['admin_url'], '/') . '/index.php';
        if ($homepage === null || trim($homepage) === '') {
            return $fallback;
        }
        try {
            $homepage = \CmsAdminUtils::get_session_url($homepage);
        } catch (\Throwable $e) {
            return $fallback;
        }
        $homepage = html_entity_decode((string) $homepage);
        $home_l = strtolower($homepage);
        if ($homepage === '' || strpos($home_l, 'logout.php') !== false || strpos($home_l, 'login.php') !== false) {
            return $fallback;
        }
        // Never send admin sessions to frontend member profile routes.
        if (preg_match('#/(en|nb|no|nn|de|fr|es|it)/profile(?:/|\?|$)#i', $homepage)
            || preg_match('#(^|://[^/]+)/profile(?:/|\?|$)#i', $homepage)
        ) {
            return $fallback;
        }

        $admin = rtrim((string) $config['admin_url'], '/');
        if (preg_match('#^https?://#i', $homepage)) {
            if (stripos($homepage, $admin . '/') !== 0 && strcasecmp(rtrim($homepage, '/'), $admin) !== 0) {
                return $fallback;
            }
            return $homepage;
        }
        if (isset($homepage[0]) && $homepage[0] === '/') {
            $admin_path = parse_url($admin, PHP_URL_PATH);
            $admin_path = is_string($admin_path) && $admin_path !== '' ? rtrim($admin_path, '/') : '/admin';
            if (stripos($homepage, $admin_path . '/') !== 0 && strcasecmp(rtrim($homepage, '/'), $admin_path) !== 0) {
                return $fallback;
            }
        }
        return $homepage;
    }
}
