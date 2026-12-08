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
            echo json_encode(
                WebAuthn::registration_options($userid, $user->username, $display),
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
                $label = trim((string) ($_POST['label'] ?? 'Passkey / Windows Hello'));
                if ($label === '') {
                    $label = 'Passkey / Windows Hello';
                }
                $id = Store::save_webauthn(
                    Schema::REALM_ADMIN,
                    $userid,
                    $parsed['credential_id'],
                    $parsed['public_key'],
                    $label,
                    $parsed['sign_count']
                );
                audit($userid, 'MFA', 'WebAuthn enrolled');
                echo json_encode(['ok' => true, 'factor_id' => $id], JSON_UNESCAPED_SLASHES);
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

        if (isset($_POST['mfa_disable_factor']) && $csrf_ok) {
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

        return [
            'error' => $error,
            'message' => $message,
            'recovery_codes' => $recovery_codes,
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

        $config = \cms_config::get_instance();
        return [
            'mfa_factors' => Store::list_factors(Schema::REALM_ADMIN, $userid),
            'mfa_enroll_secret' => $enroll_secret,
            'mfa_otpauth' => $otpauth,
            'mfa_js' => rtrim((string) $config['admin_url'], '/') . '/themes/OneEleven/includes/mfa_webauthn.js',
            'mfa_form_url' => 'myaccount.php' . $urlext,
            'mfa_wa_options_url' => 'myaccount.php' . $urlext . '&wa=reg_options',
            'mfa_csrf_name' => CMS_SECURE_PARAM_NAME,
            'mfa_csrf_value' => $_SESSION[CMS_USER_KEY],
        ];
    }
}
