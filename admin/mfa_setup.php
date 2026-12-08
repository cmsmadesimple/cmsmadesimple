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

use CMSMS\Mfa\Recovery;
use CMSMS\Mfa\Schema;
use CMSMS\Mfa\Store;
use CMSMS\Mfa\Totp;
use CMSMS\Mfa\WebAuthn;

$urlext = '?' . CMS_SECURE_PARAM_NAME . '=' . $_SESSION[CMS_USER_KEY];
$userid = get_userid();
$user = \UserOperations::get_instance()->LoadUserByID($userid);
if (!$user) {
    return;
}

$gCms = \CmsApp::get_instance();
$config = $gCms->GetConfig();
$smarty = $gCms->GetSmarty();
$themeObject = \cms_utils::get_theme_object();
$error = '';
$message = '';
$recovery_codes = null;
$realm = Schema::REALM_ADMIN;
Schema::ensure();

$display = trim($user->firstname . ' ' . $user->lastname);
if ($display === '') {
    $display = $user->username;
}

if (isset($_POST['mfa_start_totp']) && isset($_POST[CMS_SECURE_PARAM_NAME]) && $_POST[CMS_SECURE_PARAM_NAME] === $_SESSION[CMS_USER_KEY]) {
    $_SESSION['cms_mfa_enroll_totp'] = Totp::generate_secret();
    $message = lang('mfa_totp_enroll_started');
}

if (isset($_POST['mfa_confirm_totp']) && isset($_POST[CMS_SECURE_PARAM_NAME]) && $_POST[CMS_SECURE_PARAM_NAME] === $_SESSION[CMS_USER_KEY]) {
    $secret = (string) ($_SESSION['cms_mfa_enroll_totp'] ?? '');
    $code = trim((string) ($_POST['totp_code'] ?? ''));
    if ($secret === '' || !Totp::verify($secret, $code)) {
        $error = lang('mfa_error_verify_failed');
    } else {
        Store::save_totp($realm, $userid, $secret, 'Authenticator');
        $pack = Recovery::generate(8);
        Recovery::store($realm, $userid, $pack['hashes']);
        $recovery_codes = $pack['plain'];
        unset($_SESSION['cms_mfa_enroll_totp']);
        $message = lang('mfa_totp_enabled');
        audit($userid, 'MFA', 'TOTP enrolled');
    }
}

if (isset($_POST['mfa_disable_factor']) && isset($_POST[CMS_SECURE_PARAM_NAME]) && $_POST[CMS_SECURE_PARAM_NAME] === $_SESSION[CMS_USER_KEY]) {
    $fid = (int) ($_POST['factor_id'] ?? 0);
    $confirm = (string) ($_POST['confirm_remove'] ?? '');
    if ($confirm !== '1') {
        $error = lang('mfa_confirm_required');
    } elseif ($fid > 0 && Store::disable_factor($realm, $userid, $fid)) {
        $message = lang('mfa_factor_disabled');
        audit($userid, 'MFA', 'Factor disabled id=' . $fid);
    } else {
        $error = lang('mfa_error_verify_failed');
    }
}

if (isset($_GET['wa']) && $_GET['wa'] === 'reg_options') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(WebAuthn::registration_options($userid, $user->username, $display), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (isset($_POST['wa_register'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if (!isset($_POST[CMS_SECURE_PARAM_NAME]) || $_POST[CMS_SECURE_PARAM_NAME] !== $_SESSION[CMS_USER_KEY]) {
            throw new \RuntimeException('verify_failed');
        }
        $payload = json_decode((string) ($_POST['credential'] ?? ''), true);
        if (!is_array($payload)) {
            throw new \RuntimeException('verify_failed');
        }
        $resp = $payload['response'] ?? [];
        $client_json = WebAuthn::b64url_decode((string) ($resp['clientDataJSON'] ?? ''));
        if ($client_json === false) {
            throw new \RuntimeException('verify_failed');
        }
        $cd = json_decode($client_json, true);
        if (!is_array($cd)) {
            throw new \RuntimeException('verify_failed');
        }
        $expected = WebAuthn::consume_challenge('cms_mfa_wa_reg', (string) ($cd['challenge'] ?? ''));
        WebAuthn::verify_client_data($client_json, 'webauthn.create', $expected);
        $parsed = WebAuthn::parse_attestation((string) ($resp['attestationObject'] ?? ''), $client_json);
        $label = trim((string) ($_POST['label'] ?? 'Passkey / Windows Hello'));
        if ($label === '') {
            $label = 'Passkey / Windows Hello';
        }
        $id = Store::save_webauthn($realm, $userid, $parsed['credential_id'], $parsed['public_key'], $label, $parsed['sign_count']);
        audit($userid, 'MFA', 'WebAuthn enrolled');
        echo json_encode(['ok' => true, 'factor_id' => $id], JSON_UNESCAPED_SLASHES);
    } catch (\Throwable $e) {
        $code = WebAuthn::map_error($e);
        echo json_encode(['ok' => false, 'error' => $code, 'message' => lang('mfa_error_' . $code)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$enroll_secret = (string) ($_SESSION['cms_mfa_enroll_totp'] ?? '');
$otpauth = $enroll_secret !== '' ? Totp::provisioning_uri($enroll_secret, $user->username, 'CMSMS Admin') : '';

include_once('header.php');
$smarty->assign('urlext', $urlext);
$smarty->assign('error', $error);
$smarty->assign('message', $message);
$smarty->assign('factors', Store::list_factors($realm, $userid));
$smarty->assign('enroll_secret', $enroll_secret);
$smarty->assign('otpauth', $otpauth);
$smarty->assign('recovery_codes', $recovery_codes);
$smarty->assign('csrf_name', CMS_SECURE_PARAM_NAME);
$smarty->assign('csrf_value', $_SESSION[CMS_USER_KEY]);
$smarty->assign('mfa_js', rtrim($config['admin_url'], '/') . '/themes/OneEleven/includes/mfa_webauthn.js');
$smarty->assign('title', lang('mfa_setup_title'));
$smarty->assign('sms_settings_url', 'mfa_sms.php' . $urlext);
$tpl = $themeObject->get_template_dir() . '/mfa_setup.tpl';
if (!is_file($tpl)) {
    $tpl = dirname(__FILE__) . '/themes/OneEleven/templates/mfa_setup.tpl';
}
$smarty->display($tpl);
include_once('footer.php');
