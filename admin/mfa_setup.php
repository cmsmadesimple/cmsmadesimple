<?php
#CMS - CMS Made Simple
#(c) 2026 by the CMS Made Simple Development Team / contributors
#Visit our homepage at: https://www.cmsmadesimple.org
#
#This program is free software; you can redistribute it and/or modify
#it under the terms of the GNU General Public License as published by
#the Free Software Foundation; either version 2 of the License, or
#(at your option) any later version.

/**
 * Compatibility entry: MFA settings live on My Account → Security.
 * Challenge/verify during login remains on mfa_challenge.php.
 */

$CMS_ADMIN_PAGE = 1;
require_once dirname(__DIR__) . '/lib/include.php';
check_login();

$urlext = '?' . CMS_SECURE_PARAM_NAME . '=' . $_SESSION[CMS_USER_KEY];
$qs = $urlext . '&active_tab=securitytab';
redirect('myaccount.php' . $qs);
