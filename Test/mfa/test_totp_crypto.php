<?php
/**
 * Offline unit checks for MFA TOTP + Crypto (no DB).
 * Run: php Test/mfa/test_totp_crypto.php
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/lib/classes/Mfa/class.Totp.php';

use CMSMS\Mfa\Totp;

$failures = 0;
function check(string $name, bool $ok): void
{
    global $failures;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    if (!$ok) {
        $failures++;
    }
}

$secret = Totp::generate_secret();
check('secret length', strlen($secret) >= 16);
$code = Totp::code($secret);
check('code digits', (bool) preg_match('/^\d{6}$/', $code));
check('verify current', Totp::verify($secret, $code));
check('reject bad', !Totp::verify($secret, '000000') || Totp::code($secret) === '000000');

$uri = Totp::provisioning_uri($secret, 'admin@example.com', 'CMSMS');
check('otpauth uri', strpos($uri, 'otpauth://totp/') === 0);

// Round-trip base32
$raw = random_bytes(20);
$enc = Totp::base32_encode($raw);
$dec = Totp::base32_decode($enc);
check('base32 roundtrip', $raw === $dec);

echo PHP_EOL . ($failures === 0 ? "OK\n" : "FAILED $failures\n");
exit($failures === 0 ? 0 : 1);
