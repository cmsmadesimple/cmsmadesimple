<?php
/**
 * Offline checks for Windows Hello-friendly WebAuthn create options.
 * No secrets, no DB, no HTTP host required beyond defaults.
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/lib/classes/Mfa/class.FactorDisplay.php';
require_once $root . '/lib/classes/Mfa/class.WebAuthn.php';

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

// Avoid session notices when create_challenge stores the challenge.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$platform = WebAuthn::registration_options(42, 'admin', 'Admin User', 'platform');
$cross = WebAuthn::registration_options(42, 'admin', 'Admin User', 'cross-platform');
$any = WebAuthn::registration_options(42, 'admin', 'Admin User', 'any');

expect('platform attachment', $platform['authenticatorSelection']['authenticatorAttachment'] ?? null, 'platform');
expect('platform residentKey required', $platform['authenticatorSelection']['residentKey'] ?? null, 'required');
expect('platform requireResidentKey true', $platform['authenticatorSelection']['requireResidentKey'] ?? null, true);
expect('platform UV required', $platform['authenticatorSelection']['userVerification'] ?? null, 'required');
expect('platform hints client-device only', $platform['hints'] ?? null, ['client-device']);
expect('platform no hybrid hint', in_array('hybrid', $platform['hints'] ?? [], true), false);
expect('platform no security-key hint', in_array('security-key', $platform['hints'] ?? [], true), false);

expect('cross attachment', $cross['authenticatorSelection']['authenticatorAttachment'] ?? null, 'cross-platform');
expect('cross residentKey preferred', $cross['authenticatorSelection']['residentKey'] ?? null, 'preferred');
expect('cross hints security-key', $cross['hints'] ?? null, ['security-key']);

expect('any omits attachment', array_key_exists('authenticatorAttachment', $any['authenticatorSelection']), false);
expect('any residentKey required', $any['authenticatorSelection']['residentKey'] ?? null, 'required');
expect('any hints client-device only', $any['hints'] ?? null, ['client-device']);

expect('pubKeyCredParams ES256', $platform['pubKeyCredParams'][0]['alg'] ?? null, -7);
expect('pubKeyCredParams RS256', $platform['pubKeyCredParams'][1]['alg'] ?? null, -257);
expect('attestation none', $platform['attestation'] ?? null, 'none');

$id1 = $platform['user']['id'] ?? '';
$id2 = WebAuthn::registration_options(42, 'admin', 'Admin User', 'platform')['user']['id'] ?? '';
$idOther = WebAuthn::registration_options(99, 'admin', 'Admin User', 'platform')['user']['id'] ?? '';
expect('user handle stable for same user', $id1 === $id2 && $id1 !== '', true);
expect('user handle differs per user id', $id1 !== $idOther, true);

$handleRaw = WebAuthn::b64url_decode($id1);
expect('user handle length 1-64', is_string($handleRaw) && strlen($handleRaw) >= 1 && strlen($handleRaw) <= 64, true);

$exclude = WebAuthn::exclude_credentials_from_factors([
    [
        'factor_type' => 'webauthn',
        'credential_id' => base64_encode('cred-hello-test-bytes'),
        'meta_json' => json_encode(['transports' => ['internal']], JSON_UNESCAPED_SLASHES),
    ],
    [
        'factor_type' => 'totp',
        'credential_id' => base64_encode('ignore-me'),
    ],
]);
$withExclude = WebAuthn::registration_options(42, 'admin', 'Admin', 'platform', $exclude);
expect('excludeCredentials present', isset($withExclude['excludeCredentials']) && count($withExclude['excludeCredentials']) === 1, true);
expect('excludeCredentials type', $withExclude['excludeCredentials'][0]['type'] ?? null, 'public-key');
expect('excludeCredentials transports', $withExclude['excludeCredentials'][0]['transports'] ?? null, ['internal']);

$js = (string) file_get_contents($root . '/admin/themes/OneEleven/includes/mfa_webauthn.js');
expect('js platform-first sequence', strpos($js, "['platform', 'cross-platform']") !== false, true);
expect('js already_registered message', strpos($js, 'already_registered') !== false, true);
expect('js save_failed message', strpos($js, 'save_failed') !== false, true);

$lang = (string) file_get_contents($root . '/admin/lang/en_US.php');
expect('lang mentions Windows Passkeys cleanup', strpos($lang, 'Windows Settings') !== false && strpos($lang, 'Passkeys') !== false, true);

if ($fail > 0) {
    echo 'FAILED=' . $fail . PHP_EOL;
    exit(1);
}
echo 'ALL_OK' . PHP_EOL;
exit(0);
