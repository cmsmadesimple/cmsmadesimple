<?php
#CMS - CMS Made Simple
#(c)2004-2013 by Ted Kulp (wishy@users.sf.net)
#(c)2011-2016 by The CMSMS Dev Team
#Visit our homepage at: http://www.cmsmadesimple.org
#
#This program is free software; you can redistribute it and/or modify
#it under the terms of the GNU General Public License as published by
#the Free Software Foundation; either version 2 of the License, or
#(at your option) any later version.
#
#This program is distributed in the hope that it will be useful,
#but WITHOUT ANY WARRANTY; without even the implied warranty of
#MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
#GNU General Public License for more details.
#You should have received a copy of the GNU General Public License
#along with this program; if not, write to the Free Software
#Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA
#
#$Id$

use \CMSMS\HookManager as HookMgr;

// Core admin MFA gate (TOTP / WebAuthn / Windows Hello). Soft no-op when unused.
HookMgr::add_hook('Core::LoginVerified', ['\\CMSMS\\Mfa\\AdminService', 'on_login_verified'], HookMgr::PRIORITY_HIGH);

// Member MFA adapters (consume core APIs). Soft no-op unless FEU/MAMS fire these hooks.
// Do not return a value: keep HookManager's argument structure so FEU/MAMS by-ref allow flags work.
HookMgr::add_hook('FrontEndUsers::AfterLoginAuth', static function ($params) {
    if (is_array($params)) {
        \CMSMS\Mfa\MemberService::on_after_login_auth($params);
    }
}, HookMgr::PRIORITY_HIGH);
HookMgr::add_hook('MAMS::AfterLoginAuth', static function ($params) {
    if (is_array($params)) {
        \CMSMS\Mfa\MemberService::on_after_login_auth($params);
    }
}, HookMgr::PRIORITY_HIGH);

#
# EOF
#