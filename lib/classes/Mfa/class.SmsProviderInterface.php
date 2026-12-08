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
 * Pluggable SMS gateway. Disabled by default; secrets from config/siteprefs only.
 *
 * @since 2.2.24
 */
interface SmsProviderInterface
{
    public function is_enabled(): bool;

    /**
     * @return bool True when the provider accepted the message for delivery.
     */
    public function send(string $e164, string $message): bool;
}
