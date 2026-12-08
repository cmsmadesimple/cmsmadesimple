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
 * Front-end / member MFA adapter. Consumes core MFA APIs; does not change admin login.
 * Soft-integrates with FrontEndUsers / MAMS AfterLoginAuth hooks when those modules fire them.
 *
 * @since 2.2.24
 */
final class MemberService
{
    /**
     * @param array<string,mixed> $params Hook payload with id/uid and allow/message refs when present.
     */
    public static function on_after_login_auth(array $params): void
    {
        try {
            Schema::ensure();
        } catch (\Throwable $e) {
            return;
        }

        $uid = 0;
        if (isset($params['id'])) {
            $uid = (int) $params['id'];
        } elseif (isset($params['uid'])) {
            $uid = (int) $params['uid'];
        }
        if ($uid < 1) {
            return;
        }

        if (!Store::user_has_enabled_factor(Schema::REALM_MEMBER, $uid)) {
            return;
        }

        // Ask FEU/MAMS to stop completing login; MemberMFA module redirects to challenge.
        if (array_key_exists('allow', $params)) {
            $params['allow'] = false;
        }
        if (array_key_exists('message', $params) && empty($params['message'])) {
            $params['message'] = 'MFA required';
        }

        $_SESSION['cms_mfa_member_uid'] = $uid;
        $_SESSION['cms_mfa_member_time'] = time();
        $_SESSION['cms_mfa_member_remember'] = !empty($params['rememberme']);

        $mod = \cms_utils::get_module('MemberMFA');
        if ($mod) {
            // Module action URL when available; otherwise session flag for {MemberMFA} tag.
            $_SESSION['cms_mfa_member_pending'] = 1;
        }
    }

    public static function pending_uid(): int
    {
        if (empty($_SESSION['cms_mfa_member_uid']) || empty($_SESSION['cms_mfa_member_time'])) {
            return 0;
        }
        if ($_SESSION['cms_mfa_member_time'] < (time() - 300)) {
            self::clear_pending();
            return 0;
        }
        return (int) $_SESSION['cms_mfa_member_uid'];
    }

    public static function clear_pending(): void
    {
        unset(
            $_SESSION['cms_mfa_member_uid'],
            $_SESSION['cms_mfa_member_time'],
            $_SESSION['cms_mfa_member_remember'],
            $_SESSION['cms_mfa_member_pending']
        );
    }

    /**
     * Complete FEU/MAMS login after MFA (best-effort soft detection).
     */
    public static function finalize_member_login(int $uid): bool
    {
        RateLimit::clear(Schema::REALM_MEMBER, $uid);
        $remember = !empty($_SESSION['cms_mfa_member_remember']);
        self::clear_pending();

        $feu = \cms_utils::get_module('FrontEndUsers');
        if ($feu && method_exists($feu, 'SetUserLoggedin')) {
            $feu->SetUserLoggedin($uid, $remember);
            return true;
        }

        $mams = \cms_utils::get_module('MAMS');
        if ($mams && method_exists($mams, 'SetUserLoggedin')) {
            $mams->SetUserLoggedin($uid, $remember);
            return true;
        }

        // Soft fallback: session marker for sites with custom member stacks.
        $_SESSION['cms_mfa_member_loggedin_uid'] = $uid;
        return false;
    }
}
