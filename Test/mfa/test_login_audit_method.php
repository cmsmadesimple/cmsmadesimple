<?php
/**
 * Offline checks for Admin Log login method strings.
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/lib/classes/Mfa/class.FactorDisplay.php';
require_once $root . '/lib/classes/Mfa/class.WebAuthn.php';
require_once $root . '/lib/classes/Mfa/class.AdminService.php';

use CMSMS\Mfa\AdminService;

$fail = 0;

function expect(string $label, $got, $want): void
{
    global $fail;
    if ($got !== $want) {
        echo 'FAIL: ' . $label . ' got=' . var_export($got, true) . ' want=' . var_export($want, true) . PHP_EOL;
        $fail++;
        return;
    }
    echo 'OK: ' . $label . PHP_EOL;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

AdminService::set_login_primary('Password');
expect('password alone', AdminService::login_audit_action('', true), 'Logged In (Password)');

AdminService::set_login_primary('Password');
expect('password + totp', AdminService::login_audit_action('TOTP', true), 'Logged In (Password + TOTP)');

AdminService::set_login_primary('Discord');
expect('discord alone', AdminService::login_audit_action('', true), 'Logged In (Discord)');

AdminService::set_login_primary('Discord');
expect('discord + hello', AdminService::login_audit_action('Windows Hello', true), 'Logged In (Discord + Windows Hello)');

AdminService::set_login_primary('Password');
expect('password + security key', AdminService::login_audit_action('Security key', true), 'Logged In (Password + Security key)');

$hello = [
    'factor_type' => 'webauthn',
    'credential_id' => base64_encode('x'),
    'meta_json' => json_encode(['authenticatorAttachment' => 'platform', 'transports' => ['internal']]),
];
$yubi = [
    'factor_type' => 'webauthn',
    'credential_id' => base64_encode('y'),
    'meta_json' => json_encode(['authenticatorAttachment' => 'cross-platform', 'transports' => ['usb']]),
];
expect('method hello', AdminService::webauthn_method_label($hello), 'Windows Hello');
expect('method yubi', AdminService::webauthn_method_label($yubi), 'Security key');

if ($fail > 0) {
    echo 'FAILED=' . $fail . PHP_EOL;
    exit(1);
}
echo 'ALL_OK' . PHP_EOL;
exit(0);
