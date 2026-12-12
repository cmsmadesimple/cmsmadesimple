<?php
/**
 * Offline checks for single-button WebAuthn enroll UI and setUIButtons-safe handlers.
 * No secrets, no DB.
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$fail = 0;

function expect(string $label, $got, $want): void
{
    global $fail;
    if ($got !== $want) {
        echo "FAIL: {$label} got=" . var_export($got, true) . " want=" . var_export($want, true) . PHP_EOL;
        $fail++;
        return;
    }
    echo "OK: {$label}" . PHP_EOL;
}

$tpl = (string) file_get_contents($root . '/admin/templates/myaccount.tpl');
$sec = (string) file_get_contents($root . '/admin/templates/myaccount_security.tpl');
$js = (string) file_get_contents($root . '/admin/themes/OneEleven/includes/mfa_webauthn.js');
$wa = (string) file_get_contents($root . '/lib/classes/Mfa/class.WebAuthn.php');
$lang = (string) file_get_contents($root . '/admin/lang/en_US.php');

expect('one register button id in myaccount.tpl', substr_count($tpl, 'id="mfa-wa-register"'), 1);
expect('no security-key button id in myaccount.tpl', strpos($tpl, 'mfa-wa-register-security') === false, true);
expect('delegated WA click handler', strpos($tpl, "$(document).on('click', '#mfa-wa-register'") !== false, true);
expect('no direct addEventListener on WA register in myaccount.tpl', strpos($tpl, "getElementById('mfa-wa-register')).addEventListener") === false, true);
expect('attachment any on enroll panel', strpos($tpl, 'attachment=any') !== false, true);
expect('security tpl mirrors single button', substr_count($sec, 'id="mfa-wa-register"'), 1);
expect('security tpl delegated handler', strpos($sec, "$(document).on('click', '#mfa-wa-register'") !== false, true);
expect('js defaults attachment any', strpos($js, "opts.attachment || 'any'") !== false, true);
expect('js soft cancel message', strpos($js, 'Passkey cancelled. You can try again when ready.') !== false, true);
expect('js platform-then-security sequence', strpos($js, "['platform', 'cross-platform']") !== false, true);
expect('php registration_options default any', (bool) preg_match('/string \$attachment = \'any\'/', $wa), true);
expect('php residentKey required for Hello', strpos($wa, "'residentKey' => 'required'") !== false, true);
expect('php stable user_handle helper', strpos($wa, 'function user_handle') !== false, true);
expect('lang single button label', strpos($lang, "Register passkey or security key") !== false, true);
expect('lang stale passkey cleanup tip', strpos($lang, 'Windows Settings') !== false, true);

if ($fail > 0) {
    echo "FAILED={$fail}" . PHP_EOL;
    exit(1);
}
echo "ALL_OK" . PHP_EOL;
exit(0);
