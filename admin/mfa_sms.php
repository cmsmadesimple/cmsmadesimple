<?php
#CMS - CMS Made Simple
#(c) 2026 by the CMS Made Simple Development Team / contributors
#Visit our homepage at: https://www.cmsmadesimple.org
#
#This program is free software; you can redistribute it and/or modify
#it under the terms of the GNU General Public License as published by
#the Free Software Foundation; either version 2 of the License, or
#(at your option) any later version.

$CMS_ADMIN_PAGE = 1;
require_once dirname(__DIR__) . '/lib/include.php';
check_login();

use CMSMS\Mfa\Schema;
use CMSMS\Mfa\SmsFactor;
use CMSMS\Mfa\SmsHttpGateway;
use CMSMS\Mfa\Store;

$urlext = '?' . CMS_SECURE_PARAM_NAME . '=' . $_SESSION[CMS_USER_KEY];
$userid = get_userid();
if (!check_permission($userid, 'Modify Site Preferences') && !check_permission($userid, 'Manage Groups')) {
    return;
}

$gCms = \CmsApp::get_instance();
$smarty = $gCms->GetSmarty();
$error = '';
$message = '';
Schema::ensure();

if (isset($_POST['save_sms_prefs']) && isset($_POST[CMS_SECURE_PARAM_NAME]) && $_POST[CMS_SECURE_PARAM_NAME] === $_SESSION[CMS_USER_KEY]) {
    // Prefer config.php for secrets. Siteprefs store non-secret toggles + URL only when explicitly allowed.
    $enabled = !empty($_POST['mfa_sms_enabled']) ? '1' : '0';
    $url = trim((string) ($_POST['mfa_sms_url'] ?? ''));
    $from = trim((string) ($_POST['mfa_sms_from'] ?? ''));
    \cms_siteprefs::set('mfa_sms_enabled', $enabled);
    \cms_siteprefs::set('mfa_sms_url', $url);
    \cms_siteprefs::set('mfa_sms_from', $from);
    \cms_siteprefs::set('mfa_sms_json', !empty($_POST['mfa_sms_json']) ? '1' : '0');
    // Token: only update siteprefs if posted; empty means leave unchanged / use config.php.
    $token = (string) ($_POST['mfa_sms_token'] ?? '');
    if ($token !== '') {
        \cms_siteprefs::set('mfa_sms_token', $token);
        $message = lang('mfa_sms_saved_with_token_hint');
    } else {
        $message = lang('mfa_sms_saved');
    }
    audit($userid, 'MFA SMS', 'Preferences updated');
}

if (isset($_POST['enroll_sms']) && isset($_POST[CMS_SECURE_PARAM_NAME]) && $_POST[CMS_SECURE_PARAM_NAME] === $_SESSION[CMS_USER_KEY]) {
    $phone = trim((string) ($_POST['mfa_sms_phone'] ?? ''));
    $phone = preg_replace('/[^\d\+]/', '', $phone);
    if ($phone === '' || strlen($phone) < 8) {
        $error = lang('mfa_sms_bad_phone');
    } elseif (SmsFactor::block_sms_only_admin(Schema::REALM_ADMIN, $userid)) {
        $error = lang('mfa_sms_need_strong_first');
    } else {
        Store::save_sms_factor(Schema::REALM_ADMIN, $userid, $phone, 'SMS');
        $message = lang('mfa_sms_enrolled');
        audit($userid, 'MFA SMS', 'SMS factor enrolled');
    }
}

$gateway = new SmsHttpGateway();
include_once 'header.php';
$smarty->assign('urlext', $urlext);
$smarty->assign('error', $error);
$smarty->assign('message', $message);
$smarty->assign('csrf_name', CMS_SECURE_PARAM_NAME);
$smarty->assign('csrf_value', $_SESSION[CMS_USER_KEY]);
$smarty->assign('enabled', (int) \cms_siteprefs::get('mfa_sms_enabled', 0));
$smarty->assign('url', \cms_siteprefs::get('mfa_sms_url', ''));
$smarty->assign('from', \cms_siteprefs::get('mfa_sms_from', ''));
$smarty->assign('json', (int) \cms_siteprefs::get('mfa_sms_json', 1));
$smarty->assign('gateway_ready', $gateway->is_enabled());
$smarty->assign('has_sms_factor', Store::get_sms_e164(Schema::REALM_ADMIN, $userid) !== null);
$smarty->assign('title', lang('mfa_sms_title'));
$tpl = dirname(__FILE__) . '/themes/OneEleven/templates/mfa_sms.tpl';
$smarty->display($tpl);
include_once 'footer.php';
