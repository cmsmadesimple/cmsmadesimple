<?php
/**
 * Offline tests for MFA WebAuthn display labels (no DB).
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/lib/classes/Mfa/class.FactorDisplay.php';

use CMSMS\Mfa\FactorDisplay;

$fail = 0;
function expect(string $name, $got, $want): void
{
    global $fail;
    if ($got !== $want) {
        echo "FAIL $name: got=" . var_export($got, true) . " want=" . var_export($want, true) . PHP_EOL;
        $fail++;
    } else {
        echo "OK   $name" . PHP_EOL;
    }
}

expect(
    'platform attachment',
    FactorDisplay::suggest_label('platform', ['internal']),
    FactorDisplay::LABEL_PLATFORM
);
expect(
    'cross-platform usb',
    FactorDisplay::suggest_label('cross-platform', ['usb']),
    FactorDisplay::LABEL_SECURITY_KEY
);
expect(
    'usb without attachment',
    FactorDisplay::suggest_label(null, ['usb', 'nfc']),
    FactorDisplay::LABEL_SECURITY_KEY
);
expect(
    'internal without attachment',
    FactorDisplay::suggest_label(null, ['internal']),
    FactorDisplay::LABEL_PLATFORM
);

$legacy_a = [
    'id' => 2,
    'factor_type' => 'webauthn',
    'label' => 'Passkey / Windows Hello',
    'enabled' => 1,
    'credential_id' => base64_encode('cred-aaaaaa'),
    'meta_json' => null,
];
$legacy_b = [
    'id' => 3,
    'factor_type' => 'webauthn',
    'label' => 'Passkey / Windows Hello',
    'enabled' => 1,
    'credential_id' => base64_encode('cred-bbbbbb'),
    'meta_json' => null,
];
$sibs = [$legacy_a, $legacy_b];
$la = FactorDisplay::display_label($legacy_a, $sibs);
$lb = FactorDisplay::display_label($legacy_b, $sibs);
expect('legacy a has suffix', strpos($la, '(') !== false, true);
expect('legacy b has suffix', strpos($lb, '(') !== false, true);
expect('legacy labels differ', $la !== $lb, true);

$with_meta = [
    'id' => 4,
    'factor_type' => 'webauthn',
    'label' => 'Passkey / Windows Hello',
    'enabled' => 1,
    'credential_id' => base64_encode('yubikey-1'),
    'meta_json' => FactorDisplay::encode_meta([
        'authenticatorAttachment' => 'cross-platform',
        'transports' => ['usb'],
    ]),
];
expect(
    'meta upgrades label',
    FactorDisplay::display_label($with_meta, [$with_meta]),
    FactorDisplay::LABEL_SECURITY_KEY
);

$custom = [
    'id' => 5,
    'factor_type' => 'webauthn',
    'label' => 'My YubiKey 5',
    'enabled' => 1,
    'credential_id' => base64_encode('custom-1'),
    'meta_json' => FactorDisplay::encode_meta([
        'authenticatorAttachment' => 'cross-platform',
        'transports' => ['usb'],
        'label_custom' => true,
    ]),
];
expect('custom label kept', FactorDisplay::display_label($custom, [$custom]), 'My YubiKey 5');

$dead_wa = [
    'id' => 6,
    'factor_type' => 'webauthn',
    'label' => 'Passkey / Windows Hello',
    'enabled' => 0,
    'public_key' => '',
    'credential_id' => base64_encode('dead-key'),
    'secret_enc' => null,
];
$ok_totp = [
    'id' => 7,
    'factor_type' => 'totp',
    'label' => 'Authenticator',
    'enabled' => 0,
    'secret_enc' => 'encblob',
];
expect('dead webauthn cannot enable', FactorDisplay::factor_can_enable($dead_wa), false);
expect('disabled totp with secret can enable', FactorDisplay::factor_can_enable($ok_totp), true);

$decorated = FactorDisplay::decorate_factors([$dead_wa, $ok_totp]);
expect('decorate enabled bool false', $decorated[0]['enabled'], false);
expect('decorate can_enable false for dead wa', $decorated[0]['can_enable'], false);
expect('decorate can_enable true for totp', $decorated[1]['can_enable'], true);

$tpl = file_get_contents($root . '/admin/templates/myaccount.tpl');
expect(
    'tpl edit label not gated on enabled only',
    preg_match('/\{if \$f\.enabled\}\s*<button[^>]*mfa_rename_factor/s', (string) $tpl) === 0,
    true
);
expect(
    'tpl delete available for disabled',
    strpos((string) $tpl, 'mfa_confirm_delete') !== false,
    true
);
expect(
    'tpl uses cms_confirm for delete/disable',
    strpos((string) $tpl, 'cms_confirm') !== false
        && strpos((string) $tpl, 'mfa-action-danger') !== false
        && strpos((string) $tpl, 'data-mfa-confirm') !== false,
    true
);
expect(
    'tpl enable uses can_enable',
    strpos((string) $tpl, 'mfa_enable_factor') !== false && strpos((string) $tpl, 'can_enable') !== false,
    true
);

$edit_tpl = file_get_contents($root . '/admin/templates/edituser.tpl');
expect(
    'edituser admin delete uses cms_confirm',
    strpos((string) $edit_tpl, 'cms_confirm') !== false
        && strpos((string) $edit_tpl, 'mfa_admin_delete_factor') !== false
        && strpos((string) $edit_tpl, 'mfa-admin-confirm') !== false,
    true
);

if ($fail > 0) {
    echo "FAILED=$fail" . PHP_EOL;
    exit(1);
}
echo "ALL_OK" . PHP_EOL;
exit(0);
