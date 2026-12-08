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
$CMS_LOGIN_PAGE = 1;

require_once dirname(__DIR__) . '/lib/include.php';

use CMSMS\Mfa\AdminService;
use CMSMS\Mfa\RateLimit;
use CMSMS\Mfa\Recovery;
use CMSMS\Mfa\Schema;
use CMSMS\Mfa\SmsFactor;
use CMSMS\Mfa\Store;
use CMSMS\Mfa\Totp;
use CMSMS\Mfa\WebAuthn;

$gCms = \CmsApp::get_instance();
$config = $gCms->GetConfig();
$error = '';
$uid = AdminService::pending_admin_uid();

if ($uid < 1) {
    redirect($config['admin_url'] . '/login.php');
}

$user = \UserOperations::get_instance()->LoadUserByID($uid);
if (!$user || !$user->active) {
    AdminService::clear_mfa_session();
    \CMSMS\LoginOperations::get_instance()->deauthenticate();
    redirect($config['admin_url'] . '/login.php');
}

$realm = Schema::REALM_ADMIN;
Schema::ensure();

$totp_enabled = Store::get_totp_secret($realm, $uid) !== null;
$sms_enabled = SmsFactor::is_available($realm, $uid);
$wa_creds = array_values(array_filter(
    Store::list_factors($realm, $uid, 'webauthn'),
    static function ($r) {
        return (int) $r['enabled'] === 1;
    }
));

if (isset($_POST['mfa_cancel'])) {
    AdminService::clear_mfa_session();
    \CMSMS\LoginOperations::get_instance()->deauthenticate();
    redirect($config['admin_url'] . '/login.php');
}

if (RateLimit::too_many($realm, $uid)) {
    $error = lang('mfa_error_rate_limited');
}

if (isset($_GET['wa']) && $_GET['wa'] === 'options') {
    header('Content-Type: application/json; charset=utf-8');
    if ($error !== '' || !$wa_creds) {
        echo json_encode(['ok' => false, 'error' => 'verify_failed', 'message' => lang('mfa_error_verify_failed')], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(WebAuthn::assertion_options($wa_creds), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (isset($_POST['wa_assert'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if ($error !== '') {
            throw new \RuntimeException('verify_failed');
        }
        RateLimit::hit($realm, $uid);
        if (RateLimit::too_many($realm, $uid)) {
            throw new \RuntimeException('verify_failed');
        }
        $payload = json_decode((string) ($_POST['credential'] ?? ''), true);
        if (!is_array($payload)) {
            throw new \RuntimeException('verify_failed');
        }
        $cred_id = WebAuthn::b64url_decode((string) ($payload['rawId'] ?? $payload['id'] ?? ''));
        if ($cred_id === false) {
            throw new \RuntimeException('unknown_credential');
        }
        $stored = Store::find_webauthn_by_credential($realm, base64_encode($cred_id));
        if (!$stored || (int) $stored['user_id'] !== $uid) {
            throw new \RuntimeException('unknown_credential');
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
        $expected = WebAuthn::consume_challenge('cms_mfa_wa_assert', (string) ($cd['challenge'] ?? ''));
        $new_count = WebAuthn::verify_assertion(
            $stored,
            (string) ($resp['authenticatorData'] ?? ''),
            $client_json,
            (string) ($resp['signature'] ?? ''),
            $expected
        );
        Store::touch_factor((int) $stored['id'], $new_count);
        AdminService::finalize_admin($user);
        echo json_encode(['ok' => true, 'redirect' => rtrim($config['admin_url'], '/') . '/index.php'], JSON_UNESCAPED_SLASHES);
    } catch (\Throwable $e) {
        $code = WebAuthn::map_error($e);
        echo json_encode([
            'ok' => false,
            'error' => $code,
            'message' => lang('mfa_error_' . $code),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if (isset($_POST['mfa_sms_send']) && $error === '' && $sms_enabled) {
    if (!SmsFactor::send_challenge($realm, $uid)) {
        $error = lang('mfa_sms_send_failed');
    } else {
        $acceptLogin = lang('mfa_sms_sent');
    }
}

if (isset($_POST['mfa_verify']) && $error === '') {
    RateLimit::hit($realm, $uid);
    if (RateLimit::too_many($realm, $uid)) {
        $error = lang('mfa_error_rate_limited');
    } else {
        $code = trim((string) ($_POST['mfa_code'] ?? ''));
        $ok = false;
        $secret = Store::get_totp_secret($realm, $uid);
        if ($secret && Totp::verify($secret, $code)) {
            $ok = true;
            foreach (Store::list_factors($realm, $uid, 'totp') as $row) {
                if ((int) $row['enabled'] === 1) {
                    Store::touch_factor((int) $row['id']);
                    break;
                }
            }
        } elseif ($sms_enabled && SmsFactor::verify($realm, $uid, $code)) {
            $ok = true;
        } elseif (Recovery::verify_and_consume($realm, $uid, $code)) {
            $ok = true;
        }

        if ($ok) {
            AdminService::finalize_admin($user);
            $homepage = \cms_userprefs::get_for_user($user->id, 'homepage');
            if (!$homepage) {
                $homepage = $config['admin_url'];
            }
            redirect(html_entity_decode($homepage));
        }
        $error = lang('mfa_error_verify_failed');
    }
}

cms_admin_sendheaders();
header('Content-Language: ' . \CmsNlsOperations::get_current_language());
$smarty = $gCms->GetSmarty();
$smarty->assign('error', $error);
$smarty->assign('encoding', get_encoding());
$smarty->assign('config', $config);
$smarty->assign('totp_enabled', $totp_enabled);
$smarty->assign('sms_enabled', $sms_enabled);
$smarty->assign('webauthn_enabled', count($wa_creds) > 0);
$smarty->assign('acceptlogin', isset($acceptLogin) ? $acceptLogin : '');
$smarty->assign('mfa_js', rtrim($config['admin_url'], '/') . '/themes/OneEleven/includes/mfa_webauthn.js');
$themeObject = \cms_utils::get_theme_object();
$tpl = $themeObject->get_template_dir() . '/mfa_challenge.tpl';
if (!is_file($tpl)) {
    $tpl = dirname(__FILE__) . '/themes/OneEleven/templates/mfa_challenge.tpl';
}
$smarty->display($tpl);
