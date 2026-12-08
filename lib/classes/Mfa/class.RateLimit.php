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
 * Session-backed MFA challenge rate limiting.
 *
 * @since 2.2.24
 */
final class RateLimit
{
    const MAX_ATTEMPTS = 8;
    const WINDOW_SECONDS = 900;

    public static function key(string $realm, int $user_id): string
    {
        return 'cms_mfa_rl_' . $realm . '_' . $user_id;
    }

    public static function too_many(string $realm, int $user_id): bool
    {
        $k = self::key($realm, $user_id);
        if (empty($_SESSION[$k]) || !is_array($_SESSION[$k])) {
            return false;
        }
        $data = $_SESSION[$k];
        if (($data['started'] ?? 0) < (time() - self::WINDOW_SECONDS)) {
            unset($_SESSION[$k]);
            return false;
        }
        return ((int) ($data['count'] ?? 0)) >= self::MAX_ATTEMPTS;
    }

    public static function hit(string $realm, int $user_id): void
    {
        $k = self::key($realm, $user_id);
        if (empty($_SESSION[$k]) || !is_array($_SESSION[$k]) || ($_SESSION[$k]['started'] ?? 0) < (time() - self::WINDOW_SECONDS)) {
            $_SESSION[$k] = ['started' => time(), 'count' => 0];
        }
        $_SESSION[$k]['count'] = ((int) $_SESSION[$k]['count']) + 1;
    }

    public static function clear(string $realm, int $user_id): void
    {
        unset($_SESSION[self::key($realm, $user_id)]);
    }
}
