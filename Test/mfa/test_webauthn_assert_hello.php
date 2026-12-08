<?php
/**
 * Offline checks for Windows Hello-friendly WebAuthn assertion (get) options.
 * No secrets, no DB.
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/lib/classes/Mfa/class.FactorDisplay.php';
require_once $root . '/lib/classes/Mfa/class.WebAuthn.php';

use CMSMS\Mfa\FactorDisplay;
use CMSMS\Mfa\WebAuthn;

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

$hello = [
    'factor_type' => 'webauthn',
    'credential_id' => base64_encode('hello-cred-bytes-123456'),
    'meta_json' => json_encode([
        'authenticatorAttachment' => 'platform',
        'transports' => ['internal', 'ble'],
    ], JSON_UNESCAPED_SLASHES),
];
$yubi = [
    'factor_type' => 'webauthn',
    'credential_id' => base64_encode('yubi-cred-bytes-1234567'),
    'meta_json' => json_encode([
        'authenticatorAttachment' => 'cross-platform',
        'transports' => ['usb', 'nfc'],
    ], JSON_UNESCAPED_SLASHES),
];

expect('kind hello platform', WebAuthn::credential_attachment_kind($hello), 'platform');
expect('kind yubi cross', WebAuthn::credential_attachment_kind($yubi), 'cross-platform');

$platform = WebAuthn::assertion_options([$hello, $yubi], 'platform');
expect('platform allow count', count($platform['allowCredentials']), 1);
expect('platform UV required', $platform['userVerification'] ?? null, 'required');
expect('platform hints client-device', $platform['hints'] ?? null, ['client-device']);
expect('platform no security-key hint', in_array('security-key', $platform['hints'] ?? [], true), false);
expect('platform transports include internal', in_array('internal', $platform['allowCredentials'][0]['transports'] ?? [], true), true);

$cross = WebAuthn::assertion_options([$hello, $yubi], 'cross-platform');
expect('cross allow count', count($cross['allowCredentials']), 1);
expect('cross hints security-key', $cross['hints'] ?? null, ['security-key']);

$any = WebAuthn::assertion_options([$hello, $yubi], 'any');
expect('any allow count', count($any['allowCredentials']), 2);
expect('any hints client-device only', $any['hints'] ?? null, ['client-device']);
expect('any no security-key hint', in_array('security-key', $any['hints'] ?? [], true), false);

$onlyHello = WebAuthn::assertion_options([$hello], 'any');
expect('only hello UV required', $onlyHello['userVerification'] ?? null, 'required');

$emptyPlatform = WebAuthn::assertion_options([$yubi], 'platform');
expect('empty platform allow', count($emptyPlatform['allowCredentials']), 0);

$js = (string) file_get_contents($root . '/admin/themes/OneEleven/includes/mfa_webauthn.js');
expect('js assert platform-first', strpos($js, "sequence = ['platform', 'cross-platform']") !== false, true);
expect('js EmptyAllowCredentials', strpos($js, 'EmptyAllowCredentials') !== false, true);

$tpl = (string) file_get_contents($root . '/admin/themes/OneEleven/templates/mfa_challenge.tpl');
expect('tpl no Available factors loop', strpos($tpl, 'challenge_factors') === false, true);
expect('tpl generic help only', strpos($tpl, 'mfa_challenge_help') !== false, true);

if ($fail > 0) {
    echo 'FAILED=' . $fail . PHP_EOL;
    exit(1);
}
echo 'ALL_OK' . PHP_EOL;
exit(0);
