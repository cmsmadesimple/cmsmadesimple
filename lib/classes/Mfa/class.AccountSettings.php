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
 * My Account Security-tab MFA settings (admin realm).
 *
 * @since 2.2.24
 */
final class AccountSettings
{
    /**
     * Handle WebAuthn JSON endpoints. Returns true when a response was emitted.
     */
    public static function handle_webauthn_api(int $userid, \User $user): bool
    {
        Schema::ensure();
        $display = trim($user->firstname . ' ' . $user->lastname);
        if ($display === '') {
            $display = $user->username;
        }

        if (isset($_GET['wa']) && $_GET['wa'] === 'reg_options') {
            header('Content-Type: application/json; charset=utf-8');
            $attachment = isset($_GET['attachment']) ? (string) $_GET['attachment'] : 'any';
            $exclude = WebAuthn::exclude_credentials_from_factors(
                Store::list_factors(Schema::REALM_ADMIN, $userid, 'webauthn')
            );
            echo json_encode(
                WebAuthn::registration_options($userid, $user->username, $display, $attachment, $exclude),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
            return true;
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

                $meta = self::meta_from_credential_payload($payload);
                $requested = strtolower(trim((string) ($_POST['attachment'] ?? '')));
                if ($meta['authenticatorAttachment'] === null && in_array($requested, ['platform', 'cross-platform'], true)) {
                    $meta['authenticatorAttachment'] = $requested;
                }

                $custom_label = trim((string) ($_POST['label'] ?? ''));
                if ($custom_label !== '' && strlen($custom_label) <= 128) {
                    $label = $custom_label;
                    $meta['label_custom'] = true;
                } else {
                    $label = FactorDisplay::suggest_label(
                        $meta['authenticatorAttachment'],
                        $meta['transports'],
                        $meta['credentialDeviceType']
                    );
                    $meta['label_custom'] = false;
                }

                $id = Store::save_webauthn(
                    Schema::REALM_ADMIN,
                    $userid,
                    $parsed['credential_id'],
                    $parsed['public_key'],
                    $label,
                    $parsed['sign_count'],
                    $meta
                );
                audit($userid, 'MFA', 'WebAuthn enrolled');
                echo json_encode(
                    [
                        'ok' => true,
                        'factor_id' => $id,
                        'label' => $label,
                    ],
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                );
            } catch (\Throwable $e) {
                $code = WebAuthn::map_error($e);
                echo json_encode(
                    ['ok' => false, 'error' => $code, 'message' => lang('mfa_error_' . $code)],
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                );
            }
            return true;
        }

        return false;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public static function meta_from_credential_payload(array $payload): array
    {
        $attachment = isset($payload['authenticatorAttachment'])
            ? (string) $payload['authenticatorAttachment']
            : '';
        $transports = [];
        if (!empty($payload['transports']) && is_array($payload['transports'])) {
            $transports = $payload['transports'];
        }
        $device_type = null;
        if (!empty($payload['credentialDeviceType'])) {
            $device_type = (string) $payload['credentialDeviceType'];
        } elseif (!empty($payload['clientExtensionResults']['credProps']['rk'])) {
            // Discoverable credential hint only; not a transport signal.
            $device_type = null;
        }
        return FactorDisplay::normalize_meta([
            'authenticatorAttachment' => $attachment,
            'transports' => $transports,
            'credentialDeviceType' => $device_type,
        ]);
    }

    /**
     * Process Security-tab POST actions.
     *
     * @return array{error:string,message:string,recovery_codes:?array}
     */
    public static function handle_post(int $userid): array
    {
        Schema::ensure();
        $error = '';
        $message = '';
        $recovery_codes = null;
        $realm = Schema::REALM_ADMIN;

        $csrf_ok = isset($_POST[CMS_SECURE_PARAM_NAME]) && $_POST[CMS_SECURE_PARAM_NAME] === $_SESSION[CMS_USER_KEY];
        if (isset($_POST['sso_save_admin_login']) && !$csrf_ok) {
            $error = lang('mfa_error_verify_failed');
        }

        if (isset($_POST['mfa_cancel_enroll']) && $csrf_ok) {
            unset($_SESSION['cms_mfa_enroll_totp']);
            $message = lang('mfa_enroll_cancelled');
        }

        if (isset($_POST['mfa_start_totp']) && $csrf_ok) {
            // Always mint a fresh enroll secret (do not reuse a previously displayed one).
            $_SESSION['cms_mfa_enroll_totp'] = Totp::generate_secret();
            $message = lang('mfa_totp_enroll_started');
        }

        if (isset($_POST['mfa_confirm_totp']) && $csrf_ok) {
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

        if (isset($_POST['mfa_rename_factor']) && $csrf_ok) {
            $fid = (int) ($_POST['factor_id'] ?? 0);
            $new_label = trim((string) ($_POST['factor_label'] ?? ''));
            if ($fid < 1 || $new_label === '') {
                $error = lang('mfa_error_verify_failed');
            } elseif (Store::get_factor($realm, $userid, $fid) === null) {
                $error = lang('mfa_error_verify_failed');
            } elseif (Store::update_factor_label($realm, $userid, $fid, $new_label)) {
                $message = lang('mfa_factor_renamed');
                audit($userid, 'MFA', 'Factor label updated id=' . $fid);
            } else {
                $error = lang('mfa_error_verify_failed');
            }
        }

        if (isset($_POST['mfa_enable_factor']) && $csrf_ok) {
            $fid = (int) ($_POST['factor_id'] ?? 0);
            if ($fid < 1) {
                $error = lang('mfa_error_verify_failed');
            } elseif (Store::enable_factor($realm, $userid, $fid)) {
                $message = lang('mfa_factor_enabled');
                audit($userid, 'MFA', 'Factor enabled id=' . $fid);
            } else {
                $error = lang('mfa_enable_failed');
            }
        }

        if (isset($_POST['mfa_disable_factor']) && $csrf_ok) {
            $fid = (int) ($_POST['factor_id'] ?? 0);
            $confirm = (string) ($_POST['confirm_remove'] ?? '');
            if ($confirm !== '1') {
                $error = lang('mfa_confirm_required');
            } elseif ($fid < 1) {
                $error = lang('mfa_error_verify_failed');
            } else {
                $result = Store::remove_factor($realm, $userid, $fid);
                if (!$result['ok']) {
                    $error = lang('mfa_error_verify_failed');
                } elseif ($result['action'] === 'delete') {
                    $message = lang('mfa_factor_deleted');
                    audit($userid, 'MFA', 'Factor deleted id=' . $fid);
                } else {
                    $message = lang('mfa_factor_disabled');
                    audit($userid, 'MFA', 'Factor disabled id=' . $fid);
                }
            }
        }

        if (isset($_POST['mfa_regenerate_recovery']) && $csrf_ok) {
            $confirm = (string) ($_POST['confirm_regenerate_recovery'] ?? '');
            $factors = Store::list_factors($realm, $userid);
            $unused = Recovery::unused_count($realm, $userid);
            if ($confirm !== '1') {
                $error = lang('mfa_confirm_required');
            } elseif (count($factors) === 0 && $unused < 1) {
                $error = lang('mfa_error_verify_failed');
            } else {
                $pack = Recovery::generate(8);
                Recovery::store($realm, $userid, $pack['hashes']);
                $recovery_codes = $pack['plain'];
                $message = lang('mfa_recovery_regenerated');
                audit($userid, 'MFA', 'Recovery codes regenerated count=' . count($pack['hashes']));
            }
        }

        if (isset($_POST['sso_save_admin_login']) && $csrf_ok) {
            $authhub = \cms_utils::get_module('MAS_AuthHub');
            if (!($authhub instanceof \CMSModule)) {
                $error = lang('admin_sso_unavailable');
            } else {
                $enabled = !empty($_POST['sso_admin_login_enabled']);
                AdminService::set_admin_sso_enabled($userid, $enabled);
                $message = lang('admin_sso_saved');
                audit($userid, 'SSO', 'Admin SSO login ' . ($enabled ? 'enabled' : 'disabled'));
            }
        }

        return [
            'error' => $error,
            'message' => $message,
            'recovery_codes' => $recovery_codes,
        ];
    }

    /**
     * Build download metadata for freshly generated plaintext recovery codes.
     *
     * @param string[] $plain_codes
     * @return array{sitename:string,date_label:string,filename:string,body:string}
     */
    public static function recovery_download_payload(array $plain_codes): array
    {
        $sitename = html_entity_decode(
            (string) get_site_preference('sitename', 'CMSMS Site'),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
        $when = new \DateTimeImmutable('now');
        return [
            'sitename' => $sitename !== '' ? $sitename : 'CMSMS Site',
            'date_label' => $when->format('l Y-m-d'),
            'filename' => Recovery::download_filename($sitename, $when),
            'body' => Recovery::download_body($sitename, $plain_codes, $when),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public static function view_vars(int $userid, string $urlext): array
    {
        Schema::ensure();
        $enroll_secret = (string) ($_SESSION['cms_mfa_enroll_totp'] ?? '');
        $user = \UserOperations::get_instance()->LoadUserByID($userid);
        $account = $user ? $user->username : 'admin';
        $otpauth = $enroll_secret !== ''
            ? Totp::provisioning_uri($enroll_secret, $account, 'CMSMS Admin')
            : '';
        $qr_data_uri = '';
        if ($otpauth !== '') {
            try {
                $qr_data_uri = QrSvg::data_uri($otpauth, 4, 4, 'M');
            } catch (\Throwable $e) {
                // Soft-fail: manual secret remains available. Do not log otpauth/secret.
                $qr_data_uri = '';
            }
        }

        $raw_factors = Store::list_factors(Schema::REALM_ADMIN, $userid);
        $factors = FactorDisplay::decorate_factors($raw_factors);
        $recovery_unused = Recovery::unused_count(Schema::REALM_ADMIN, $userid);
        $sitename = html_entity_decode(
            (string) get_site_preference('sitename', 'CMSMS Site'),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
        if ($sitename === '') {
            $sitename = 'CMSMS Site';
        }
        $when = new \DateTimeImmutable('now');

        $config = \cms_config::get_instance();
        $form = 'myaccount.php' . $urlext;
        $wa_js_path = CMS_ROOT_PATH . '/admin/themes/OneEleven/includes/mfa_webauthn.js';
        $wa_js_ver = is_file($wa_js_path) ? (string) filemtime($wa_js_path) : '1';
        $authhub = \cms_utils::get_module('MAS_AuthHub');
        $sso_available = ($authhub instanceof \CMSModule);
        return [
            'mfa_factors' => $factors,
            'mfa_enroll_secret' => $enroll_secret,
            'mfa_otpauth' => $otpauth,
            'mfa_qr_data_uri' => $qr_data_uri,
            'mfa_js' => rtrim((string) $config['admin_url'], '/') . '/themes/OneEleven/includes/mfa_webauthn.js?v=' . rawurlencode($wa_js_ver),
            'mfa_form_url' => $form,
            'mfa_wa_options_url' => $form . '&wa=reg_options',
            'mfa_wa_options_platform_url' => $form . '&wa=reg_options&attachment=platform',
            'mfa_wa_options_security_url' => $form . '&wa=reg_options&attachment=cross-platform',
            'mfa_csrf_name' => CMS_SECURE_PARAM_NAME,
            'mfa_csrf_value' => $_SESSION[CMS_USER_KEY],
            'mfa_recovery_unused' => $recovery_unused,
            'mfa_recovery_unused_label' => sprintf(lang('mfa_recovery_unused_count'), (string) $recovery_unused),
            'mfa_can_manage_recovery' => (count($raw_factors) > 0 || $recovery_unused > 0),
            'mfa_sitename' => $sitename,
            'mfa_recovery_date_label' => $when->format('l Y-m-d'),
            'mfa_recovery_download_filename' => Recovery::download_filename($sitename, $when),
            'mfa_recovery_download_body' => '',
            'admin_sso_available' => $sso_available,
            'admin_sso_enabled' => AdminService::admin_sso_enabled($userid),
        ];
    }
}
