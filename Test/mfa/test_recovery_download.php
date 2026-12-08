<?php
/**
 * Offline checks for MFA recovery download filename/body helpers.
 * Does not print live secrets. Uses placeholder codes only.
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/lib/classes/Mfa/class.Recovery.php';

use CMSMS\Mfa\Recovery;

$fail = 0;
function expect(string $label, $got, $want): void
{
    global $fail;
    if ($got !== $want) {
        echo "FAIL $label got=" . var_export($got, true) . " want=" . var_export($want, true) . PHP_EOL;
        $fail++;
        return;
    }
    echo "OK $label" . PHP_EOL;
}

$when = new DateTimeImmutable('2026-12-08 14:00:00');

expect(
    'sanitize sitename',
    Recovery::sanitize_sitename_filename('NewsTargeted / CMSMS?'),
    'NewsTargeted-CMSMS'
);
expect(
    'sanitize empty falls back',
    Recovery::sanitize_sitename_filename('@@@'),
    'cmsms-site'
);
expect(
    'download filename includes sitename and date',
    Recovery::download_filename('NewsTargeted', $when),
    'NewsTargeted-mfa-recovery-codes-2026-12-08.txt'
);

$codes = ['ABCD1234-EF56', 'GHIJ7890-KL12'];
$body = Recovery::download_body('NewsTargeted', $codes, $when);
expect('body has sitename line', strpos($body, 'Site: NewsTargeted') !== false, true);
expect('body has weekday date', strpos($body, 'Generated: Tuesday 2026-12-08') !== false, true);
expect('body has first code', strpos($body, 'ABCD1234-EF56') !== false, true);
expect('body has second code', strpos($body, 'GHIJ7890-KL12') !== false, true);
expect('body has no otpauth', strpos($body, 'otpauth') === false, true);
expect('body has no secret keyword abuse', preg_match('/TOTP secret|public_key|credential/i', $body) === 0, true);

$tpl = (string) file_get_contents($root . '/admin/templates/myaccount.tpl');
expect('tpl has copy button', strpos($tpl, 'mfa-recovery-copy') !== false, true);
expect('tpl has download button', strpos($tpl, 'mfa-recovery-download') !== false, true);
expect('tpl has regenerate confirm', strpos($tpl, 'mfa-action-regenerate') !== false
    && strpos($tpl, 'mfa_confirm_regenerate_recovery') !== false, true);
expect('tpl uses clipboard API', strpos($tpl, 'navigator.clipboard') !== false, true);
expect(
    'tpl uses delegated recovery handlers',
    strpos($tpl, 'mfaRecoveryShowMsg') !== false
        && strpos($tpl, "$(document).on('click', '#mfa-recovery-copy'") !== false
        && strpos($tpl, "$(document).on('click', '#mfa-recovery-download'") !== false,
    true
);

$sec = (string) file_get_contents($root . '/admin/templates/myaccount_security.tpl');
expect('security tpl has regenerate', strpos($sec, 'mfa-action-regenerate') !== false, true);

if ($fail > 0) {
    echo "FAILED=$fail" . PHP_EOL;
    exit(1);
}
echo "ALL_OK" . PHP_EOL;
exit(0);
